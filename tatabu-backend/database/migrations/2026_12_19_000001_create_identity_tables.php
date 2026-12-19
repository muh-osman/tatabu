<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index('store_id');
        });

        Schema::create('identity_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('identity_id')->constrained('identities')->cascadeOnDelete();
            $table->string('identifier_type', 32);
            $table->string('identifier_value', 80);
            $table->dateTime('linked_at');
            $table->dateTime('unlinked_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'identifier_type', 'identifier_value']);
            $table->index(['identity_id', 'identifier_type']);
        });

        Schema::table('visitors', function (Blueprint $table) {
            $table->foreignId('identity_id')->nullable()->after('store_id')->constrained('identities')->nullOnDelete();
            $table->string('last_customer_id', 80)->nullable()->after('identity_id');
        });

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->foreignId('identity_id')->nullable()->after('visitor_id')->constrained('identities')->nullOnDelete();
            $table->string('customer_id', 80)->nullable()->after('identity_id');
            $table->index(['store_id', 'identity_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('identity_id')->nullable()->after('visitor_id')->constrained('identities')->nullOnDelete();
            $table->string('platform_customer_id', 80)->nullable()->after('identity_id');
            $table->index(['store_id', 'identity_id']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('identity_id');
            $table->dropColumn('platform_customer_id');
        });

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('identity_id');
            $table->dropColumn('customer_id');
        });

        Schema::table('visitors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('identity_id');
            $table->dropColumn('last_customer_id');
        });

        Schema::dropIfExists('identity_links');
        Schema::dropIfExists('identities');
    }

    protected function backfill(): void
    {
        $now = now();

        DB::table('visitors')->orderBy('id')->chunkById(200, function ($visitors) use ($now) {
            foreach ($visitors as $visitor) {
                $identityId = DB::table('identities')->insertGetId([
                    'store_id' => $visitor->store_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('visitors')->where('id', $visitor->id)->update([
                    'identity_id' => $identityId,
                ]);

                DB::table('identity_links')->insert([
                    'store_id' => $visitor->store_id,
                    'identity_id' => $identityId,
                    'identifier_type' => 'visitor',
                    'identifier_value' => (string) $visitor->visitor_id,
                    'linked_at' => $visitor->first_seen_at ?? $now,
                    'unlinked_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('tracking_sessions')
                    ->where('visitor_id', $visitor->id)
                    ->update(['identity_id' => $identityId]);

                DB::table('orders')
                    ->where('visitor_id', $visitor->id)
                    ->update(['identity_id' => $identityId]);
            }
        });
    }
};
