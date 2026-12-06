<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TrackingSessionSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            app(CompanyContext::class)->set($company->id);

            try {
                $drivers = User::where('company_id', $company->id)
                    ->where('role', 'driver')
                    ->get();

                $vehicles = Vehicle::where('company_id', $company->id)
                    ->get();

                if ($drivers->isEmpty() || $vehicles->isEmpty()) {
                    continue;
                }

                $activeDriver = $drivers->first();
                $activeVehicle = $vehicles->first();

                // جلسة نشطة - التحقق من عدم وجود جلسة نشطة للسائق
                $existingActive = TrackingSession::where('driver_id', $activeDriver->id)
                    ->where('status', 'active')
                    ->first();

                if (!$existingActive) {
                    TrackingSession::create([
                        'company_id' => $company->id,
                        'driver_id' => $activeDriver->id,
                        'vehicle_id' => $activeVehicle->id,
                        'started_at' => now()->subHours(2),
                        'ended_at' => null,
                        'status' => 'active',
                    ]);
                }

                // جلسة مكتملة للسائق الثاني مع المركبة الثانية (إذا وجدت)
                if ($drivers->count() > 1 && $vehicles->count() > 1) {
                    $completedDriver = $drivers->get(1);
                    $completedVehicle = $vehicles->get(1);

                    $existingCompleted = TrackingSession::where('driver_id', $completedDriver->id)
                        ->where('status', 'completed')
                        ->first();

                    if (!$existingCompleted) {
                        TrackingSession::create([
                            'company_id' => $company->id,
                            'driver_id' => $completedDriver->id,
                            'vehicle_id' => $completedVehicle->id,
                            'started_at' => now()->subDay()->subHours(4),
                            'ended_at' => now()->subDay()->subHours(2),
                            'status' => 'completed',
                        ]);
                    }
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
