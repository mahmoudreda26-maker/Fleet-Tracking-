<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('processing_token', 64)->nullable()->after('processing_status');
            $table->timestamp('processing_started_at')->nullable()->after('processing_token');
            $table->index('processing_token', 'locations_processing_token_idx');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('locations_processing_token_idx');
            $table->dropColumn(['processing_token', 'processing_started_at']);
        });
    }
};
