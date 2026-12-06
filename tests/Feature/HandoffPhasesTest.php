<?php

use App\Models\Company;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\TrackingSession;
use App\Models\Location;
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

/* ================== phase 2: Tracking Session ================== */

test('السائق يبدأ جلسة تتبع بنجاح ويخزن vehicle_id', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.start@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-START',
            'user_id' => $driver->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->post('/api/tracking-sessions/start');

    $response->assertStatus(201);
    $response->assertJsonStructure([
        'data' => [
            'id',
            'driver' => ['id', 'name'],
            'vehicle' => ['id', 'plate_number'],
            'status',
            'started_at',
        ],
    ]);
    $response->assertJson(['data' => ['status' => 'active', 'vehicle' => ['id' => $vehicle->id]]]);
});

test('السائق بدون مركبة لا يستطيع بدء الجلسة', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.nov@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        // لا توجد مركبة مخصصة للسائق
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $this->post('/api/tracking-sessions/start')->assertStatus(401);
});

test('السائق لا يستطيع بدء جلسة مزدوجة', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.double@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-DOUBLE',
            'user_id' => $driver->id,
        ]);
        $session1 = TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $this->post('/api/tracking-sessions/start')->assertStatus(401);
});

test('السائق ينهي الجلسة بواسطة session_id', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.end@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-END',
            'user_id' => $driver->id,
        ]);
        $session = TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->post('/api/tracking-sessions/end', [
        'session_id' => $session->id,
    ]);

    $response->assertStatus(200);
    $response->assertJson(['data' => ['status' => 'completed']]);
});

test('السائق لا يستطيع إنهاء جلسة غير موجودة', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.end.none@test.com', 'driver');

    Sanctum::actingAs($driver);
    $this->post('/api/tracking-sessions/end', [
        'session_id' => '00000000-0000-0000-0000-000000000000',
    ])->assertStatus(401);
});

test('المدير يرى قائمة الجلسات مع pagination', function () {
    [$company, $manager] = makeCompanyUser('الشركة أ', 'm.list@test.com', 'manager');

    app(CompanyContext::class)->set($company->id);
    try {
        $driver = User::factory()->create([
            'email' => 'd.list@test.com',
            'role' => 'driver',
            'company_id' => $company->id,
        ]);
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-LIST',
            'user_id' => $driver->id,
        ]);

        TrackingSession::factory()->count(3)->create([
            'company_id' => $company->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($manager);
    $response = $this->get('/api/tracking-sessions?per_page=2');

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'data',
        'meta' => ['next_cursor'],
    ]);
});

/* ================== phase 3: Location & Offline Sync ================== */

test('السائق يرسل موقعًا مع session_id بنجاح', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.loc@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-LOC',
            'user_id' => $driver->id,
        ]);
        $session = TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->post('/api/locations', [
        'session_id' => $session->id,
        'type' => 'normal',
        'latitude' => 30.0444,
        'longitude' => 31.2357,
        'speed' => 45.5,
        'accuracy' => 10.0,
        'heading' => 90.0,
        'recorded_at' => now()->toISOString(),
    ]);

    $response->assertStatus(201);
    $response->assertJsonStructure([
        'data' => [
            'id',
            'session_id',
            'type',
            'latitude',
            'longitude',
            'accuracy',
            'speed',
            'heading',
            'recorded_at',
        ],
    ]);
    $response->assertJson(['data' => ['type' => 'normal', 'session_id' => $session->id]]);
});

test('السائق لا يرسل موقعًا لجلسة شركة أخرى', function () {
    [$cA, $dA] = makeCompanyUser('الشركة أ', 'd.loc.cross@test.com', 'driver');
    [$cB, $dB] = makeCompanyUser('الشركة ب', 'd.loc.cross.b@test.com', 'driver');

    app(CompanyContext::class)->set($cB->id);
    try {
        $sessionB = TrackingSession::factory()->create([
            'company_id' => $cB->id,
            'driver_id' => $dB->id,
            'status' => 'active',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    app(CompanyContext::class)->set($cA->id);
    try {
        Vehicle::factory()->create([
            'plate_number' => 'A-CROSS',
            'user_id' => $dA->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($dA);
    $this->post('/api/locations', [
        'session_id' => $sessionB->id,
        'latitude' => 30.0444,
        'longitude' => 31.2357,
        'recorded_at' => now()->toISOString(),
    ])->assertStatus(401);
});

test('المزامنة غير المتصلة تتعامل مع التكرار عبر client_uuid', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.sync@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-SYNC',
            'user_id' => $driver->id,
        ]);
        $session = TrackingSession::factory()->create([
            'company_id' => $company->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
        ]);

        // موقع مسبق بنفس client_uuid
        Location::factory()->create([
            'company_id' => $company->id,
            'user_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    // نحتاج إلى معرفة client_uuid المستخدم أعلاه - إعادة إنشاء للاختبار
    app(CompanyContext::class)->set($company->id);
    try {
        $existing = Location::where('user_id', $driver->id)->first();
        $clientUuid = $existing->client_uuid;
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->post('/api/locations/sync', [
        'locations' => [
            [
                'client_uuid' => $clientUuid, // مكرر
                'session_id' => $session->id,
                'latitude' => 30.0444,
                'longitude' => 31.2357,
                'recorded_at' => now()->toISOString(),
            ],
            [
                'client_uuid' => (string) \Illuminate\Support\Str::uuid(), // جديد
                'session_id' => $session->id,
                'latitude' => 30.0445,
                'longitude' => 31.2358,
                'recorded_at' => now()->toISOString(),
            ],
        ],
    ]);

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'successful',
        'already_synced',
        'failed',
    ]);
});

/* ================== phase 4: Heartbeat ================== */

test('السائق يرسل Heartbeat ويتم تحديث حالة الاتصال', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.hb@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-HB',
            'user_id' => $driver->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->post('/api/heartbeat');

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'data' => [
            'vehicle_id',
            'last_heartbeat_at',
            'is_online',
        ],
    ]);
});

/* ================== phase 5: Location History Pagination ================== */

test('تاريخ المواقع يرجع استجابة منقحة', function () {
    [$company, $driver] = makeCompanyUser('الشركة أ', 'd.hist@test.com', 'driver');

    app(CompanyContext::class)->set($company->id);
    try {
        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'A-HIST',
            'user_id' => $driver->id,
        ]);

        Location::factory()->count(5)->create([
            'company_id' => $company->id,
            'user_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    Sanctum::actingAs($driver);
    $response = $this->get('/api/locations/history', [
        'vehicle_id' => $vehicle->id,
        'date' => now()->toDateString(),
        'per_page' => 2,
    ]);

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'data',
        'pagination' => [
            'total',
            'per_page',
            'current_page',
            'last_page',
        ],
    ]);
});
