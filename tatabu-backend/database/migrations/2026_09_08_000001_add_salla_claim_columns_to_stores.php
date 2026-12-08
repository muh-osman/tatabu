<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('merchant_email')->nullable()->after('domain');
            $table->string('claim_code_hash')->nullable()->after('merchant_email');
            $table->timestamp('claim_code_expires_at')->nullable()->after('claim_code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['merchant_email', 'claim_code_hash', 'claim_code_expires_at']);
        });
    }
};
