<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salla_store_id')->unique();
            $table->string('name')->nullable();
            $table->string('domain')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['store_id', 'user_id']);
        });

        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->uuid('visitor_id')->index();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->dateTime('first_seen_at');
            $table->timestamps();

            $table->unique(['visitor_id', 'store_id']);
        });

        Schema::create('tracking_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('session_id')->index();
            $table->foreignId('visitor_id')->constrained('visitors')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->text('entry_url');
            $table->dateTime('started_at');
            $table->dateTime('last_activity_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'store_id']);
            $table->index(['store_id', 'started_at']);
        });

        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracking_session_id')->constrained('tracking_sessions')->cascadeOnDelete();
            $table->text('url');
            $table->dateTime('viewed_at');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestamps();

            $table->index(['tracking_session_id', 'viewed_at']);
        });

        Schema::create('event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracking_session_id')->constrained('tracking_sessions')->cascadeOnDelete();
            $table->string('type');
            $table->json('meta')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['tracking_session_id', 'type']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salla_order_id');
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_session_id')->nullable()->constrained('tracking_sessions')->nullOnDelete();
            $table->foreignId('visitor_id')->nullable()->constrained('visitors')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('phone')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->string('first_entry_url')->nullable();
            $table->string('last_entry_url')->nullable();
            $table->unsignedInteger('sessions_count')->default(0);
            $table->dateTime('ordered_at')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();

            $table->unique(['salla_order_id', 'store_id']);
            $table->index(['store_id', 'ordered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('event_logs');
        Schema::dropIfExists('page_views');
        Schema::dropIfExists('tracking_sessions');
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('stores');
    }
};
