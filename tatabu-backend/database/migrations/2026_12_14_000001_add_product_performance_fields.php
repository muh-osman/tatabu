<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('inventory_quantity')->nullable()->after('status');
            $table->boolean('inventory_infinite')->default(false)->after('inventory_quantity');
            $table->decimal('cost', 12, 2)->nullable()->after('inventory_infinite');
            $table->string('category_name')->nullable()->after('cost');
            $table->boolean('has_description')->default(false)->after('category_name');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->json('product_insight_rules')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'inventory_quantity',
                'inventory_infinite',
                'cost',
                'category_name',
                'has_description',
            ]);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('product_insight_rules');
        });
    }
};
