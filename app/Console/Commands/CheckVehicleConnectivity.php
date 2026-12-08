<?php

namespace App\Console\Commands;

use App\Company\CompanyContext;
use App\Models\Company;
use App\Models\Vehicle;
use App\Services\VehicleConnectivityService;
use Illuminate\Console\Command;

class CheckVehicleConnectivity extends Command
{
    protected $signature = 'vehicles:check-connectivity';

    protected $description = 'Detect offline/back-online vehicles and notify managers';

    public function handle(VehicleConnectivityService $service): int
    {
        $companies = Company::where('is_active', true)->get(['id']);

        foreach ($companies as $company) {
            $context = app(CompanyContext::class);
            $context->set($company->id);

            try {
                Vehicle::where('company_id', $company->id)->chunkById(100, function ($vehicles) use ($service) {
                    foreach ($vehicles as $vehicle) {
                        $service->checkVehicle($vehicle);
                    }
                });
            } finally {
                $context->clear();
            }
        }

        return 0;
    }
}
