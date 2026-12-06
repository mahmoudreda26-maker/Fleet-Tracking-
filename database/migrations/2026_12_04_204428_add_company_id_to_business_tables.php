<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Users
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();
        });

        // Vehicles
        Schema::table('vehicles', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();

            // Plate number becomes unique per company
            $table->dropUnique('vehicles_plate_number_unique');

            $table->unique(
                ['company_id', 'plate_number'],
                'vehicles_company_id_plate_number_unique'
            );
        });

        // Tracking Sessions
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();
        });

        // Locations
        Schema::table('locations', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();
        });

        // Notifications
        Schema::table('notifications', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();
        });

        // Activity Logs
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->uuid('company_id')
                ->after('id')
                ->nullable()
                ->constrained('companies')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Activity Logs
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        // Notifications
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        // Locations
        Schema::table('locations', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        // Tracking Sessions
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        // Vehicles
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropUnique('vehicles_company_id_plate_number_unique');

            $table->unique('plate_number');

            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        // Users
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
