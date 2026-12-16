<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->char('code', 5);
            $table->string('name', 100);
            $table->text('destination_url');
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['store_id', 'code']);
            $table->index(['store_id', 'status']);
        });

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->foreignId('tracking_link_id')->nullable()->after('store_id')->constrained('tracking_links')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tracking_link_id');
        });

        Schema::dropIfExists('tracking_links');
    }
};
