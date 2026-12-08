<?php

use App\Services\Tracking\TrafficCatalog;
use App\Services\Tracking\TrafficClassifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->longText('logo')->nullable();
            $table->timestamps();
        });

        Schema::create('traffic_rules', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('method', 16);
            $table->string('match_value', 190);
            $table->string('result', 190);
            $table->unsignedTinyInteger('priority');
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['kind', 'method', 'match_value']);
            $table->index(['kind', 'method', 'enabled']);
        });

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->json('click_ids')->nullable()->after('entry_url');
            $table->string('utm_source')->nullable()->after('click_ids');
            $table->string('utm_medium')->nullable()->after('utm_source');
            $table->string('referrer_host')->nullable()->after('utm_medium');
            $table->string('source_method', 16)->nullable()->after('referrer_host');
            $table->string('source_name')->nullable()->after('source_method');
            $table->string('visit_type_method', 16)->nullable()->after('source_name');
            $table->string('visit_type', 16)->nullable()->after('visit_type_method');
            $table->dateTime('traffic_classified_at')->nullable()->after('visit_type');
            $table->index('traffic_classified_at');
        });

        TrafficCatalog::seed();
        app(TrafficClassifier::class)->classifyUnclassified();
    }

    public function down(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropIndex(['traffic_classified_at']);
            $table->dropColumn([
                'click_ids',
                'utm_source',
                'utm_medium',
                'referrer_host',
                'source_method',
                'source_name',
                'visit_type_method',
                'visit_type',
                'traffic_classified_at',
            ]);
        });

        Schema::dropIfExists('traffic_rules');
        Schema::dropIfExists('traffic_sources');
    }
};
