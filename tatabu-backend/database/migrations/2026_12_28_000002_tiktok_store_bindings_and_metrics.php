<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tiktok_store_bindings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tiktok_connection_id')->constrained('tiktok_connections')->cascadeOnDelete();
            $table->string('advertiser_id');
            $table->string('advertiser_name')->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('binding_version')->default(1);
            $table->timestamps();

            $table->unique('store_id');
            $table->index(['tiktok_connection_id', 'advertiser_id']);
        });

        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->string('currency', 8)->nullable()->after('advertiser_name');
            $table->string('timezone', 64)->nullable()->after('currency');
            $table->dateTime('last_success_at')->nullable()->after('status');
            $table->string('sync_status', 20)->nullable()->after('last_success_at');
            $table->string('catalog_sync_status', 20)->nullable()->after('sync_status');
            $table->string('report_sync_status', 20)->nullable()->after('catalog_sync_status');
            $table->text('sync_error')->nullable()->after('report_sync_status');
            $table->json('advertiser_profiles')->nullable()->after('advertisers');
        });

        Schema::table('tiktok_ad_insights', function (Blueprint $table) {
            $table->unsignedBigInteger('landing_page_views')->nullable()->after('clicks');
        });

        Schema::table('tiktok_catalog_items', function (Blueprint $table) {
            $table->string('creative_id')->nullable()->after('external_id');
            $table->string('ad_id_v2')->nullable()->after('creative_id');
        });

        $connections = DB::table('tiktok_connections')
            ->whereNotNull('advertiser_id')
            ->where('advertiser_id', '!=', '')
            ->get();

        foreach ($connections as $connection) {
            $storeIds = DB::table('store_user')
                ->where('user_id', $connection->user_id)
                ->pluck('store_id')
                ->unique()
                ->values();

            if ($storeIds->count() !== 1) {
                continue;
            }

            $storeId = (int) $storeIds->first();
            $alreadyBound = DB::table('tiktok_store_bindings')->where('store_id', $storeId)->exists();
            if ($alreadyBound) {
                continue;
            }

            DB::table('tiktok_store_bindings')->insert([
                'store_id' => $storeId,
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $connection->advertiser_id,
                'advertiser_name' => $connection->advertiser_name,
                'status' => 'active',
                'binding_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('tiktok_catalog_items', function (Blueprint $table) {
            $table->dropColumn(['creative_id', 'ad_id_v2']);
        });

        Schema::table('tiktok_ad_insights', function (Blueprint $table) {
            $table->dropColumn('landing_page_views');
        });

        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->dropColumn([
                'currency',
                'timezone',
                'last_success_at',
                'sync_status',
                'catalog_sync_status',
                'report_sync_status',
                'sync_error',
                'advertiser_profiles',
            ]);
        });

        Schema::dropIfExists('tiktok_store_bindings');
    }
};
