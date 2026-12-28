<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('catalog_sync_status', 20)->nullable()->after('catalog_sync_error');
            $table->timestamp('tracking_started_at')->nullable()->after('catalog_sync_status');
            $table->timestamp('orders_coverage_from')->nullable()->after('tracking_started_at');
            $table->timestamp('orders_coverage_to')->nullable()->after('orders_coverage_from');
            $table->string('orders_sync_status', 20)->nullable()->after('orders_coverage_to');
            $table->string('orders_sync_error', 500)->nullable()->after('orders_sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'catalog_sync_status',
                'tracking_started_at',
                'orders_coverage_from',
                'orders_coverage_to',
                'orders_sync_status',
                'orders_sync_error',
            ]);
        });
    }
};
