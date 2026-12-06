<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->string('tracking_instance_id')->nullable()->after('id');
            $table->string('instance_secret')->nullable()->after('tracking_instance_id');
            $table->index(['driver_id', 'tracking_instance_id']);
            $table->index('tracking_instance_id');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropIndex(['driver_id', 'tracking_instance_id']);
            $table->dropIndex('tracking_instance_id');
            $table->dropColumn(['tracking_instance_id', 'instance_secret']);
        });
    }
};
