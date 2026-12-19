<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guest carts are keyed by a token kept in the session; customer carts by user_id (FR-CRT-01).
 */
class CartService
{
    public const SESSION_KEY = 'cart_token';

    public const MAX_QUANTITY_PER_LINE = 99;

    public function current(Request $request): Cart
    {
        if ($user = $request->user()) {
            return Cart::query()->firstOrCreate(['user_id' => $user->id], ['token' => (string) Str::uuid()]);
        }

        $token = (string) $request->session()->get(self::SESSION_KEY, '');
        $cart = $token !== '' ? Cart::query()->whereNull('user_id')->where('token', $token)->first() : null;

        if (! $cart) {
            $cart = Cart::create(['token' => (string) Str::uuid()]);
            $request->session()->put(self::SESSION_KEY, $cart->token);
        }

        return $cart;
    }

    /** Count items without creating an empty cart for every visitor. */
    public function count(Request $request): int
    {
        $query = CartItem::query();

        if ($user = $request->user()) {
            $query->whereHas('cart', fn ($q) => $q->where('user_id', $user->id));
        } else {
            $token = (string) $request->session()->get(self::SESSION_KEY, '');
            if ($token === '') {
                return 0;
            }
            $query->whereHas('cart', fn ($q) => $q->whereNull('user_id')->where('token', $token));
        }

        return (int) $query->sum('quantity');
    }

    public function add(Cart $cart, int $variantId, int $quantity): CartItem
    {
        $variant = $this->purchasableVariant($variantId);

        /** @var CartItem $item */
        $item = $cart->items()->firstOrNew(['product_variant_id' => $variant->id]);
        $newQuantity = ($item->exists ? $item->quantity : 0) + $quantity;

        $this->assertQuantityAvailable($variant, $newQuantity);

        $item->fill(['quantity' => $newQuantity, 'unit_price' => $variant->price])->save();
        $cart->touch();

        return $item;
    }

    public function update(Cart $cart, int $itemId, int $quantity): void
    {
        /** @var CartItem $item */
        $item = $cart->items()->with('variant.product')->findOrFail($itemId);

        if ($quantity <= 0) {
            $item->delete();

            return;
        }

        $variant = $this->purchasableVariant($item->product_variant_id);
        $this->assertQuantityAvailable($variant, $quantity);

        $item->update(['quantity' => $quantity, 'unit_price' => $variant->price]);
    }

    public function remove(Cart $cart, int $itemId): void
    {
        $cart->items()->whereKey($itemId)->delete();
    }

    /**
     * Re-validate prices and stock (FR-CRT-03). Fixes the cart in place and returns
     * human-readable notices describing every change, so the customer is never charged
     * a price they didn't see.
     *
     * @return list<string>
     */
    public function refresh(Cart $cart): array
    {
        $notices = [];

        $items = $cart->items()->with('variant.product')->get();

        foreach ($items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;
            $label = $product ? $this->label($variant) : 'منتج';

            if (! $variant || ! $product || $product->status !== 'active') {
                $item->delete();
                $notices[] = "تمت إزالة \"{$label}\" لأنه لم يعد متاحًا.";

                continue;
            }

            if ($product->track_inventory && $variant->stock <= 0) {
                $item->delete();
                $notices[] = "تمت إزالة \"{$label}\" لنفاد المخزون.";

                continue;
            }

            $changes = [];

            if ($product->track_inventory && $item->quantity > $variant->stock) {
                $changes['quantity'] = $variant->stock;
                $notices[] = "تم تعديل كمية \"{$label}\" إلى {$variant->stock} (المتاح حاليًا).";
            }

            if ((string) $item->unit_price !== (string) $variant->price) {
                $changes['unit_price'] = $variant->price;
                $notices[] = "تغيّر سعر \"{$label}\" من {$item->unit_price} إلى {$variant->price}.";
            }

            if ($changes) {
                $item->update($changes);
            }
        }

        return $notices;
    }

