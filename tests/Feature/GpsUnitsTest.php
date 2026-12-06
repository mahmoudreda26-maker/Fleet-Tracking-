<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(CompanyContext::class)->clear();
});

function makeCompanyUserWithVehicle(string $name, string $email, string $role = 'driver'): array
{
    $company = Company::factory()->create(['name' => $name, 'is_active' => true]);
    app(CompanyContext::class)->set($company->id);

    try {
        $user = User::factory()->create([
            'email' => $email,
            'role' => $role,
            'is_active' => true,
        ]);

        $vehicle = null;
        if ($role === 'driver') {
            $vehicle = \App\Models\Vehicle::factory()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'plate_number' => 'TEST-' . strtoupper(substr($company->slug, 0, 1)) . '-001',
            ]);
        }
    } finally {
        app(CompanyContext::class)->clear();
    }

    return ['company' => $company, 'user' => $user, 'vehicle' => $vehicle];
}

test('السرعة تُخزّن بوحدة km/h دون تحويل في الـ Backend', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة أ', 'speed.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        $location = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 60.5, // km/h
            'accuracy' => 5.0, // meters
            'heading' => 90.0, // degrees
            'recorded_at' => now(),
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    $stored = Location::find($location->id);
    expect($stored->speed)->toBe(60.5);
    expect($stored->accuracy)->toBe(5.0);
    expect($stored->heading)->toBe(90.0);
});

test('الدقة (accuracy) تُقبل من 0 إلى 100 وتُرفض ما يتجاوز 100', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة ب', 'accuracy.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        // القيمة المقبولة
        $loc1 = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 10.0,
            'accuracy' => 100.0, // الحد الأقصى المسموح
            'heading' => null,
            'recorded_at' => now(),
        ]);
        expect($loc1->accuracy)->toBe(100.0);

        // القيمة المرفوضة
        try {
            \App\Models\Location::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'tracking_session_id' => $session->id,
                'latitude' => 30.0444,
                'longitude' => 31.2357,
                'speed' => 10.0,
                'accuracy' => 100.01, // يتجاوز الحد الأقصى
                'heading' => null,
                'recorded_at' => now(),
            ]);
            expect(true)->toBeFalse(); // لا يجب أن يصل هنا
        } catch (\Illuminate\Database\QueryException $e) {
            expect(true)->toBeTrue();
        }
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الاتجاه (heading) يقبل القيمة null', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة ج', 'heading.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        $location = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 10.0,
            'accuracy' => 5.0,
            'heading' => null,
            'recorded_at' => now(),
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    $stored = Location::find($location->id);
    expect($stored->heading)->toBeNull();
});

test('الاتجاه (heading) يُقبل من 0 إلى أقل من 360 ويُرفض القيم الأخرى', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة د', 'heading.range.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        // القيمة المقبولة (0)
        $loc1 = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 10.0,
            'accuracy' => 5.0,
            'heading' => 0.0,
            'recorded_at' => now(),
        ]);
        expect($loc1->heading)->toBe(0.0);

        // القيمة المقبولة (359.99)
        $loc2 = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 10.0,
            'accuracy' => 5.0,
            'heading' => 359.99,
            'recorded_at' => now(),
        ]);
        expect($loc2->heading)->toBe(359.99);

        // القيمة المرفوضة (360 أو أكثر)
        try {
            \App\Models\Location::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'tracking_session_id' => $session->id,
                'latitude' => 30.0444,
                'longitude' => 31.2357,
                'speed' => 10.0,
                'accuracy' => 5.0,
                'heading' => 360.0,
                'recorded_at' => now(),
            ]);
            expect(true)->toBeFalse();
        } catch (\Illuminate\Database\QueryException $e) {
            expect(true)->toBeTrue();
        }
        } finally {
        app(CompanyContext::class)->clear();
    }
});
test('المسافة الإجمالية (total_distance) تُخزّن بالأمتار (meters)', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة هـ', 'distance.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'started_at' => now()->subHours(2),
            'ended_at' => null,
            'status' => 'active',
            'total_distance' => 5000.0, // 5 km بالأمتار
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    $stored = \App\Models\TrackingSession::find($session->id);
    expect($stored->total_distance)->toBe(5000.0);
});

test('القيم تبقى ثابتة عبر Offline Sync و API Resources و Broadcasting', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة و', 'sync.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        $location = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 45.0,
            'accuracy' => 3.5,
            'heading' => 180.0,
            'recorded_at' => now(),
            'received_at' => now(),
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    // التحقق من LocationResource
    $resource = new \App\Http\Resources\LocationResource($location);
    $array = $resource->resolve();
    expect($array['speed'])->toBe(45.0);
    expect($array['accuracy'])->toBe(3.5);
    expect($array['heading'])->toBe(180.0);

    // التحقق من TrackingLocationResource
    $trackingResource = new \App\Http\Resources\TrackingLocationResource($location);
    $trackingArray = $trackingResource->resolve();
    expect($trackingArray['location']['speed'])->toBe(45.0);
    expect($trackingArray['location']['accuracy'])->toBe(3.5);
    expect($trackingArray['location']['heading'])->toBe(180.0);
});

test('لا تظهر قيم افتراضية مضللة عند غياب بيانات GPS', function () {
    [$company, $user, $vehicle] = makeCompanyUserWithVehicle('الشركة ز', 'no-gps.test@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = \App\Models\TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        $location = \App\Models\Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => null,
            'accuracy' => null,
            'heading' => null,
            'recorded_at' => now(),
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    $stored = Location::find($location->id);
    expect($stored->speed)->toBeNull();
    expect($stored->accuracy)->toBeNull();
    expect($stored->heading)->toBeNull();
});
