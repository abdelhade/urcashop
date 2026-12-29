<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('billing_mode', 20)->default('free')->after('name');
            $table->decimal('order_fee', 10, 2)->default(0)->after('commission_rate');
            $table->decimal('discount_rate', 5, 4)->default(0)->after('order_fee');
            $table->decimal('setup_fee', 12, 2)->default(0)->after('discount_rate');
            $table->decimal('invoice_threshold', 12, 2)->nullable()->after('setup_fee');
            $table->unsignedInteger('max_completed_orders')->nullable()->after('invoice_threshold');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->decimal('wallet_balance', 12, 2)->default(0)->after('current_period_ends_at');
            $table->unsignedInteger('completed_orders_count')->default(0)->after('wallet_balance');
            $table->decimal('unbilled_amount', 12, 2)->default(0)->after('completed_orders_count');
            $table->unsignedInteger('unbilled_orders_count')->default(0)->after('unbilled_amount');
            $table->timestamp('unbilled_since')->nullable()->after('unbilled_orders_count');
            $table->timestamp('setup_fee_paid_at')->nullable()->after('unbilled_since');
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            // Nullable so the ledger survives the 30-day purge of a cancelled store.
            $table->string('tenant_id')->nullable()->index();
            $table->string('type', 30)->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2)->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['tenant_id', 'type', 'reference']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->string('type', 20)->default('usage')->after('plan_name');
            $table->decimal('setup_amount', 12, 2)->default(0)->after('subscription_amount');
            $table->decimal('usage_amount', 12, 2)->default(0)->after('setup_amount');
            $table->decimal('order_fee', 10, 2)->nullable()->after('usage_amount');
        });

        // Usage invoices are issued when the accrued amount hits the plan threshold,
        // which is not tied to a calendar month, so the monthly uniqueness no longer applies.
        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'period_start']);
        });

        // Stores on the retired plans (basic/pro/enterprise) fall back to free;
        // the admin can reassign them to prepaid / invoice / annual afterwards.
        DB::table('tenants')
            ->whereNotIn('plan', ['free', 'prepaid', 'invoice', 'annual'])
            ->update(['plan' => 'free', 'billing_cycle' => 'monthly']);

        DB::table('plans')->whereIn('key', ['basic', 'pro', 'enterprise'])->delete();

        $order = 0;
        foreach (config('plans.plans', []) as $key => $plan) {
            $values = [
                'name' => $plan['name'],
                'billing_mode' => $plan['billing_mode'] ?? $key,
                'price_monthly' => $plan['price_monthly'] ?? null,
                'price_yearly' => $plan['price_yearly'] ?? null,
                'commission_rate' => 0,
                'order_fee' => $plan['order_fee'] ?? 0,
                'discount_rate' => $plan['discount_rate'] ?? 0,
                'setup_fee' => $plan['setup_fee'] ?? 0,
                'invoice_threshold' => $plan['invoice_threshold'] ?? null,
                'max_completed_orders' => $plan['max_completed_orders'] ?? null,
                'max_products' => $plan['max_products'] ?? null,
                'max_staff' => $plan['max_staff'] ?? null,
                'features' => json_encode($plan['features'] ?? []),
                'is_active' => true,
                'is_public' => true,
                'sort_order' => $order++,
                'updated_at' => now(),
            ];

            if (DB::table('plans')->where('key', $key)->exists()) {
                DB::table('plans')->where('key', $key)->update($values);
            } else {
                DB::table('plans')->insert($values + ['key' => $key, 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->dropColumn(['type', 'setup_amount', 'usage_amount', 'order_fee']);
        });

        Schema::dropIfExists('wallet_transactions');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['wallet_balance', 'completed_orders_count', 'unbilled_amount', 'unbilled_orders_count', 'unbilled_since', 'setup_fee_paid_at']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['billing_mode', 'order_fee', 'discount_rate', 'setup_fee', 'invoice_threshold', 'max_completed_orders']);
        });
    }
};
