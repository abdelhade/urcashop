<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\StorefrontCatalog;
use App\Support\StorefrontConfig;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StorefrontController extends Controller
{
    private const HOME_TITLES = [
        'best_sellers' => 'الأكثر مبيعًا',
        'most_visited' => 'الأكثر زيارة',
        'new_arrivals' => 'وصل حديثًا',
        'on_sale' => 'عروض وتخفيضات',
    ];

    private const PRODUCT_TITLES = [
        'recommended' => 'منتجات مرشحة لك',
        'most_visited' => 'الأكثر زيارة',
        'new_arrivals' => 'وصل حديثًا',
    ];

    public function __construct(private StorefrontCatalog $catalog) {}

    public function home(Request $request): InertiaResponse
    {
        $categorySlug = (string) $request->query('category', '');
        $search = trim((string) $request->query('q', ''));
        $settings = StoreSetting::current();

        // Visitors only get slides that are switched on and inside their dates.
        $config = $settings->storefront;
        $config['home']['carousel']['slides'] = StorefrontConfig::liveSlides($config['home']['carousel']['slides']);
        $settings->storefront = $config;

        $home = $settings->storefront['home'];

        $categories = fn () => Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $products = $this->catalog->cards()
            ->when($categorySlug !== '', function ($q) use ($categorySlug) {
                $q->whereHas('category', fn ($cq) => $cq->where('slug', $categorySlug));
            })
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(in_array($home['all_products']['per_page'], StorefrontConfig::PER_PAGE, true) ? $home['all_products']['per_page'] : 12)
            ->withQueryString();

        $filtered = $categorySlug !== '' || $search !== '' || $request->query('page', 1) > 1;

        // Closures: loading the next page of products only re-evaluates `products`.
        return Inertia::render('Tenant/Storefront/Home', [
            'storeSettings' => $settings,
            'categories' => $categories,
            'products' => Inertia::scroll($products),
            'sections' => fn () => $filtered ? [] : $this->homeSections($home['sections']),
            'filters' => [
                'category' => $categorySlug,
                'q' => $search,
            ],
        ]);
    }

    public function showProduct(Request $request, string $slug): InertiaResponse
    {
        $product = Product::query()
            ->active()
            ->with(['category:id,name,slug', 'variants', 'images'])
            ->where('slug', $slug)
            ->firstOrFail();

        $this->catalog->recordVisit($request, $product);

        $settings = StoreSetting::current();

        return Inertia::render('Tenant/Storefront/ProductShow', [
            'storeSettings' => $settings,
            'product' => $product,
            'sections' => $this->productSections($settings->storefront['product'], $product),
        ]);
    }

    /**
     * @param  array<string, array{enabled: bool, limit: int}>  $config
     * @return list<array{key: string, title: string, products: mixed}>
     */
    private function homeSections(array $config): array
    {
        $sections = [];

        foreach (StorefrontConfig::HOME_SECTIONS as $key) {
            if (! ($config[$key]['enabled'] ?? false)) {
                continue;
            }

            $limit = $this->limit($config[$key]['limit'] ?? 4);
            $products = match ($key) {
                'best_sellers' => $this->catalog->bestSellers($limit),
                'most_visited' => $this->catalog->mostVisited($limit),
                'new_arrivals' => $this->catalog->newArrivals($limit),
                'on_sale' => $this->catalog->onSale($limit),
            };

            if ($products->isNotEmpty()) {
                $sections[] = ['key' => $key, 'title' => self::HOME_TITLES[$key], 'products' => $products];
            }
        }

        return $sections;
    }

    /**
     * @param  array<string, array{enabled: bool, limit: int}>  $config
     * @return list<array{key: string, title: string, products: mixed}>
     */
    private function productSections(array $config, Product $product): array
    {
        $sections = [];

        foreach (StorefrontConfig::PRODUCT_SECTIONS as $key) {
            if (! ($config[$key]['enabled'] ?? false)) {
                continue;
            }

            $limit = $this->limit($config[$key]['limit'] ?? 4);
            $products = match ($key) {
                'recommended' => $this->catalog->recommendedFor($product, $limit),
                'most_visited' => $this->catalog->mostVisited($limit, $product->id),
                'new_arrivals' => $this->catalog->newArrivals($limit, $product->id),
            };

            if ($products->isNotEmpty()) {
                $sections[] = ['key' => $key, 'title' => self::PRODUCT_TITLES[$key], 'products' => $products];
            }
        }

        return $sections;
    }

    private function limit(mixed $value): int
    {
        return in_array($value, StorefrontConfig::LIMITS, true) ? $value : 4;
    }
}
