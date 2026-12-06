<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ActivityLogSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            app(CompanyContext::class)->set($company->id);

            try {
                $users = User::where('company_id', $company->id)
                    ->get();

                $vehicles = Vehicle::where('company_id', $company->id)
                    ->get();

                if ($users->isEmpty() || $vehicles->isEmpty()) {
                    continue;
                }

                $manager = $users->where('role', 'manager')->first();
                $driver = $users->where('role', 'driver')->first();

                // التحقق من وجود سجلات نشاط مسبقاً
                $existingCount = ActivityLog::where('company_id', $company->id)
                    ->count();

                if ($existingCount > 0) {
                    continue;
                }

                // سجل إنشاء مركبة
                ActivityLog::create([
                    'company_id' => $company->id,
                    'user_id' => $manager->id,
                    'subject_type' => Vehicle::class,
                    'subject_id' => $vehicles->first()->id,
                    'event' => 'vehicle_created',
                    'description' => 'تم إضافة مركبة جديدة إلى الأسطول.',
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'Seeder/1.0',
                ]);

                // سجل إنشاء جلسة تتبع
                ActivityLog::create([
                    'company_id' => $company->id,
                    'user_id' => $driver->id,
                    'subject_type' => Vehicle::class,
                    'subject_id' => $vehicles->first()->id,
                    'event' => 'tracking_session_started',
                    'description' => 'بدأت جلسة تتبع لمركبة.',
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'Seeder/1.0',
                ]);
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
