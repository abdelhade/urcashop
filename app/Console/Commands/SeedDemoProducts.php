<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Fills one store with fake products for load and UI testing.
 * Rows are bulk-inserted straight into the tenant database, so plan limits and events are bypassed.
 * Everything it creates is recognisable by the "demo-" slug prefix, which --purge uses to clean up.
 */
class SeedDemoProducts extends Command
{
    protected $signature = 'demo:products
        {tenant? : Tenant id, full domain (urca.urcashop.com) or just its subdomain (urca); omit it to pick from a list}
        {--count=50000 : Number of products to create}
        {--chunk=1000 : Rows per insert batch}
        {--purge : Delete previously generated demo products and categories instead}
        {--force : Skip the confirmation question}';

    protected $description = 'Generate fake products (with variants and stock) for one store, e.g. 50,000 for load testing';

    private const CATALOG = [
        'ملابس رجالي' => ['قميص', 'بنطلون جينز', 'جاكيت', 'تيشيرت', 'حذاء رياضي', 'بدلة', 'حزام جلد'],
        'ملابس حريمي' => ['فستان', 'عباية', 'حجاب', 'بلوزة', 'حقيبة يد', 'تنورة', 'كارديجان'],
        'إلكترونيات' => ['سماعة لاسلكية', 'شاحن سريع', 'باور بانك', 'كاميرا مراقبة', 'ساعة ذكية', 'ماوس', 'كيبورد'],
        'منزل ومطبخ' => ['طقم أواني', 'مزهرية', 'مفرش سرير', 'خلاط كهربائي', 'مصباح مكتب', 'سجادة', 'وسادة'],
        'جمال وعناية' => ['كريم ترطيب', 'عطر', 'شامبو', 'مكياج', 'سيروم وجه', 'مجفف شعر', 'ماكينة حلاقة'],
        'أطفال وألعاب' => ['لعبة تركيب', 'عربة أطفال', 'حقيبة مدرسية', 'ملابس أطفال', 'دمية', 'سيارة تحكم'],
        'رياضة ولياقة' => ['دمبل', 'سجادة يوجا', 'دراجة', 'كرة قدم', 'زجاجة مياه رياضية', 'حبل قفز'],
        'هدايا ومأكولات' => ['علبة شوكولاتة', 'سلة هدايا', 'قهوة محمصة', 'تمور فاخرة', 'عسل طبيعي', 'كيكة'],
    ];

    private const ADJECTIVES = ['كلاسيك', 'عصري', 'فاخر', 'اقتصادي', 'أصلي', 'مميز', 'خفيف', 'متين', 'أنيق', 'عملي'];

    private const COLORS = ['أسود', 'أبيض', 'أزرق', 'أحمر', 'رمادي', 'بيج', 'أخضر', 'بني', 'وردي'];

    private const SIZES = ['S', 'M', 'L', 'XL'];

    public function handle(): int
    {
        $needle = $this->argument('tenant');

        if (blank($needle)) {
            $needle = $this->pickTenant();

            if ($needle === null) {
                $this->error('There are no stores yet.');

                return self::FAILURE;
            }
        }

        $tenant = $this->resolveTenant((string) $needle);

        if (! $tenant) {
            $this->error("Store \"{$needle}\" not found. Available stores:");
            $this->table(['id', 'name', 'domain'], $this->tenantRows());

            return self::FAILURE;
        }

        $domain = $tenant->primaryDomain() ?? '-';
        $action = $this->option('purge') ? 'DELETE the demo products of' : 'ADD '.number_format((int) $this->option('count')).' demo products to';

        if (! $this->option('force') && ! $this->confirm("About to {$action} ONLY this store: {$tenant->name} ({$domain}). Continue?")) {
            $this->warn('Cancelled. Nothing was changed.');

            return self::SUCCESS;
        }

        tenancy()->initialize($tenant);

        try {
            return $this->option('purge') ? $this->purge($tenant) : $this->seed($tenant);
        } finally {
            tenancy()->end();
        }
    }

