<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name');
            $table->decimal('price_monthly', 10, 2)->nullable();
            $table->decimal('price_yearly', 10, 2)->nullable();
            $table->decimal('commission_rate', 5, 4)->default(0);
            $table->unsignedInteger('max_products')->nullable();
            $table->unsignedInteger('max_staff')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Seed from config/plans.php so existing installs keep the same limits (PRD §8).
        $order = 0;
        foreach (config('plans.plans', []) as $key => $plan) {
            $monthly = $plan['price_monthly'] ?? null;

            DB::table('plans')->insert([
                'key' => $key,
                'name' => $plan['name'],
                'price_monthly' => $monthly,
                'price_yearly' => $monthly === null ? null : $monthly * 10,
                'commission_rate' => $plan['commission_rate'] ?? 0,
                'max_products' => $plan['max_products'] ?? null,
                'max_staff' => $plan['max_staff'] ?? null,
                'features' => json_encode($plan['features'] ?? []),
                'is_active' => true,
                'is_public' => true,
                'sort_order' => $order++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
