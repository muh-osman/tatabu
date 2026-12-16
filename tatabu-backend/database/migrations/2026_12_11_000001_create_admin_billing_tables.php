<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->after('email');
            $table->timestamp('last_login_at')->nullable()->after('must_set_password');
            $table->timestamp('suspended_at')->nullable()->after('last_login_at');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedInteger('duration_days');
            $table->unsignedInteger('store_limit')->nullable();
            $table->text('features')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price', 10, 2)->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('store_limit')->nullable();
            $table->boolean('pending_trial')->default(false);
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->date('paid_on');
            $table->string('method');
            $table->string('reference')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'paid_on']);
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->timestamps();

            $table->index(['subject_user_id', 'id']);
        });

        $now = now();
        DB::table('plans')->insert([
            [
                'slug' => 'trial',
                'name' => 'تجريبية',
                'price' => 0,
                'duration_days' => 14,
                'store_limit' => 1,
                'features' => 'رحلة العميل، الزيارات، أداء المنتجات',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'basic',
                'name' => 'الأساسية',
                'price' => 199,
                'duration_days' => 30,
                'store_limit' => 1,
                'features' => 'رحلة العميل، الزيارات، أداء المنتجات',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'pro',
                'name' => 'الاحترافية',
                'price' => 499,
                'duration_days' => 30,
                'store_limit' => 2,
                'features' => 'التحليلات وربط المنصات الإعلانية',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'last_login_at', 'suspended_at']);
        });
    }
};
