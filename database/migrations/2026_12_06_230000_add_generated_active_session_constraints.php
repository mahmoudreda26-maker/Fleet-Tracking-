<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MariaDB 10.4 لا يدعم Functional Indexes على التعبيرات مباشرة.
        // الحل البديل: استخدام Generated Columns (Virtual) تُقيّم الشرط status = 'active'
        // وتُعيد driver_id / vehicle_id فقط للجلسات النشطة، و NULL لغيرها.
        // في MariaDB، القيم NULL مكررة مسموحة في Unique Index، quindi
        // الجلسات غير النشطة لا تتعارض مع بعضها، ولكن جلسة نشطة واحدة فقط لكل سائق/مركبة.

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->char('active_driver_id', 36)
                ->virtualAs("CASE WHEN status = 'active' THEN driver_id END")
                ->after('driver_id');

            $table->char('active_vehicle_id', 36)
                ->virtualAs("CASE WHEN status = 'active' THEN vehicle_id END")
                ->after('vehicle_id');
        });

        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->unique('active_driver_id', 'tracking_sessions_driver_active_unique');
            $table->unique('active_vehicle_id', 'tracking_sessions_vehicle_active_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_sessions', function (Blueprint $table) {
            $table->dropUnique('tracking_sessions_driver_active_unique');
            $table->dropUnique('tracking_sessions_vehicle_active_unique');
            $table->dropColumn('active_driver_id');
            $table->dropColumn('active_vehicle_id');
        });
    }
};
