<?php

namespace App\Services\Integrations;

use App\Events\PriceChanged;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Pulls URCA ERP items flagged is_commerce into the catalog. The ERP item code is the key:
 * a variant already linked to (or whose SKU equals) that code gets the ERP price and stock;
 * its product name and everything else stay as edited in the shop. Unknown codes become new
 * active products that are then edited like any other product.
 */
class UrcaSyncService
{
    public const SOURCE = 'urca';

    private const PAGE_SIZE = 500;

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array{url: string, username: string, password: string, store_id: int}  $config
     * @return array{total: int, created: int, updated: int, unchanged: int, skipped_no_code: int, skipped_limit: int}
     */
    public function sync(array $config, ?int $userId = null): array
    {
        $client = new UrcaClient($config['url']);
        $token = $client->login($config['username'], $config['password'])['token'];

        $summary = ['total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped_no_code' => 0, 'skipped_limit' => 0];
        $remaining = $this->remainingProductSlots();
        $seen = [];

        try {
            $afterId = 0;

            do {
                $page = $client->products($token, (int) $config['store_id'], $afterId, self::PAGE_SIZE);

                foreach ($page['data'] as $item) {
                    $summary['total']++;
                    $code = trim((string) ($item['code'] ?? ''));

                    if ($code === '' || isset($seen[$code])) {
                        $summary['skipped_no_code']++;

                        continue;
                    }
                    $seen[$code] = true;

                    $variant = $this->findVariant($code);

                    if ($variant) {
                        $summary[$this->updateVariant($variant, $item, $code, $userId) ? 'updated' : 'unchanged']++;
                    } elseif ($remaining !== null && $remaining <= 0) {
                        $summary['skipped_limit']++;
                    } else {
                        $this->createProduct($item, $code, $userId);
                        $summary['created']++;
                        $remaining = $remaining === null ? null : $remaining - 1;
                    }
                }

                $afterId = $page['next_after_id'] ?? 0;
            } while ($page['next_after_id'] !== null);
        } finally {
            $client->logout($token);
        }

        return $summary;
    }

    private function findVariant(string $code): ?ProductVariant
    {
        return ProductVariant::query()
            ->with('product')
            ->where('external_source', self::SOURCE)
            ->where('external_code', $code)
            ->first()
            ?? ProductVariant::query()
                ->with('product')
                ->where('sku', $code)
                ->where(fn ($q) => $q->whereNull('external_source')->orWhere('external_source', '!=', self::SOURCE))
                ->first();
    }

    /** @param array<string, mixed> $item */
    private function updateVariant(ProductVariant $variant, array $item, string $code, ?int $userId): bool
    {
        return DB::transaction(function () use ($variant, $item, $code, $userId) {
            $changed = false;
            $oldPrice = number_format((float) $variant->price, 2, '.', '');
            $newPrice = number_format($this->price($item), 2, '.', '');

            $variant->update([
                'price' => $newPrice,
                'external_source' => self::SOURCE,
                'external_code' => $code,
                'external_synced_at' => now(),
            ]);

            if ($oldPrice !== $newPrice) {
                $changed = true;
                PriceChanged::dispatch((string) tenant('id'), $variant->product_id, $variant->id, $oldPrice, $newPrice);
            }

            $newStock = $this->stock($item);

            if ($variant->stock !== $newStock) {
                $changed = true;
                $this->inventory->setStock($variant, $newStock, 'erp_sync', $userId, 'مزامنة من يوركا');
            }

            if ($variant->product && $variant->product->images()->doesntExist() && $this->addImage($variant->product, $item)) {
                $changed = true;
            }

            return $changed;
        });
    }

    /** @param array<string, mixed> $item */
    private function createProduct(array $item, string $code, ?int $userId): void
    {
        DB::transaction(function () use ($item, $code, $userId) {
            $name = trim((string) ($item['name'] ?? '')) ?: $code;

            $product = Product::create([
                'name' => mb_substr($name, 0, 180),
                'slug' => Product::uniqueSlug(null, $name),
                'description' => filled($item['description'] ?? null) ? mb_substr((string) $item['description'], 0, 5000) : null,
                'status' => 'active',
                'track_inventory' => true,
            ]);

            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'title' => 'افتراضي',
                'sku' => mb_substr($code, 0, 80),
                'price' => $this->price($item),
                'stock' => $this->stock($item),
                'is_default' => true,
                'external_source' => self::SOURCE,
                'external_code' => $code,
                'external_synced_at' => now(),
            ]);

            StockMovement::create([
                'product_variant_id' => $variant->id,
                'user_id' => $userId,
                'quantity_change' => $variant->stock,
                'stock_after' => $variant->stock,
                'reason' => 'erp_sync',
                'note' => 'رصيد افتتاحي من مزامنة يوركا',
            ]);

            $this->addImage($product, $item);
        });
    }

    /** @param array<string, mixed> $item */
    private function addImage(Product $product, array $item): bool
    {
        $url = trim((string) ($item['image'] ?? ''));

        if (! preg_match('#^https?://\S+$#i', $url) || mb_strlen($url) > 500) {
            return false;
        }

        ProductImage::create([
            'product_id' => $product->id,
            'path' => $url,
            'alt_text' => $product->name,
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        return true;
    }

    /** @param array<string, mixed> $item */
    private function price(array $item): float
    {
        return max(0, round((float) ($item['price'] ?? 0), 2));
    }

    /** The shop counts whole units; fractional or negative ERP balances can't be sold. */
    private function stock(array $item): int
    {
        return max(0, (int) floor((float) ($item['qty'] ?? 0)));
    }

    private function remainingProductSlots(): ?int
    {
        $tenant = tenant();
        $max = $tenant instanceof Tenant ? $tenant->maxProducts() : null;

        return $max === null ? null : max(0, $max - Product::query()->count());
    }
}
