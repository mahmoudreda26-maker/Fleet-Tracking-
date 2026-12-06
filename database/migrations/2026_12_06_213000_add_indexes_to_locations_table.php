<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->index(['tracking_session_id', 'recorded_at'], 'locations_session_recorded_idx');
            $table->index(['company_id', 'recorded_at'], 'locations_company_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('locations_session_recorded_idx');
            $table->dropIndex('locations_company_recorded_idx');
        });
    }
};
