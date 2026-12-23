<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->text('integrations')->nullable(); // encrypted JSON: connection settings per program
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('external_source', 30)->nullable(); // e.g. "urca"
            $table->string('external_code', 80)->nullable();
            $table->timestamp('external_synced_at')->nullable();
            $table->index(['external_source', 'external_code']);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex(['external_source', 'external_code']);
            $table->dropColumn(['external_source', 'external_code', 'external_synced_at']);
        });

        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn('integrations');
        });
    }
};
