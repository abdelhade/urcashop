<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            // Nullable so invoices survive the 30-day purge of a cancelled store (accounting records).
            $table->string('tenant_id')->nullable()->index();
            $table->string('tenant_name');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('plan_key', 30);
            $table->string('plan_name');
            $table->string('billing_cycle', 10)->default('monthly');
            $table->decimal('subscription_amount', 12, 2)->default(0);
            $table->string('store_currency', 3)->default('EGP');
            $table->decimal('gmv', 14, 2)->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('commission_rate', 5, 4)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('status', 15)->default('issued')->index();
            $table->text('note')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'period_start']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_invoices');
    }
};
