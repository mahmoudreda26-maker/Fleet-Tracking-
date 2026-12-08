<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable()->after('received_at');
            $table->string('processing_status', 20)->default('pending')->after('processed_at');
            $table->unsignedInteger('processing_attempts')->default(0)->after('processing_status');
            $table->text('last_processing_error')->nullable()->after('processing_attempts');
            $table->string('processing_skip_reason', 255)->nullable()->after('last_processing_error');

            $table->index(['processing_status', 'processed_at'], 'locations_processing_status_idx');
            $table->index(['company_id', 'processing_status', 'processed_at'], 'locations_company_processing_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('locations_processing_status_idx');
            $table->dropIndex('locations_company_processing_idx');
            $table->dropColumn([
                'processed_at',
                'processing_status',
                'processing_attempts',
                'last_processing_error',
                'processing_skip_reason',
            ]);
        });
    }
};