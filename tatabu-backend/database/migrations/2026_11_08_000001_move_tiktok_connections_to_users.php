<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tiktok_connections', 'store_id')) {
            return;
        }

        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        $connections = DB::table('tiktok_connections')->select('id', 'store_id')->get();
        foreach ($connections as $connection) {
            $userId = DB::table('store_user')
                ->where('store_id', $connection->store_id)
                ->orderBy('user_id')
                ->value('user_id');

            if ($userId) {
                DB::table('tiktok_connections')->where('id', $connection->id)->update(['user_id' => $userId]);
            }
        }

        DB::table('tiktok_connections')->whereNull('user_id')->delete();

        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->dropForeign(['store_id']);
            $table->dropUnique(['store_id']);
            $table->dropColumn('store_id');
            $table->unique('user_id');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE tiktok_connections MODIFY user_id BIGINT UNSIGNED NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->foreignId('store_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE tiktok_connections MODIFY user_id BIGINT UNSIGNED NULL');

        Schema::table('tiktok_connections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
