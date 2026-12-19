<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->boolean('cod_enabled')->default(true);

            $table->boolean('stripe_enabled')->default(false);
            $table->text('stripe_secret_key')->nullable();
            $table->text('stripe_webhook_secret')->nullable();

            $table->boolean('paymob_enabled')->default(false);
            $table->text('paymob_api_key')->nullable();
            $table->string('paymob_integration_id', 50)->nullable();
            $table->string('paymob_iframe_id', 50)->nullable();
            $table->text('paymob_hmac_secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn([
                'cod_enabled',
                'stripe_enabled', 'stripe_secret_key', 'stripe_webhook_secret',
                'paymob_enabled', 'paymob_api_key', 'paymob_integration_id', 'paymob_iframe_id', 'paymob_hmac_secret',
            ]);
        });
    }
};
