<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tiktok_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('advertiser_id')->nullable();
            $table->string('advertiser_name')->nullable();
            $table->json('advertisers')->nullable();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->json('scopes')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique('user_id');
        });

        Schema::create('tiktok_ad_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiktok_connection_id')->constrained('tiktok_connections')->cascadeOnDelete();
            $table->string('advertiser_id');
            $table->date('report_from');
            $table->date('report_to');
            $table->string('ad_id');
            $table->string('campaign_id')->nullable();
            $table->string('campaign_name')->nullable();
            $table->string('objective_type')->nullable();
            $table->text('landing_page_url')->nullable();
            $table->decimal('spend', 14, 4)->default(0);
            $table->decimal('cpm', 14, 4)->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->decimal('cpc', 14, 4)->default(0);
            $table->decimal('ctr', 10, 4)->default(0);
            $table->unsignedInteger('add_to_cart')->default(0);
            $table->unsignedInteger('initiate_checkout')->default(0);
            $table->unsignedInteger('complete_payment')->default(0);
            $table->decimal('complete_payment_roas', 14, 4)->default(0);
            $table->decimal('cost_per_complete_payment', 14, 4)->default(0);
            $table->dateTime('fetched_at');
            $table->timestamps();

            $table->unique(
                ['tiktok_connection_id', 'advertiser_id', 'report_from', 'report_to', 'ad_id'],
                'tiktok_insights_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiktok_ad_insights');
        Schema::dropIfExists('tiktok_connections');
    }
};
