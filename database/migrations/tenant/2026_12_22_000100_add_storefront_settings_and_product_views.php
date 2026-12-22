<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->json('storefront')->nullable();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('views_count')->default(0)->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['views_count']);
            $table->dropColumn('views_count');
        });

        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn('storefront');
        });
    }
};
