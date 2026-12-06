<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->boolean('is_offline')->default(false)->after('status');
            $table->timestamp('offline_notified_at')->nullable()->after('is_offline');
            $table->index('is_offline');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropIndex('vehicles_is_offline_index');
            $table->dropColumn(['is_offline', 'offline_notified_at']);
        });
    }
};
