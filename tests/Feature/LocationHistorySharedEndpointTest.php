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

function makeCompanyWithManagerAndDriver(string $name): array
{
    $company = Company::factory()->create(['name' => $name, 'is_active' => true]);
    app(CompanyContext::class)->set($company->id);

    try {
        $manager = User::factory()->create(['role' => 'manager', 'company_id' => $company->id, 'is_active' => true]);
        $driver = User::factory()->create(['role' => 'driver', 'company_id' => $company->id, 'is_active' => true]);
        $vehicle = Vehicle::factory()->create(['company_id' => $company->id, 'user_id' => $driver->id]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    return compact('company', 'manager', 'driver', 'vehicle');
}

test('manager without assigned vehicle can view company locations', function () {
    $d = makeCompanyWithManagerAndDriver('Co A');
    app(CompanyContext::class)->set($d['company']->id);
    try {
        $session = TrackingSession::factory()->create([
            'company_id' => $d['company']->id,
            'driver_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);
        Location::factory()->create([
            'company_id' => $d['company']->id,
            'user_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'tracking_session_id' => $session->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($d['manager']);
    $response = $this->getJson('/api/locations/history');
    $response->assertStatus(200);
    expect(count($response->json('data')))->toBeGreaterThan(0);
});

test('manager can filter by driver in same company', function () {
    $d = makeCompanyWithManagerAndDriver('Co B');
    app(CompanyContext::class)->set($d['company']->id);
    try {
        $session = TrackingSession::factory()->create([
            'company_id' => $d['company']->id,
            'driver_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);
        Location::factory()->create([
            'company_id' => $d['company']->id,
            'user_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'tracking_session_id' => $session->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($d['manager']);
    $response = $this->getJson('/api/locations/history?driver_id=' . $d['driver']->id);
    $response->assertStatus(200);
    expect(count($response->json('data')))->toBeGreaterThan(0);
});

test('manager cannot filter by driver from another company', function () {
    $d1 = makeCompanyWithManagerAndDriver('Co C');
    $d2 = makeCompanyWithManagerAndDriver('Co D');

    Sanctum::actingAs($d1['manager']);
    $response = $this->getJson('/api/locations/history?driver_id=' . $d2['driver']->id);
    $response->assertStatus(404);
});

test('manager can filter by vehicle in same company', function () {
    $d = makeCompanyWithManagerAndDriver('Co E');
    app(CompanyContext::class)->set($d['company']->id);
    try {
        $session = TrackingSession::factory()->create([
            'company_id' => $d['company']->id,
            'driver_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);
        Location::factory()->create([
            'company_id' => $d['company']->id,
            'user_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'tracking_session_id' => $session->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($d['manager']);
    $response = $this->getJson('/api/locations/history?vehicle_id=' . $d['vehicle']->id);
    $response->assertStatus(200);
});

test('driver only sees own locations', function () {
    $d = makeCompanyWithManagerAndDriver('Co F');
    app(CompanyContext::class)->set($d['company']->id);
    try {
        $session = TrackingSession::factory()->create([
            'company_id' => $d['company']->id,
            'driver_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);
        Location::factory()->create([
            'company_id' => $d['company']->id,
            'user_id' => $d['driver']->id,
            'vehicle_id' => $d['vehicle']->id,
            'tracking_session_id' => $session->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($d['driver']);
    $response = $this->getJson('/api/locations/history');
    $response->assertStatus(200);
    expect(count($response->json('data')))->toBeGreaterThan(0);
});

test('driver cannot use driver_id to access another driver', function () {
    $d = makeCompanyWithManagerAndDriver('Co G');
    $other = User::factory()->create(['role' => 'driver', 'company_id' => $d['company']->id]);
    app(CompanyContext::class)->set($d['company']->id);
    // add location for other driver
    $v2 = Vehicle::factory()->create(['company_id' => $d['company']->id, 'user_id' => $other->id]);
    $s2 = TrackingSession::factory()->create([
        'company_id' => $d['company']->id,
        'driver_id' => $other->id,
        'vehicle_id' => $v2->id,
        'status' => 'completed',
        'started_at' => now()->subHour(),
        'ended_at' => now(),
    ]);
    Location::factory()->create([
        'company_id' => $d['company']->id,
        'user_id' => $other->id,
        'vehicle_id' => $v2->id,
        'tracking_session_id' => $s2->id,
    ]);
    app(CompanyContext::class)->clear();

    Sanctum::actingAs($d['driver']);
    $response = $this->getJson('/api/locations/history?driver_id=' . $other->id);
    $response->assertStatus(200);
    // Should not include other driver's location
    foreach ($response->json('data') as $loc) {
        expect($loc['user_id'] ?? null)->not->toBe($other->id);
    }
});

test('driver cannot use vehicle_id to expand access', function () {
    $d = makeCompanyWithManagerAndDriver('Co H');
    Sanctum::actingAs($d['driver']);
    $response = $this->getJson('/api/locations/history?vehicle_id=' . $d['vehicle']->id);
    $response->assertStatus(200);
});

test('driver can access historical locations after vehicle reassignment', function () {
    $d = makeCompanyWithManagerAndDriver('Co I');
    // reassign vehicle to another driver
    app(CompanyContext::class)->set($d['company']->id);
    $other = User::factory()->create(['role' => 'driver', 'company_id' => $d['company']->id]);
    $d['vehicle']->update(['user_id' => $other->id]);
    $session = TrackingSession::factory()->create([
        'company_id' => $d['company']->id,
        'driver_id' => $d['driver']->id,
        'vehicle_id' => $d['vehicle']->id,
        'status' => 'completed',
        'started_at' => now()->subHour(),
        'ended_at' => now(),
    ]);
    Location::factory()->create([
        'company_id' => $d['company']->id,
        'user_id' => $d['driver']->id,
        'vehicle_id' => $d['vehicle']->id,
        'tracking_session_id' => $session->id,
    ]);
    app(CompanyContext::class)->clear();

    Sanctum::actingAs($d['driver']);
    $response = $this->getJson('/api/locations/history');
    $response->assertStatus(200);
    expect(count($response->json('data')))->toBeGreaterThan(0);
});

test('driver cannot access another drivers session_id', function () {
    $d = makeCompanyWithManagerAndDriver('Co J');
    $other = User::factory()->create(['role' => 'driver', 'company_id' => $d['company']->id]);
    app(CompanyContext::class)->set($d['company']->id);
    $v2 = Vehicle::factory()->create(['company_id' => $d['company']->id, 'user_id' => $other->id]);
    $s2 = TrackingSession::factory()->create([
        'company_id' => $d['company']->id,
        'driver_id' => $other->id,
        'vehicle_id' => $v2->id,
        'status' => 'completed',
        'started_at' => now()->subHour(),
        'ended_at' => now(),
    ]);
    app(CompanyContext::class)->clear();

    Sanctum::actingAs($d['driver']);
    $response = $this->getJson('/api/locations/history?session_id=' . $s2->id);
    $response->assertStatus(404);
});