    private function seed(Tenant $tenant): int
    {
        $count = max(1, (int) $this->option('count'));
        $chunk = max(100, min(2000, (int) $this->option('chunk')));
        $started = microtime(true);

        DB::connection()->disableQueryLog();

        $categories = $this->ensureCategories();
        $categoryIds = array_values($categories);
        $nextId = (int) DB::table('products')->max('id') + 1;
        $this->info("Seeding {$count} products into {$tenant->name} ({$tenant->id})...");

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        $created = 0;
        $variantsTotal = 0;
        $catalog = array_values(self::CATALOG);
        $hasViews = Schema::hasColumn('products', 'views_count');

        while ($created < $count) {
            $size = min($chunk, $count - $created);
            $products = [];
            $variants = [];
            $now = now();

            for ($i = 0; $i < $size; $i++) {
                $number = $created + $i + 1;
                $id = $nextId++;
                $group = $number % count($categoryIds);
                $type = $catalog[$group][array_rand($catalog[$group])];
                $name = $type.' '.self::ADJECTIVES[array_rand(self::ADJECTIVES)].' '.self::COLORS[array_rand(self::COLORS)].' '.$number;
                $createdAt = $now->copy()->subMinutes(random_int(0, 60 * 24 * 90));

                $products[] = [
                    'id' => $id,
                    'category_id' => $categoryIds[$group],
                    'name' => $name,
                    'slug' => 'demo-'.$number.'-'.Str::lower(Str::random(4)),
                    'description' => "{$type} بجودة عالية وخامات مختارة بعناية، مناسب للاستخدام اليومي. منتج تجريبي رقم {$number}.",
                    'status' => random_int(1, 100) <= 97 ? 'active' : 'draft',
                    'track_inventory' => true,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];

                // Stores that haven't run the latest tenant migration have no visit counter yet.
                if ($hasViews) {
                    $products[array_key_last($products)]['views_count'] = random_int(1, 100) <= 70 ? random_int(0, 400) : random_int(400, 20000);
                }

                $price = random_int(5, 400) * 10;
                $options = random_int(1, 100) <= 20 ? self::SIZES : [null];

                foreach ($options as $k => $option) {
                    $variants[] = [
                        'product_id' => $id,
                        'title' => $option ? "المقاس {$option}" : 'افتراضي',
                        'sku' => sprintf('DEMO-%06d%s', $number, $option ? '-'.$option : ''),
                        'options' => $option ? json_encode(['المقاس' => $option], JSON_UNESCAPED_UNICODE) : null,
                        'price' => $price,
                        'compare_at_price' => random_int(1, 100) <= 25 ? round($price * (random_int(115, 160) / 100), 2) : null,
                        'stock' => random_int(1, 100) <= 6 ? 0 : random_int(1, 200),
                        'low_stock_threshold' => 5,
                        'is_default' => $k === 0,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                }
            }

            DB::transaction(function () use ($products, $variants) {
                DB::table('products')->insert($products);

                foreach (array_chunk($variants, 1000) as $batch) {
                    DB::table('product_variants')->insert($batch);
                }
            });

            $created += $size;
            $variantsTotal += count($variants);
            $bar->advance($size);
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf('Done: %d products, %d variants in %.1fs. Remove them with: php artisan demo:products %s --purge', $created, $variantsTotal, microtime(true) - $started, $this->argument('tenant')));

        return self::SUCCESS;
    }

    private function purge(Tenant $tenant): int
    {
        $demoProducts = DB::table('products')->where('slug', 'like', 'demo-%')->select('id');

        DB::table('product_images')->whereIn('product_id', clone $demoProducts)->delete();

        $variants = 0;
        do {
            $deleted = DB::table('product_variants')
                ->whereIn('product_id', clone $demoProducts)
                ->limit(10000)
                ->delete();
            $variants += $deleted;
        } while ($deleted > 0);

        $products = 0;
        do {
            $deleted = DB::table('products')->where('slug', 'like', 'demo-%')->limit(10000)->delete();
            $products += $deleted;
        } while ($deleted > 0);

        $categories = DB::table('categories')->where('slug', 'like', 'demo-cat-%')->delete();

        $this->info("Removed {$products} products, {$variants} variants and {$categories} categories from {$tenant->name}.");

        return self::SUCCESS;
    }

    /** @return array<string, int> category name => id */
    private function ensureCategories(): array
    {
        $ids = [];

        foreach (array_keys(self::CATALOG) as $i => $name) {
            $slug = 'demo-cat-'.($i + 1);
            $existing = DB::table('categories')->where('slug', $slug)->value('id');

            $ids[$name] = $existing ?? DB::table('categories')->insertGetId([
                'name' => $name,
                'slug' => $slug,
                'sort_order' => $i,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /** @return array<int, array{string, string, string}> */
    private function tenantRows(): array
    {
        return Tenant::query()->with('domains')->orderBy('id')->get()
            ->map(fn (Tenant $t) => [(string) $t->id, (string) $t->name, $t->primaryDomain() ?? '-'])
            ->all();
    }

    /** Interactive menu: shows every store so the right one is chosen by name, not by memory. */
    private function pickTenant(): ?string
    {
        $rows = $this->tenantRows();

        if ($rows === []) {
            return null;
        }

        $labels = [];
        foreach ($rows as [$id, $name, $domain]) {
            $labels[$id] = "{$id} — {$name} ({$domain})";
        }

        $choice = $this->choice('Which store?', array_values($labels));

        return (string) array_search($choice, $labels, true);
    }

    private function resolveTenant(string $needle): ?Tenant
    {
        if ($tenant = Tenant::query()->find($needle)) {
            return $tenant;
        }

        $domain = Domain::query()
            ->where('domain', $needle)
            ->orWhere('domain', 'like', $needle.'.%')
            ->first();

        return $domain?->tenant;
    }
}
