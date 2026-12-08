<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_views', function (Blueprint $table) {
            if (! Schema::hasColumn('page_views', 'lcp_ms')) {
                $table->unsignedInteger('lcp_ms')->nullable()->after('duration_seconds');
            }
        });
    }

    public function down(): void
    {
        Schema::table('page_views', function (Blueprint $table) {
            if (Schema::hasColumn('page_views', 'lcp_ms')) {
                $table->dropColumn('lcp_ms');
            }
        });
    }
};
