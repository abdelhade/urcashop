<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('billing_cycle', 10)->default('monthly')->after('status');
            $table->timestamp('current_period_ends_at')->nullable()->after('billing_cycle');
            $table->string('suspended_reason', 40)->nullable()->after('current_period_ends_at');
            $table->timestamp('cancelled_at')->nullable()->after('suspended_reason');
            $table->timestamp('purge_at')->nullable()->index()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['billing_cycle', 'current_period_ends_at', 'suspended_reason', 'cancelled_at', 'purge_at']);
        });
    }
};
