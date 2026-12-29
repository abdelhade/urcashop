<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    private const SERIES_DAYS = 14;

    public function index(): InertiaResponse
    {
        /** @var Tenant $currentTenant */
        $currentTenant = tenant();
        $settings = StoreSetting::current();

        $trackedVariants = fn () => ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('track_inventory', true)->where('status', '!=', 'archived'));

        $lowStockVariants = $trackedVariants()
            ->with('product:id,name,slug,track_inventory')
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->orderBy('stock')
            ->limit(8)
            ->get();

        $outOfStock = $trackedVariants()->where('stock', 0)->count();
        $lowStock = $trackedVariants()->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold')->count();
        $trackedTotal = $trackedVariants()->count();

        $inventoryTotals = ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('status', '!=', 'archived'))
            ->selectRaw('COALESCE(SUM(stock), 0) as units, COALESCE(SUM(stock * price), 0) as value')
            ->first();

        $recentMovements = StockMovement::query()
            ->with(['variant.product:id,name', 'user:id,name'])
            ->latest()
            ->limit(8)
            ->get();

        $series = $this->movementSeries($settings->timezone ?: 'Africa/Cairo');

        $categoryUnits = DB::table('product_variants as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.status', '!=', 'archived')
            ->groupBy('c.id', 'c.name')
            ->orderByDesc(DB::raw('SUM(v.stock)'))
            ->limit(8)
            ->get([
                DB::raw("COALESCE(c.name, 'بدون تصنيف') as name"),
                DB::raw('COALESCE(SUM(v.stock), 0) as units'),
                DB::raw('COUNT(DISTINCT p.id) as products'),
            ])
            ->map(fn ($row) => [
                'label' => $row->name,
                'value' => (int) $row->units,
                'hint' => $row->products.' منتج',
            ])
            ->values();

        return Inertia::render('Tenant/Dashboard/Index', [
            'stats' => [
                'products_total' => Product::query()->count(),
                'products_active' => Product::query()->where('status', 'active')->count(),
                'products_limit' => $currentTenant->maxProducts(),
                'categories_total' => Category::query()->count(),
                'low_stock_count' => $lowStock,
                'out_of_stock_count' => $outOfStock,
                'units_total' => (int) ($inventoryTotals->units ?? 0),
                'stock_value' => round((float) ($inventoryTotals->value ?? 0), 2),
            ],
            'charts' => [
                'movements' => $series,
                'stock_health' => [
                    'healthy' => max($trackedTotal - $lowStock - $outOfStock, 0),
                    'low' => $lowStock,
                    'out' => $outOfStock,
                ],
                'category_units' => $categoryUnits,
            ],
            'lowStockVariants' => $lowStockVariants,
            'recentMovements' => $recentMovements,
            'settings' => $settings,
            'currencies' => config('plans.supported_currencies'),
            'planInfo' => $currentTenant->planConfig(),
            'billing' => $currentTenant->billingSummary(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'currency' => ['required', Rule::in(array_keys(config('plans.supported_currencies', ['EGP' => 'EGP'])))],
            'locale' => ['required', Rule::in(['ar', 'en'])],
            'timezone' => ['required', 'string', 'max:64'],
            'onboarding_completed' => ['boolean'],
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            ...$validated,
            'onboarding_completed' => (bool) ($validated['onboarding_completed'] ?? true),
        ]);

        tenant()->update([
            'name' => $validated['store_name'],
        ]);

        return back()->with('success', 'تم حفظ إعدادات المتجر بنجاح.');
    }

    /**
     * Daily stock inflow (restocks) vs outflow (sales / adjustments) for the last N days,
     * bucketed by the store's own timezone. The opening balance ("initial") is excluded.
     *
     * @return array<int, array{label: string, full: string, a: int, b: int}>
     */
    private function movementSeries(string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $from = $today->subDays(self::SERIES_DAYS - 1);

        $movements = StockMovement::query()
            ->where('reason', '!=', 'initial')
            ->where('created_at', '>=', $from->setTimezone(config('app.timezone')))
            ->get(['quantity_change', 'created_at']);

        $buckets = [];
        foreach ($movements as $movement) {
            $day = $movement->created_at->copy()->setTimezone($timezone)->format('Y-m-d');
            $buckets[$day]['in'] = ($buckets[$day]['in'] ?? 0) + max($movement->quantity_change, 0);
            $buckets[$day]['out'] = ($buckets[$day]['out'] ?? 0) + abs(min($movement->quantity_change, 0));
        }

        $series = [];
        for ($i = 0; $i < self::SERIES_DAYS; $i++) {
            $date = $from->addDays($i);
            $key = $date->format('Y-m-d');
            $series[] = [
                'label' => $date->format('j/n'),
                'full' => $key,
                'a' => (int) ($buckets[$key]['in'] ?? 0),
                'b' => (int) ($buckets[$key]['out'] ?? 0),
            ];
        }

        return $series;
    }
}
