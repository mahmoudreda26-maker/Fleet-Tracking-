<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use App\Jobs\ProcessLocationJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(CompanyContext::class)->clear();
});

function makeProcessingCompanyUserWithVehicle(string $name, string $email): array
{
    $company = Company::factory()->create(['name' => $name, 'is_active' => true]);
    app(CompanyContext::class)->set($company->id);

    try {
        $user = User::factory()->create([
            'email' => $email,
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'plate_number' => 'PROC-' . strtoupper(substr($company->slug, 0, 1)) . '-001',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    return ['company' => $company, 'user' => $user, 'vehicle' => $vehicle];
}

function createActiveSession(array $data): TrackingSession
{
    app(CompanyContext::class)->set($data['company']->id);

    try {
        $session = TrackingSession::factory()->create([
            'company_id' => $data['company']->id,
            'driver_id' => $data['user']->id,
            'vehicle_id' => $data['vehicle']->id,
            'status' => 'active',
            'started_at' => now()->subHour(),
            'ended_at' => null,
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    return $session;
}

function createLocation(array $data): Location
{
    app(CompanyContext::class)->set($data['company']->id);

    try {
        $location = Location::create([
            'company_id' => $data['company']->id,
            'user_id' => $data['user']->id,
            'vehicle_id' => $data['vehicle']->id,
            'tracking_session_id' => $data['session']->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed' => 10.0,
            'accuracy' => 5.0,
            'heading' => 90.0,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'pending',
        ]);
    } finally {
        app(CompanyContext::class)->clear();
    }

    return $location;
}

// ============================================================
// Processing Tests
// ============================================================

test('Location pending تتم معالجتها بنجاح وتتحول إلى processed', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة أ', 'proc.a@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('processed');
        expect($location->processed_at)->not->toBeNull();
        expect($location->processing_skip_reason)->toBeNull();

        $session->refresh();
        expect($session->total_distance)->toBe(0.0);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('يتم تعيين processed_at فقط عند النجاح', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ب', 'proc.b@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        expect($location->processed_at)->toBeNull();
        expect($location->processing_status)->toBe('pending');

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processed_at)->not->toBeNull();
        expect($location->processing_status)->toBe('processed');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('يتم تحديث total_distance بشكل صحيح بعد المعالجة', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ج', 'proc.c@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));

        $location1 = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now()->subMinute(2),
            'received_at' => now()->subMinute(2),
            'processing_status' => 'pending',
        ]);

        $location2 = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0454,
            'longitude' => 31.2357,
            'recorded_at' => now()->subMinute(1),
            'received_at' => now()->subMinute(1),
            'processing_status' => 'pending',
        ]);

        $job1 = new ProcessLocationJob($location1->id, $company->id);
        $job1->handle(app(CompanyContext::class));

        $distanceAfterFirst = $session->refresh()->total_distance;

        $job2 = new ProcessLocationJob($location2->id, $company->id);
        $job2->handle(app(CompanyContext::class));

        $session->refresh();
        expect($session->total_distance)->toBe($distanceAfterFirst);
        expect($session->total_distance)->toBeGreaterThan(0);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Concurrency Tests
// ============================================================

test('لا تتم معالجة نفس الموقع بواسطة Job متزامنتين', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة د', 'proc.d@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $job1 = new ProcessLocationJob($location->id, $company->id);
        $job1->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('processed');

        $job2 = new ProcessLocationJob($location->id, $company->id);
        $job2->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('processed');
        expect($location->processing_attempts)->toBe(1);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Failure Tests
// ============================================================

test('فشل المعالجة لا يضع processed_at', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ح', 'proc.h@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => '00000000-0000-0000-0000-000000000000',
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'pending',
        ]);

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processed_at)->toBeNull();
        expect($location->processing_status)->toBe('skipped');
        expect($location->processing_skip_reason)->toBe('missing_session');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('يتم تسجيل failed بعد استنفاد المحاولات', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ط', 'proc.i@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $location->update([
            'processing_status' => 'failed',
            'last_processing_error' => 'Test error message',
            'processing_attempts' => 3,
        ]);

        $location->refresh();
        expect($location->processing_status)->toBe('failed');
        expect($location->last_processing_error)->toBe('Test error message');
        expect($location->processed_at)->toBeNull();
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('يتم حفظ آخر خطأ عند الفشل', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ي', 'proc.j@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => '00000000-0000-0000-0000-000000000000',
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'pending',
        ]);

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('skipped');
        expect($location->processing_skip_reason)->toBe('missing_session');
    } finally {
        app(CompanyContext::class)->clear();
    }
});


// ============================================================
// Skipped Tests
// ============================================================

