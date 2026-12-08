<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('platform')->default('salla')->after('id');
            $table->string('external_store_id')->nullable()->after('salla_store_id');
            $table->text('authorization_token')->nullable()->after('refresh_token');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->unsignedBigInteger('salla_store_id')->nullable()->change();
            $table->unique(['platform', 'external_store_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('external_order_id')->nullable()->after('salla_order_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('salla_order_id')->nullable()->change();
            $table->unique(['store_id', 'external_order_id']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('external_product_id');
            $table->string('name')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->string('currency', 8)->nullable();
            $table->text('image_url')->nullable();
            $table->text('url')->nullable();
            $table->string('status')->default('published');
            $table->timestamps();

            $table->unique(['store_id', 'external_product_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_product_id')->nullable();
            $table->string('name')->nullable();
            $table->string('sku')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['order_id', 'external_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('products');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'external_order_id']);
            $table->dropColumn('external_order_id');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropUnique(['platform', 'external_store_id']);
            $table->dropColumn(['platform', 'external_store_id', 'authorization_token']);
        });
    }
};
