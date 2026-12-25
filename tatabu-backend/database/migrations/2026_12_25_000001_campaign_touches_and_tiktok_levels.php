<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_touches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('identity_id')->nullable()->index();
            $table->foreignId('tracking_session_id')->constrained('tracking_sessions')->cascadeOnDelete();
            $table->dateTime('occurred_at');
            $table->text('original_entry_url');
            $table->foreignId('tracking_link_id')->nullable()->constrained('tracking_links')->nullOnDelete();
            $table->string('source_name')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->string('advertiser_id')->nullable();
            $table->string('campaign_id')->nullable();
            $table->string('adgroup_id')->nullable();
            $table->string('ad_id')->nullable();
            $table->string('mapping_status', 20);
            $table->string('mapping_evidence')->nullable();
            $table->string('source_event_id', 64);
            $table->timestamps();

            $table->unique(['store_id', 'source_event_id']);
            $table->index(['store_id', 'campaign_id']);
            $table->index(['tracking_session_id', 'occurred_at']);
        });

        Schema::create('tiktok_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiktok_connection_id')->constrained('tiktok_connections')->cascadeOnDelete();
            $table->string('advertiser_id');
            $table->string('level', 20);
            $table->string('external_id');
            $table->string('parent_id')->nullable();
            $table->string('campaign_id')->nullable();
            $table->string('name')->nullable();
            $table->string('operation_status')->nullable();
            $table->timestamps();

            $table->unique(
                ['tiktok_connection_id', 'advertiser_id', 'level', 'external_id'],
                'tiktok_catalog_unique'
            );
        });

        Schema::table('tiktok_ad_insights', function (Blueprint $table) {
            $table->string('ad_name')->nullable()->after('ad_id');
            $table->string('adgroup_id')->nullable()->after('campaign_name');
            $table->string('adgroup_name')->nullable()->after('adgroup_id');
            $table->string('campaign_status')->nullable()->after('objective_type');
            $table->string('adgroup_status')->nullable()->after('campaign_status');
            $table->string('ad_status')->nullable()->after('adgroup_status');
            $table->decimal('purchase_value', 14, 4)->nullable()->after('complete_payment');
        });

        Schema::table('tiktok_ad_insights', function (Blueprint $table) {
            $table->decimal('spend', 14, 4)->nullable()->default(null)->change();
            $table->decimal('cpm', 14, 4)->nullable()->default(null)->change();
            $table->unsignedBigInteger('impressions')->nullable()->default(null)->change();
            $table->unsignedBigInteger('clicks')->nullable()->default(null)->change();
            $table->decimal('cpc', 14, 4)->nullable()->default(null)->change();
            $table->decimal('ctr', 10, 4)->nullable()->default(null)->change();
            $table->unsignedInteger('add_to_cart')->nullable()->default(null)->change();
            $table->unsignedInteger('initiate_checkout')->nullable()->default(null)->change();
            $table->unsignedInteger('complete_payment')->nullable()->default(null)->change();
            $table->decimal('complete_payment_roas', 14, 4)->nullable()->default(null)->change();
            $table->decimal('cost_per_complete_payment', 14, 4)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tiktok_ad_insights', function (Blueprint $table) {
            $table->dropColumn([
                'ad_name',
                'adgroup_id',
                'adgroup_name',
                'campaign_status',
                'adgroup_status',
                'ad_status',
                'purchase_value',
            ]);
        });

        Schema::dropIfExists('tiktok_catalog_items');
        Schema::dropIfExists('external_touches');
    }
};
