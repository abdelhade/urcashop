<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The product lists shown in the storefront's extra sections (home page and product page). */
class StorefrontCatalog
{
    /** @var array<string, bool> */
    private static array $hasViews = [];

    /** @return Builder<Product> */
    public function cards(): Builder
    {
        return Product::query()
            ->active()
            ->with([
                'category:id,name,slug',
                'variants:id,product_id,title,sku,price,compare_at_price,stock,is_default',
                'primaryImage',
            ]);
    }

    /** @return Collection<int, Product> */
    public function newArrivals(int $limit, ?int $exceptId = null): Collection
    {
        return $this->cards()
            ->when($exceptId, fn ($q) => $q->where('products.id', '!=', $exceptId))
            ->latest('products.created_at')
            ->latest('products.id')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Product> */
    public function mostVisited(int $limit, ?int $exceptId = null): Collection
    {
        if (! $this->trackingViews()) {
            return new Collection;
        }

        return $this->cards()
            ->where('products.views_count', '>', 0)
            ->when($exceptId, fn ($q) => $q->where('products.id', '!=', $exceptId))
            ->orderByDesc('products.views_count')
            ->orderByDesc('products.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Ranked by units sold, ignoring orders that never completed or were reversed.
     *
     * @return Collection<int, Product>
     */
    public function bestSellers(int $limit): Collection
    {
        $sold = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereNotNull('oi.product_id')
            ->whereNotIn('o.status', [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED, Order::STATUS_PENDING_PAYMENT])
            ->groupBy('oi.product_id')
            ->selectRaw('oi.product_id as product_id, SUM(oi.quantity) as units')
            ->orderByDesc('units')
            ->orderBy('oi.product_id')
            ->limit($limit * 3)
            ->get()
            ->pluck('units', 'product_id');

        if ($sold->isEmpty()) {
            return new Collection;
        }

        // Over-fetching ranked ids covers products that are no longer active.
        return $this->cards()
            ->whereIn('products.id', $sold->keys())
            ->get()
            ->sortByDesc(fn (Product $p) => (int) ($sold[$p->id] ?? 0))
            ->take($limit)
            ->values();
    }

    /** @return Collection<int, Product> */
    public function onSale(int $limit): Collection
    {
        return $this->cards()
            ->whereHas('variants', fn ($q) => $q->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'))
            ->latest('products.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Same-category products first, topped up with other products so the section isn't left half empty.
     *
     * @return Collection<int, Product>
     */
    public function recommendedFor(Product $product, int $limit): Collection
    {
        $related = $this->cards()
            ->where('products.id', '!=', $product->id)
            ->when($product->category_id, fn ($q) => $q->where('products.category_id', $product->category_id))
            ->inRandomOrder()
            ->limit($limit)
            ->get();

        if ($related->count() >= $limit || ! $product->category_id) {
            return $related;
        }

        $filler = $this->cards()
            ->whereNotIn('products.id', $related->pluck('id')->push($product->id))
            ->inRandomOrder()
            ->limit($limit - $related->count())
            ->get();

        return $related->concat($filler)->values();
    }

    /** Counts one visit per product per browser session; staff browsing their own store don't count. */
    public function recordVisit(Request $request, Product $product): void
    {
        $role = $request->user()?->role;
        if (in_array($role, ['owner', 'admin', 'staff'], true) || ! $this->trackingViews()) {
            return;
        }

        $seen = (array) $request->session()->get('viewed_products', []);
        if (in_array($product->id, $seen, true)) {
            return;
        }

        $request->session()->put('viewed_products', [...$seen, $product->id]);
        DB::table('products')->where('id', $product->id)->increment('views_count');
    }

    private function trackingViews(): bool
    {
        $key = (string) (tenant('id') ?? 'central');

        return self::$hasViews[$key] ??= Schema::hasColumn('products', 'views_count');
    }
}