    /**
     * @return array{items: list<array<string, mixed>>, count: int, subtotal: string}
     */
    public function summary(Cart $cart): array
    {
        $items = $cart->items()
            ->with(['variant.product.primaryImage'])
            ->orderBy('id')
            ->get()
            ->filter(fn (CartItem $item) => $item->variant && $item->variant->product);

        $lines = $items->map(function (CartItem $item) {
            $variant = $item->variant;
            $product = $variant->product;

            return [
                'id' => $item->id,
                'variant_id' => $variant->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_slug' => $product->slug,
                'variant_title' => $variant->title,
                'sku' => $variant->sku,
                'image' => $product->primaryImage?->url,
                'unit_price' => (string) $item->unit_price,
                'quantity' => $item->quantity,
                'line_total' => number_format((float) $item->unit_price * $item->quantity, 2, '.', ''),
                'max_quantity' => $product->track_inventory
                    ? min($variant->stock, self::MAX_QUANTITY_PER_LINE)
                    : self::MAX_QUANTITY_PER_LINE,
            ];
        })->values()->all();

        $subtotal = array_reduce($lines, fn (float $sum, array $l) => $sum + (float) $l['line_total'], 0.0);

        return [
            'items' => $lines,
            'count' => (int) array_sum(array_column($lines, 'quantity')),
            'subtotal' => number_format($subtotal, 2, '.', ''),
        ];
    }

    /** FR-CRT-02: move the guest cart's lines into the customer's cart after login/registration. */
    public function mergeGuestCart(?string $guestToken, User $user): void
    {
        if (! $guestToken) {
            return;
        }

        DB::transaction(function () use ($guestToken, $user) {
            $guest = Cart::query()->whereNull('user_id')->where('token', $guestToken)->with('items')->first();

            if (! $guest || $guest->items->isEmpty()) {
                $guest?->delete();

                return;
            }

            $target = Cart::query()->firstOrCreate(['user_id' => $user->id], ['token' => (string) Str::uuid()]);

            foreach ($guest->items as $guestItem) {
                $existing = $target->items()->where('product_variant_id', $guestItem->product_variant_id)->first();

                if ($existing) {
                    $existing->update([
                        'quantity' => min($existing->quantity + $guestItem->quantity, self::MAX_QUANTITY_PER_LINE),
                        'unit_price' => $guestItem->unit_price,
                    ]);
                } else {
                    $target->items()->create([
                        'product_variant_id' => $guestItem->product_variant_id,
                        'quantity' => $guestItem->quantity,
                        'unit_price' => $guestItem->unit_price,
                    ]);
                }
            }

            $guest->delete();
        });

        // Quantities may now exceed stock; refresh() clamps them on the next cart view.
    }

    private function purchasableVariant(int $variantId): ProductVariant
    {
        $variant = ProductVariant::query()->with('product')->find($variantId);

        if (! $variant || ! $variant->product || $variant->product->status !== 'active') {
            throw ValidationException::withMessages(['variant_id' => 'هذا المنتج غير متاح حاليًا.']);
        }

        return $variant;
    }

    private function assertQuantityAvailable(ProductVariant $variant, int $quantity): void
    {
        if ($quantity > self::MAX_QUANTITY_PER_LINE) {
            throw ValidationException::withMessages(['quantity' => 'الحد الأقصى '.self::MAX_QUANTITY_PER_LINE.' قطعة لكل منتج.']);
        }

        if ($variant->product->track_inventory && $quantity > $variant->stock) {
            throw ValidationException::withMessages([
                'quantity' => $variant->stock > 0
                    ? "المتاح من \"{$this->label($variant)}\" هو {$variant->stock} قطعة فقط."
                    : "نفد مخزون \"{$this->label($variant)}\".",
            ]);
        }
    }

    private function label(ProductVariant $variant): string
    {
        $name = (string) ($variant->product?->name ?? $variant->sku);

        return in_array($variant->title, ['', 'افتراضي', 'Default'], true) ? $name : "{$name} — {$variant->title}";
    }
}
