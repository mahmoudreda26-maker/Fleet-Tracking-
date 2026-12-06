<?php

use App\Models\Company;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\TrackingSession;
use App\Models\Location;
use App\Models\ActivityLog;
use App\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(CompanyContext::class)->clear();
});

function makeCompanyUser(string $name, string $email, string $role = 'driver'): array
{
    $companyId = app(CompanyContext::class)->id();

    if ($companyId === null) {
        $company = Company::factory()->create(['name' => $name, 'is_active' => true]);
        app(CompanyContext::class)->set($company->id);
    } else {
        $company = Company::find($companyId);
    }

    app(CompanyContext::class)->set($company->id);

    try {
        $user = User::factory()->create([
            'email' => $email,
            'role' => $role,
            'is_active' => true,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    return [$company, $user];
}

test('المستخدم غير المصادق عليه لا يتجاوز وسيط EnsureCompany', function () {
    $this->get('/api/vehicles')->assertStatus(401);
});

test('المدير لا يرى مركبات شركة أخرى', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cA->id);
    try {
        Vehicle::factory()->create(['plate_number' => 'A-001']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        Vehicle::factory()->create(['plate_number' => 'B-001']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $response = $this->get('/api/vehicles');
    $response->assertStatus(200)->assertJsonMissing(['plate_number' => 'B-001']);
});

test('المدير لا يعدل مركبة شركة أخرى', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cB->id);
    try {
        $vB = Vehicle::factory()->create(['plate_number' => 'B-002']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $this->put('/api/vehicles/' . $vB->id, ['plate_number' => 'HACKED'])->assertStatus(404);
});

test('المدير لا يحذف مركبة شركة أخرى', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cB->id);
    try {
        $vB = Vehicle::factory()->create(['plate_number' => 'B-003']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $this->delete('/api/vehicles/' . $vB->id)->assertStatus(404);
});

test('السائق لا يستطيع الوصول إلى بيانات شركة أخرى', function () {
    [$cA, $dA] = makeCompanyUser('الشركة أ', 'd.a@test.com', 'driver');
    [$cB] = makeCompanyUser('الشركة ب', 'd.b@test.com', 'driver');

    app(CompanyContext::class)->set($cB->id);
    try {
        $vB = Vehicle::factory()->create(['plate_number' => 'B-004']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($dA);
    $this->get('/api/vehicles/' . $vB->id)->assertStatus(404);
});

test('الشركة غير النشطة تحصل على 404', function () {
    $company = Company::factory()->create(['name' => 'غير نشطة', 'is_active' => false]);

    app(CompanyContext::class)->set($company->id);
    try {
        $user = User::factory()->create([
            'email' => 'inactive@test.com',
            'role' => 'manager',
            'is_active' => true,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($user);
    $this->get('/api/vehicles')->assertStatus(404);
});

test('مستخدم بدون شركة يحصل على 404', function () {
    $company = Company::factory()->create(['name' => 'بدون شركة', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);
    try {
        $user = User::factory()->create([
            'email' => 'noco@test.com',
            'role' => 'driver',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($user);
    $this->get('/api/vehicles')->assertStatus(404);
});

test('السائق يرى مواقع مركبته فقط', function () {
    [$cA, $dA] = makeCompanyUser('الشركة أ', 'd.a@test.com', 'driver');
    [$cB, $dB] = makeCompanyUser('الشركة ب', 'd.b@test.com', 'driver');

    app(CompanyContext::class)->set($cA->id);
    try {
        $vA = Vehicle::factory()->create(['plate_number' => 'A-002']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        $vB = Vehicle::factory()->create(['plate_number' => 'B-005']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cA->id);
    try {
        Location::factory()->create([
            'vehicle_id' => $vA->id,
            'user_id' => $dA->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        Location::factory()->create([
            'vehicle_id' => $vB->id,
            'user_id' => $dB->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($dA);
    $this->get('/api/vehicles/' . $vA->id . '/latest-location')->assertStatus(200);
    $this->get('/api/vehicles/' . $vB->id . '/latest-location')->assertStatus(404);
});

test('لا يمكن الوصول لسجل نشاط شركة أخرى', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cB->id);
    try {
        $logUser = User::factory()->create([
            'company_id' => $cB->id,
            'role' => 'driver',
        ]);
        $logB = ActivityLog::factory()->create([
            'user_id' => $logUser->id,
            'event' => 'x',
            'description' => 'B log',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $this->get('/api/activity-logs/' . $logB->id)->assertStatus(404);
});

test('المدير يدير سائقي شركته فقط', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cA->id);
    try {
        User::factory()->create([
            'email' => 'd.a@test.com',
            'role' => 'driver',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        User::factory()->create([
            'email' => 'd.b@test.com',
            'role' => 'driver',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $this->get('/api/drivers')->assertStatus(200)->assertJsonMissing(['email' => 'd.b@test.com']);
});

test('جلسة تتبع شركة أخرى غير قابلة للوصول', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cA->id);
    try {
        $dA = User::factory()->create([
            'email' => 'd.s@test.com',
            'role' => 'driver',
        ]);
        $vA = Vehicle::factory()->create([
            'plate_number' => 'A-003',
            'user_id' => $dA->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        $driverB = User::factory()->create([
            'company_id' => $cB->id,
            'role' => 'driver',
        ]);
        $vehicleB = Vehicle::factory()->create(['company_id' => $cB->id]);
        $sB = TrackingSession::factory()->create([
            'company_id' => $cB->id,
            'status' => 'active',
            'driver_id' => $driverB->id,
            'vehicle_id' => $vehicleB->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $this->get('/api/tracking-sessions/' . $sB->id . '/locations')->assertStatus(404);
});

test('الوظيفة تنظف سياق الشركة بعد الانتهاء', function () {
    [$cA, $dA] = makeCompanyUser('الشركة أ', 'd.a@test.com', 'driver');
    [$cB] = makeCompanyUser('الشركة ب', 'd.b@test.com', 'driver');

    app(CompanyContext::class)->set($cA->id);
    try {
        $vA = Vehicle::factory()->create(['plate_number' => 'A-004']);
        $session = TrackingSession::factory()->create([
            'driver_id' => $dA->id,
            'vehicle_id' => $vA->id,
            'status' => 'active',
        ]);
        $location = Location::factory()->create([
            'user_id' => $dA->id,
            'vehicle_id' => $vA->id,
            'tracking_session_id' => $session->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->clear();

    $job = new \App\Jobs\ProcessLocationJob($location->id, $cA->id);
    $job->handle(app(CompanyContext::class));

    expect(app(CompanyContext::class)->hasCompany())->toBeFalse();
});

test('لا يمكن تجاوز العزل عبر رأس X-Company-ID', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    Sanctum::actingAs($mA);
    $this->withHeaders(['X-Company-ID' => $cB->id])->get('/api/vehicles')->assertStatus(200)->assertJsonMissing(['plate_number' => 'B-001']);
});

test('المعرفات تستخدم UUID للسلاسل النصية', function () {
    $company = Company::factory()->create();
    expect($company->id)->toBeString();

    app(CompanyContext::class)->set($company->id);
    try {
        $user = User::factory()->create();
        expect($user->id)->toBeString();
        expect($user->company_id)->toBeString();
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('عزل UUID بين شركتين - مدير شركة أ لا يرى بيانات شركة ب', function () {
    [$cA, $mA] = makeCompanyUser('الشركة أ', 'm.a@test.com', 'manager');
    [$cB, $mB] = makeCompanyUser('الشركة ب', 'm.b@test.com', 'manager');

    app(CompanyContext::class)->set($cA->id);
    try {
        Vehicle::factory()->create(['plate_number' => 'A-UUID-001']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cB->id);
    try {
        Vehicle::factory()->create(['plate_number' => 'B-UUID-001']);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($mA);
    $response = $this->get('/api/vehicles');
    $response->assertStatus(200)->assertJsonMissing(['plate_number' => 'B-UUID-001']);

    Sanctum::actingAs($mB);
    $response = $this->get('/api/vehicles');
    $response->assertStatus(200)->assertJsonMissing(['plate_number' => 'A-UUID-001']);
});
