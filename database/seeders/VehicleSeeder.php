<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            app(CompanyContext::class)->set($company->id);

            try {
                $plateNumbers = [
                    $company->slug === 'company-a' ? 'A-001' : 'B-001',
                    $company->slug === 'company-a' ? 'A-002' : 'B-002',
                    $company->slug === 'company-a' ? 'A-003' : 'B-003',
                ];

                foreach ($plateNumbers as $index => $plateNumber) {
                    // تجاوز Global Scope للبحث عن المركبات الموجودة
                    $vehicle = Vehicle::withoutGlobalScopes()->where('plate_number', $plateNumber)->first();
                    if (!$vehicle) {
                        Vehicle::create([
                            'company_id' => $company->id,
                            'user_id' => null,
                            'plate_number' => $plateNumber,
                            'model' => 'Model ' . ($index + 1),
                            'type' => ['truck', 'van', 'car'][$index % 3],
                            'status' => 'idle',
                            'year' => 2023,
                        ]);
                    } else {
                        if (!$vehicle->company_id) {
                            $vehicle->update(['company_id' => $company->id]);
                        }
                    }
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
