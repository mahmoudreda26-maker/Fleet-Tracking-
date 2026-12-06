<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class LocationSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            app(CompanyContext::class)->set($company->id);

            try {
                $sessions = TrackingSession::where('company_id', $company->id)
                    ->get();

                foreach ($sessions as $session) {
                    // التحقق من وجود مواقع لهذه الجلسة مسبقاً
                    $existingCount = Location::where('tracking_session_id', $session->id)
                        ->count();

                    if ($existingCount > 0) {
                        continue;
                    }

                    // إنشاء 5 مواقع لكل جلسة تتبع
                    for ($i = 0; $i < 5; $i++) {
                        Location::create([
                            'company_id' => $company->id,
                            'user_id' => $session->driver_id,
                            'vehicle_id' => $session->vehicle_id,
                            'tracking_session_id' => $session->id,
                            'client_uuid' => Str::uuid(),
                            'latitude' => 30.0444 + (mt_rand(-100, 100) / 10000),
                            'longitude' => 31.2357 + (mt_rand(-100, 100) / 10000),
                            'speed' => mt_rand(0, 120),
                            'accuracy' => mt_rand(1, 10),
                            'heading' => mt_rand(0, 360),
                            'recorded_at' => $session->started_at->addMinutes($i * 10),
                            'received_at' => now(),
                        ]);
                    }
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
