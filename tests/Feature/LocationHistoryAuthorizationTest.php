<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(CompanyContext::class)->clear();
});

test('driver cannot access another drivers locations via driver_id', function () {
    $company = Company::factory()->create(['is_active' => true]);
    app(CompanyContext::class)->set($company->id);

    $driver1 = User::factory()->create(['role' => 'driver', 'company_id' => $company->id]);
    $driver2 = User::factory()->create(['role' => 'driver', 'company_id' => $company->id]);

    $vehicle = Vehicle::factory()->create(['company_id' => $company->id, 'user_id' => $driver1->id]);

    $session = TrackingSession::factory()->create([
        'company_id' => $company->id,
        'driver_id' => $driver2->id,
        'vehicle_id' => $vehicle->id,
        'status' => 'completed',
        'started_at' => now()->subHour(),
        'ended_at' => now(),
    ]);

    Location::factory()->create([
        'company_id' => $company->id,
        'user_id' => $driver2->id,
        'vehicle_id' => $vehicle->id,
        'tracking_session_id' => $session->id,
    ]);

    app(CompanyContext::class)->clear();

    Sanctum::actingAs($driver1);

    $response = $this->getJson('/api/locations/history?driver_id=' . $driver2->id);

    $response->assertStatus(200);
    expect($response->json('data'))->toBeEmpty();
});
