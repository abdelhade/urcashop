<?php

namespace App\Services\Platform;

use App\Models\Order;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Reads numbers from inside a store's own database for the platform admin. */
class TenantMetrics
{
    /**
     * FR-PLT-11: sales of orders delivered within the period (subtotal − discount, shipping excluded).
     *
     * @return array{gmv: float, orders: int, currency: string}
     */
    public function deliveredSales(Tenant $tenant, CarbonInterface $from, CarbonInterface $to): array
    {
        return $tenant->run(function () use ($from, $to) {
            $currency = $this->storeCurrency();

            if (! Schema::hasTable('orders') || ! Schema::hasTable('order_status_histories')) {
                return ['gmv' => 0.0, 'orders' => 0, 'currency' => $currency];
            }

            $delivered = DB::table('order_status_histories')
                ->where('to_status', Order::STATUS_DELIVERED)
                ->whereBetween('created_at', [$from, $to])
                ->distinct()
                ->pluck('order_id');

            $row = DB::table('orders')
                ->whereIn('id', $delivered)
                ->where('status', Order::STATUS_DELIVERED)
                ->selectRaw('COUNT(*) as c, COALESCE(SUM(subtotal - discount), 0) as gmv')
                ->first();

            return ['gmv' => round((float) $row->gmv, 2), 'orders' => (int) $row->c, 'currency' => $currency];
        });
    }

    /**
     * Overview shown on the admin store page. Returns null when the store database is unreachable.
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(Tenant $tenant): ?array
    {
        try {
            return $tenant->run(function () {
                $owner = DB::table('users')->where('role', 'owner')->orderBy('id')->first(['id', 'name', 'email']);
                $hasOrders = Schema::hasTable('orders');

                return [
                    'owner' => $owner ? ['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email] : null,
                    'currency' => $this->storeCurrency(),
                    'products' => Schema::hasTable('products') ? DB::table('products')->count() : 0,
                    'staff' => DB::table('users')->whereIn('role', ['owner', 'admin', 'staff'])->count(),
                    'customers' => DB::table('users')->where('role', 'customer')->count(),
                    'orders' => $hasOrders ? DB::table('orders')->count() : 0,
                    'orders_month' => $hasOrders ? DB::table('orders')->where('created_at', '>=', now()->startOfMonth())->count() : 0,
                    'sales_total' => $hasOrders
                        ? round((float) DB::table('orders')->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED, Order::STATUS_PENDING_PAYMENT])->sum('total'), 2)
                        : 0.0,
                    'last_order_at' => $hasOrders ? DB::table('orders')->max('created_at') : null,
                ];
            });
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Owner's email for the tenants list; null when the store database is unreachable. */
    public function ownerEmail(Tenant $tenant): ?string
    {
        try {
            return $tenant->run(fn () => DB::table('users')->where('role', 'owner')->orderBy('id')->value('email'));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function ownerId(Tenant $tenant): ?string
    {
        $id = $tenant->run(fn () => DB::table('users')->where('role', 'owner')->orderBy('id')->value('id'));

        return $id === null ? null : (string) $id;
    }

    private function storeCurrency(): string
    {
        return Schema::hasTable('store_settings')
            ? (string) (DB::table('store_settings')->value('currency') ?: 'EGP')
            : 'EGP';
    }
}