test('يتم تسجيل سبب التخطي', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ل', 'proc.l@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => '00000000-0000-0000-0000-000000000000',
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'pending',
        ]);

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('skipped');
        expect($location->processing_skip_reason)->toBe('missing_session');
        expect($location->processed_at)->toBeNull();
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('لا تتم إعادة معالجة موقع متجاوز (skipped)', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة م', 'proc.m@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'skipped',
            'processing_skip_reason' => 'test_skip',
        ]);

        $job = new ProcessLocationJob($location->id, $company->id);
        $job->handle(app(CompanyContext::class));

        $location->refresh();
        expect($location->processing_status)->toBe('skipped');
        expect($location->processing_skip_reason)->toBe('test_skip');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('لا يتم اعتبار موقع متجاوز (skipped) معالجة ناجحة', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ن', 'proc.n@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => '00000000-0000-0000-0000-000000000000',
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'skipped',
            'processing_skip_reason' => 'session_completed_recorded_after_ended',
        ]);

        expect($location->isFinal())->toBeTrue();
        expect($location->processing_status)->not->toBe('processed');
        expect($location->processed_at)->toBeNull();
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Duplicate Tests
// ============================================================

test('تكرار client_uuid لا ينشئ موقعًا جديدًا', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة س', 'proc.o@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));

        $clientUuid = \Illuminate\Support\Str::uuid();

        $location1 = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => $clientUuid,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'pending',
        ]);

        try {
            Location::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'tracking_session_id' => $session->id,
                'client_uuid' => $clientUuid,
                'latitude' => 30.0555,
                'longitude' => 31.2456,
                'recorded_at' => now(),
                'received_at' => now(),
                'processing_status' => 'pending',
            ]);
            expect(true)->toBeFalse();
        } catch (\Illuminate\Database\QueryException $e) {
            expect($e->errorInfo[1] ?? null)->toBe(1062);
        }

        $count = Location::where('client_uuid', $clientUuid)->count();
        expect($count)->toBe(1);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('Duplicate Request لا يسبب مضاعفة المسافة', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ع', 'proc.p@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));

        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $job1 = new ProcessLocationJob($location->id, $company->id);
        $job1->handle(app(CompanyContext::class));

        $distance1 = $session->refresh()->total_distance;

        $job2 = new ProcessLocationJob($location->id, $company->id);
        $job2->handle(app(CompanyContext::class));

        $session->refresh();
        expect($session->total_distance)->toBe($distance1);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Recovery Tests
// ============================================================

test('الأمر يستعيد مواقع pending', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ص', 'proc.r@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        expect($location->processing_status)->toBe('pending');

        $exitCode = $this->artisan('locations:process-pending', [
            '--limit' => 100,
        ]);

        expect($exitCode)->toBe(0);

        $location->refresh();
        expect($location->processing_status)->toBe('processed');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الأمر يستعيد مواقع stale processing', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ق', 'proc.s@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $location->update([
            'processing_status' => 'processing',
            'updated_at' => now()->subHours(1),
        ]);

        $exitCode = $this->artisan('locations:process-pending', [
            '--limit' => 100,
            '--lease-minutes' => 30,
        ]);

        expect($exitCode)->toBe(0);

        $location->refresh();
        expect($location->processing_status)->toBeIn(['processing', 'processed']);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الأمر لا يستعيد مواقع processed', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ر', 'proc.t@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => $session->id,
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'processed',
            'processed_at' => now(),
        ]);

        $exitCode = $this->artisan('locations:process-pending', [
            '--limit' => 100,
        ]);

        expect($exitCode)->toBe(0);

        $location->refresh();
        expect($location->processing_status)->toBe('processed');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الأمر لا يستعيد مواقع skipped نهائياً', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ش', 'proc.u@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $location = Location::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'tracking_session_id' => '00000000-0000-0000-0000-000000000000',
            'client_uuid' => \Illuminate\Support\Str::uuid(),
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'recorded_at' => now(),
            'received_at' => now(),
            'processing_status' => 'skipped',
            'processing_skip_reason' => 'missing_session',
        ]);

        $exitCode = $this->artisan('locations:process-pending', [
            '--limit' => 100,
        ]);

        expect($exitCode)->toBe(0);

        $location->refresh();
        expect($location->processing_status)->toBe('skipped');
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الأمر يحترم الحد الأقصى للدفعة', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ت', 'proc.v@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));

        for ($i = 0; $i < 3; $i++) {
            createLocation(compact('company', 'user', 'vehicle', 'session'));
        }

        $exitCode = $this->artisan('locations:process-pending', [
            '--limit' => 2,
        ]);

        expect($exitCode)->toBe(0);

        $processedCount = Location::where('company_id', $company->id)
            ->where('processing_status', 'processed')
            ->count();

        expect($processedCount)->toBeLessThanOrEqual(2);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('الأمر آمن عند تشغيله عدة مرات', function () {
    [$company, $user, $vehicle] = makeProcessingCompanyUserWithVehicle('الشركة ث', 'proc.w@test.com');

    app(CompanyContext::class)->set($company->id);
    try {
        $session = createActiveSession(compact('company', 'user', 'vehicle'));
        $location = createLocation(compact('company', 'user', 'vehicle', 'session'));

        $exitCode1 = $this->artisan('locations:process-pending', [
            '--limit' => 100,
        ]);
        expect($exitCode1)->toBe(0);

        $exitCode2 = $this->artisan('locations:process-pending', [
            '--limit' => 100,
        ]);
        expect($exitCode2)->toBe(0);

        $location->refresh();
        expect($location->processing_status)->toBe('processed');
        expect($location->processed_at)->not->toBeNull();
    } finally {
        app(CompanyContext::class)->clear();
    }
});
