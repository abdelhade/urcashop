<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StorefrontController extends Controller
{
    public function home(Request $request): InertiaResponse
    {
        $categorySlug = (string) $request->query('category', '');
        $search = trim((string) $request->query('q', ''));

        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->active()
            ->with([
                'category:id,name,slug',
                'variants:id,product_id,title,sku,price,compare_at_price,stock,is_default',
                'primaryImage',
            ])
            ->when($categorySlug !== '', function ($q) use ($categorySlug) {
                $q->whereHas('category', fn ($cq) => $cq->where('slug', $categorySlug));
            })
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Tenant/Storefront/Home', [
            'storeSettings' => StoreSetting::current(),
            'categories' => $categories,
            'products' => $products,
            'filters' => [
                'category' => $categorySlug,
                'q' => $search,
            ],
        ]);
    }

    public function showProduct(string $slug): InertiaResponse
    {
        $product = Product::query()
            ->active()
            ->with(['category:id,name,slug', 'variants', 'images'])
            ->where('slug', $slug)
            ->firstOrFail();

        $relatedProducts = Product::query()
            ->active()
            ->with(['variants', 'primaryImage'])
            ->where('id', '!=', $product->id)
            ->when($product->category_id, fn ($q) => $q->where('category_id', $product->category_id))
            ->limit(4)
            ->get();

        return Inertia::render('Tenant/Storefront/ProductShow', [
            'storeSettings' => StoreSetting::current(),
            'product' => $product,
            'relatedProducts' => $relatedProducts,
        ]);
    }
}
