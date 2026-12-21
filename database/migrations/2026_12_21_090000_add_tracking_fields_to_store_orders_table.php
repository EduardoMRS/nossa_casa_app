<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $table) {
            $table->string('tracking_code', 120)->nullable()->after('payment_method');
            $table->string('tracking_url', 500)->nullable()->after('tracking_code');
            $table->timestamp('shipped_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $table) {
            $table->dropColumn(['tracking_code', 'tracking_url', 'shipped_at']);
        });
    }
};
