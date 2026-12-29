<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Set when the platform per-order fee was charged for this order (on delivery);
            // cleared again when a delivered order is refunded/cancelled.
            $table->timestamp('platform_billed_at')->nullable();
            $table->decimal('platform_fee', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['platform_billed_at', 'platform_fee']);
        });
    }
};
