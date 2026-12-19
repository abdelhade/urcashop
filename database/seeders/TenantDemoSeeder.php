<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TenantDemoSeeder extends Seeder
{
    public function run(): void
    {
        // Safety guard: `tenants:seed` runs against EVERY tenant unless --tenants is given.
        // This seeder overwrites settings and rebuilds stock history, so it must never touch real stores.
        if (! tenancy()->initialized || (tenant('id') !== 'demo' && ! tenant('is_demo'))) {
            $this->command?->warn('TenantDemoSeeder skipped: tenant is not marked as a demo store.');

            return;
        }

        $owner = User::firstOrCreate(
            ['email' => 'owner@demo.com'],
            [
                'name' => 'صاحب متجر ديمو',
                'password' => Hash::make('password'),
                'role' => 'owner',
            ]
        );

        StoreSetting::updateOrCreate(
            ['id' => 1],
            [
                'store_name' => tenant('name') ?? 'متجر ديمو',
                'tagline' => 'متجر تجريبي يعمل بالتحديثات اللحظية عبر Reverb',
                'primary_color' => '#00aeef',
                'contact_email' => 'owner@demo.com',
                'contact_phone' => '+201000000000',
                'currency' => 'EGP',
                'locale' => 'ar',
                'timezone' => 'Africa/Cairo',
                'onboarding_completed' => true,
            ]
        );

        $apparel = Category::firstOrCreate(
            ['slug' => 'apparel'],
            ['name' => 'ملابس وأزياء', 'sort_order' => 1, 'is_active' => true]
        );

        $electronics = Category::firstOrCreate(
            ['slug' => 'electronics'],
            ['name' => 'إلكترونيات وإكسسوارات', 'sort_order' => 2, 'is_active' => true]
        );

        if (Product::query()->count() === 0) {
            $shirt = Product::create([
                'category_id' => $apparel->id,
                'name' => 'قميص قطن مصري كلاسيك',
                'slug' => 'classic-egyptian-cotton-shirt',
                'description' => 'قميص قطن مصري 100% مريح ومناسب للاستخدام اليومي والرسمي.',
                'status' => 'active',
                'track_inventory' => true,
            ]);

            foreach ([
                ['title' => 'أبيض / M', 'sku' => 'SHIRT-WHT-M', 'price' => 650, 'compare_at_price' => 799, 'stock' => 12],
                ['title' => 'أبيض / L', 'sku' => 'SHIRT-WHT-L', 'price' => 650, 'compare_at_price' => 799, 'stock' => 3],
            ] as $idx => $v) {
                $variant = ProductVariant::create([
                    'product_id' => $shirt->id,
                    'title' => $v['title'],
                    'sku' => $v['sku'],
                    'price' => $v['price'],
                    'compare_at_price' => $v['compare_at_price'],
                    'stock' => $v['stock'],
                    'low_stock_threshold' => 5,
                    'is_default' => $idx === 0,
                ]);

                StockMovement::create([
                    'product_variant_id' => $variant->id,
                    'user_id' => $owner->id,
                    'quantity_change' => $variant->stock,
                    'stock_after' => $variant->stock,
                    'reason' => 'initial',
                    'note' => 'رصيد افتتاحي تجريبي',
                ]);
            }

            $headphones = Product::create([
                'category_id' => $electronics->id,
                'name' => 'سماعة لاسلكية عازلة للضوضاء',
                'slug' => 'wireless-anc-headphones',
                'description' => 'بطارية تدوم 30 ساعة مع عزل ضوضاء نشط وصوت نقي.',
                'status' => 'active',
                'track_inventory' => true,
            ]);

            $hpVariant = ProductVariant::create([
                'product_id' => $headphones->id,
                'title' => 'أسود مطفي',
                'sku' => 'HP-ANC-BLK',
                'price' => 1850,
                'compare_at_price' => 2200,
                'stock' => 8,
                'low_stock_threshold' => 4,
                'is_default' => true,
            ]);

            StockMovement::create([
                'product_variant_id' => $hpVariant->id,
                'user_id' => $owner->id,
                'quantity_change' => $hpVariant->stock,
                'stock_after' => $hpVariant->stock,
                'reason' => 'initial',
                'note' => 'رصيد افتتاحي تجريبي',
            ]);
        }

        $this->seedExtraProducts();
        $this->seedHistory($owner);
    }

    /**
     * A few more products across a third category so the dashboard charts have something to show.
     */
    private function seedExtraProducts(): void
    {
        $home = Category::firstOrCreate(
            ['slug' => 'home-kitchen'],
            ['name' => 'المنزل والمطبخ', 'sort_order' => 3, 'is_active' => true]
        );

        $catalog = [
            ['slug' => 'ceramic-mug-set', 'name' => 'طقم أكواب سيراميك', 'category' => $home, 'sku' => 'MUG-SET-6', 'price' => 420, 'stock' => 0, 'threshold' => 5],
            ['slug' => 'cast-iron-pan', 'name' => 'مقلاة حديد زهر 28 سم', 'category' => $home, 'sku' => 'PAN-CI-28', 'price' => 890, 'stock' => 25, 'threshold' => 6],
            ['slug' => 'denim-jacket', 'name' => 'جاكيت جينز', 'category' => Category::where('slug', 'apparel')->first(), 'sku' => 'JKT-DNM-L', 'price' => 1250, 'stock' => 18, 'threshold' => 5],
            ['slug' => 'usb-c-hub', 'name' => 'موزع USB-C سباعي', 'category' => Category::where('slug', 'electronics')->first(), 'sku' => 'HUB-USBC-7', 'price' => 760, 'stock' => 4, 'threshold' => 5],
        ];

        foreach ($catalog as $item) {
            if (Product::query()->where('slug', $item['slug'])->exists()) {
                continue;
            }

            $product = Product::create([
                'category_id' => $item['category']?->id,
                'name' => $item['name'],
                'slug' => $item['slug'],
                'description' => 'منتج تجريبي لعرض لوحة التحكم.',
                'status' => 'active',
                'track_inventory' => true,
            ]);

            ProductVariant::create([
                'product_id' => $product->id,
                'title' => 'افتراضي',
                'sku' => $item['sku'],
                'price' => $item['price'],
                'stock' => $item['stock'],
                'low_stock_threshold' => $item['threshold'],
                'is_default' => true,
            ]);
        }
    }

    /**
     * Rebuilds a believable 14-day stock history (sales + restocks) for every variant.
     * The walk is anchored on each variant's current stock so the ledger always reconciles.
     */
    private function seedHistory(User $owner): void
    {
        if (StockMovement::query()->where('reason', 'sale')->exists()) {
            return;
        }

        StockMovement::query()->delete();
        mt_srand(2026);

        foreach (ProductVariant::query()->get() as $variant) {
            $events = [];

            for ($day = 12; $day >= 0; $day--) {
                if (mt_rand(1, 10) <= 7) {
                    $events[] = ['day' => $day, 'delta' => -mt_rand(1, 4), 'reason' => 'sale'];
                }
                if (mt_rand(1, 9) === 1) {
                    $events[] = ['day' => $day, 'delta' => mt_rand(6, 14), 'reason' => 'restock'];
                }
            }

            // Walk backwards from the current stock; skip any event that would have required a negative balance.
            $after = $variant->stock;
            $kept = [];
            foreach (array_reverse($events) as $event) {
                $before = $after - $event['delta'];
                if ($before < 0) {
                    continue;
                }
                $kept[] = $event;
                $after = $before;
            }

            $events = array_reverse($kept);
            $opening = $after;

            $this->record($variant, $owner, now()->subDays(14)->setTime(9, 0), $opening, $opening, 'initial', 'رصيد افتتاحي');

            $running = $opening;
            foreach ($events as $event) {
                $running += $event['delta'];
                $this->record(
                    $variant,
                    $owner,
                    now()->subDays($event['day'])->setTime(mt_rand(9, 21), mt_rand(0, 59)),
                    $event['delta'],
                    $running,
                    $event['reason'],
                    $event['reason'] === 'sale' ? 'مبيعات تجريبية' : 'توريد من المورد',
                );
            }
        }
    }

    private function record(ProductVariant $variant, User $owner, $at, int $change, int $after, string $reason, string $note): void
    {
        $movement = new StockMovement([
            'product_variant_id' => $variant->id,
            'user_id' => $owner->id,
            'quantity_change' => $change,
            'stock_after' => $after,
            'reason' => $reason,
            'note' => $note,
        ]);
        $movement->created_at = $at;
        $movement->updated_at = $at;
        $movement->save();
    }
}
