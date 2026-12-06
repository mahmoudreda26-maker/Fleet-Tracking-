<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ملاحظة: MariaDB 10.4 لا يدعم Functional Indexes (expression indexes).
        // دعمها بدأ من MariaDB 10.8+. لا يمكن إنشاء فهرس فريد على تعبير CASE في هذا الإصدار.
        // قاعدة isolation "جلسة نشطة واحدة لكل سائق/مركبة" تُطبّق على مستوى التطبيق في
        // TrackingSessionService::start() باستخدام قفل lockForUpdate() وفحص الجلسات النشطة.
        // لا حاجة لإنشاء فهرس هنا لأن التطبيق يضمن هذه القاعدة برمجياً.
    }

    public function down(): void
    {
        // لا شيء لحذفه — الميجريشن لا ينشئ أي فهرس على MariaDB 10.4.
    }
};
