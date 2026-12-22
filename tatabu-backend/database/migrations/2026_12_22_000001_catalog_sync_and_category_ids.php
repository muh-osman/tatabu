<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->timestamp('catalog_synced_at')->nullable()->after('product_insight_rules');
            $table->string('catalog_sync_error', 500)->nullable()->after('catalog_synced_at');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->nullable()->default(null)->change();
        });

        Schema::table('store_categories', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'name']);
            $table->unique(['store_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('store_categories', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'external_id']);
            $table->unique(['store_id', 'name']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->default(0)->nullable(false)->change();
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['catalog_synced_at', 'catalog_sync_error']);
        });
    }
};
