<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->string('original_source_method', 16)->nullable()->after('source_name');
            $table->string('original_source_name')->nullable()->after('original_source_method');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropColumn(['original_source_method', 'original_source_name']);
        });
    }
};
