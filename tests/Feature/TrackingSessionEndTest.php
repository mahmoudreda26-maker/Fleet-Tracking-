<?php

use App\Models\Company;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(CompanyContext::class)->clear();
});

// ============================================================
// Idempotency Tests
// ============================================================

test('driver can end a tracking session for the first time', function () {
    $company = Company::factory()->create(['slug' => 'cmp-end1', 'name' => 'الشركة أ', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.end1@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'END1-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $startResponse->assertStatus(201);

        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $session->update([
            'tracking_instance_id' => 'inst_end1_' . uniqid(),
            'instance_secret' => Hash::make('secret_end1_' . uniqid()),
        ]);

        $endRequestId = 'req_end1_' . uniqid();
        $endedAt = now()->toISOString();

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => $endedAt,
            'tracking_instance_id' => $session->tracking_instance_id,
            'instance_secret' => 'secret_end1_' . uniqid(),
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success', 'data', 'message',
            'data' => ['id', 'ended_at', 'end_request_id', 'status'],
        ]);
        expect($response->json('data.status'))->toBe('completed');
        expect($response->json('data.end_request_id'))->toBe($endRequestId);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('retry with same end_request_id returns previous result (idempotent)', function () {
    $company = Company::factory()->create(['slug' => 'cmp-idem', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.idem@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'IDEM-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $startResponse->assertStatus(201);

        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_idem_' . uniqid();
        $secret = 'secret_idem_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $endRequestId = 'req_idem_' . uniqid();
        $endedAt = now()->subMinutes(10)->toISOString();

        // First end
        $response1 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => $endedAt,
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response1->assertStatus(200);
        $firstEndedAt = $response1->json('data.ended_at');

        // Retry with same end_request_id and same ended_at
        $response2 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => $endedAt,
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response2->assertStatus(200);

        // ended_at should not change
        expect($response2->json('data.ended_at'))->toBe($firstEndedAt);
        expect($response2->json('data.end_request_id'))->toBe($endRequestId);

        // Verify in database
        $session->refresh();
        expect($session->ended_at->toISOString())->toBe($endedAt);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('retry with same end_request_id but different ended_at is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-conflict', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.conflict@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'CONF-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_conflict_' . uniqid();
        $secret = 'secret_conflict_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $endRequestId = 'req_conflict_' . uniqid();

        // First end
        $response1 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => now()->subMinutes(10)->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response1->assertStatus(200);

        // Retry with same end_request_id but different ended_at
        $response2 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response2->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('different end_request_id for completed session is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-diffreq', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.diffreq@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'DIFF-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_diffreq_' . uniqid();
        $secret = 'secret_diffreq_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        // First end
        $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_first_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ])->assertStatus(200);

        // Try to end again with different end_request_id
        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_second_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('session مختلفة مع end_request_id مستخدم سابقًا تُرفض', function () {
    $company = Company::factory()->create(['slug' => 'cmp-sharedreq', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driverA = User::factory()->create([
            'email' => 'driver.shared.a@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);
        $vehicleA = Vehicle::factory()->create([
            'plate_number' => 'SHARED-A-001',
            'status' => 'idle',
        ]);
        $driverA->update(['vehicle_id' => $vehicleA->id]);
        $vehicleA->update(['user_id' => $driverA->id]);

        $driverB = User::factory()->create([
            'email' => 'driver.shared.b@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);
        $vehicleB = Vehicle::factory()->create([
            'plate_number' => 'SHARED-B-001',
            'status' => 'idle',
        ]);
        $driverB->update(['vehicle_id' => $vehicleB->id]);
        $vehicleB->update(['user_id' => $driverB->id]);

        // Driver A starts session
        Sanctum::actingAs($driverA);
        $startResponseA = $this->postJson('/api/tracking-sessions/start');
        $startResponseA->assertStatus(201);
        $sessionAId = $startResponseA->json('data.id');
        $sessionA = TrackingSession::find($sessionAId);
        $instanceIdA = 'inst_shared_a_' . uniqid();
        $secretA = 'secret_shared_a_' . uniqid();
        $sessionA->update([
            'tracking_instance_id' => $instanceIdA,
            'instance_secret' => Hash::make($secretA),
        ]);

        $endRequestId = 'req_shared_' . uniqid();

        // Driver A ends session with shared end_request_id
        $endResponseA = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionAId,
            'end_request_id' => $endRequestId,
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceIdA,
            'instance_secret' => $secretA,
        ]);
        $endResponseA->assertStatus(200);

        // Driver B starts session
        Sanctum::actingAs($driverB);
        $startResponseB = $this->postJson('/api/tracking-sessions/start');
        $startResponseB->assertStatus(201);
        $sessionBId = $startResponseB->json('data.id');
        $sessionB = TrackingSession::find($sessionBId);
        $instanceIdB = 'inst_shared_b_' . uniqid();
        $secretB = 'secret_shared_b_' . uniqid();
        $sessionB->update([
            'tracking_instance_id' => $instanceIdB,
            'instance_secret' => Hash::make($secretB),
        ]);

        // Driver B tries to end with same end_request_id → must be rejected
        $endResponseB = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionBId,
            'end_request_id' => $endRequestId, // Same ID used by session A
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceIdB,
            'instance_secret' => $secretB,
        ]);
        $endResponseB->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('end request without end_request_id is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-noreq', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.noreq@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'NOREQ-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_noreq_' . uniqid();
        $secret = 'secret_noreq_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
            // Missing end_request_id
        ]);
        $response->assertStatus(422);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Tracking Instance Tests
// ============================================================

test('end with correct tracking_instance_id and instance_secret succeeds', function () {
    $company = Company::factory()->create(['slug' => 'cmp-inst', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.inst@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'INST-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_correct_' . uniqid();
        $secret = 'my_correct_secret_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_inst_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response->assertStatus(200);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('end with wrong tracking_instance_id is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-wronginst', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.wronginst@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'WRONG-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $session->update([
            'tracking_instance_id' => 'inst_real_' . uniqid(),
            'instance_secret' => Hash::make('secret_real_' . uniqid()),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_wronginst_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => 'inst_fake_' . uniqid(), // Wrong instance ID
            'instance_secret' => 'secret_real_' . uniqid(),
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('end with wrong instance_secret is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-wrongsecret', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.wrongsecret@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'WRONGSEC-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_wrongsec_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make('correct_secret_' . uniqid()),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_wrongsec_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => 'wrong_secret', // Wrong secret
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('end with missing instance_secret is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-missingsec', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.missingsec@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'MISSING-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $session->update([
            'tracking_instance_id' => 'inst_missing_' . uniqid(),
            'instance_secret' => Hash::make('secret_' . uniqid()),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_missing_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $session->tracking_instance_id,
            // Missing instance_secret
        ]);
        $response->assertStatus(422);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('session without tracking_instance_id cannot be ended', function () {
    $company = Company::factory()->create(['slug' => 'cmp-noinst', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.noinst@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'NOINST-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $session->update(['tracking_instance_id' => null]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_noinst_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => 'inst_' . uniqid(),
            'instance_secret' => 'secret_' . uniqid(),
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Recovery Tests
// ============================================================

test('recovery with new instance invalidates old instance', function () {
    $company = Company::factory()->create(['slug' => 'cmp-recover', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.recover@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'RECOVER-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $oldInstanceId = 'inst_old_' . uniqid();
        $oldSecret = 'old_secret_' . uniqid();
        $session->update([
            'tracking_instance_id' => $oldInstanceId,
            'instance_secret' => Hash::make($oldSecret),
        ]);

        // Perform recovery
        $newInstanceId = 'inst_new_' . uniqid();
        $newSecret = 'new_secret_' . uniqid();
        $recoverResponse = $this->postJson('/api/tracking-sessions/recover', [
            'new_tracking_instance_id' => $newInstanceId,
            'new_instance_secret' => $newSecret,
        ]);
        $recoverResponse->assertStatus(200);

        // Old instance should no longer work for end
        $endResponse = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_after_recover_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $oldInstanceId,
            'instance_secret' => $oldSecret,
        ]);
        $endResponse->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('recovery with new instance allows end with new instance', function () {
    $company = Company::factory()->create(['slug' => 'cmp-recover2', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.recover2@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'RECOVER2-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $oldInstanceId = 'inst_old2_' . uniqid();
        $session->update([
            'tracking_instance_id' => $oldInstanceId,
            'instance_secret' => Hash::make('old_secret2_' . uniqid()),
        ]);

        // Perform recovery
        $newInstanceId = 'inst_new2_' . uniqid();
        $newSecret = 'new_secret2_' . uniqid();
        $recoverResponse = $this->postJson('/api/tracking-sessions/recover', [
            'new_tracking_instance_id' => $newInstanceId,
            'new_instance_secret' => $newSecret,
        ]);
        $recoverResponse->assertStatus(200);

        // New instance should work for end
        $endResponse = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_newinst_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $newInstanceId,
            'instance_secret' => $newSecret,
        ]);
        $endResponse->assertStatus(200);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('recovery without active session is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-norecover', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.norecover@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        Sanctum::actingAs($driver);

        $response = $this->postJson('/api/tracking-sessions/recover', [
            'new_tracking_instance_id' => 'inst_norecover_' . uniqid(),
            'new_instance_secret' => 'secret_norecover_' . uniqid(),
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Locking / Concurrency Tests
// ============================================================

test('driver cannot start two active sessions simultaneously', function () {
    $company = Company::factory()->create(['slug' => 'cmp-doublestart', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.doublestart@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'DOUBLE-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        // First start
        $this->postJson('/api/tracking-sessions/start')->assertStatus(201);

        // Second start should fail
        $response = $this->postJson('/api/tracking-sessions/start');
        $response->assertStatus(409);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Authorization Tests
// ============================================================

test('driver cannot end another driver session', function () {
    $company = Company::factory()->create(['slug' => 'cmp-auth', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driverA = User::factory()->create([
            'email' => 'driver.auth.a@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);
        $driverB = User::factory()->create([
            'email' => 'driver.auth.b@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicleA = Vehicle::factory()->create([
            'plate_number' => 'AUTH-A-001',
            'status' => 'idle',
        ]);
        $driverA->update(['vehicle_id' => $vehicleA->id]);
        $vehicleA->update(['user_id' => $driverA->id]);

        $vehicleB = Vehicle::factory()->create([
            'plate_number' => 'AUTH-B-001',
            'status' => 'idle',
        ]);
        $driverB->update(['vehicle_id' => $vehicleB->id]);
        $vehicleB->update(['user_id' => $driverB->id]);

        // Driver A starts a session
        Sanctum::actingAs($driverA);
        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $startResponse->assertStatus(201);
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $session->update([
            'tracking_instance_id' => 'inst_auth_' . uniqid(),
            'instance_secret' => Hash::make('secret_auth_' . uniqid()),
        ]);

        // Driver B tries to end Driver A's session
        Sanctum::actingAs($driverB);
        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_cross_driver_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => 'inst_' . uniqid(),
            'instance_secret' => 'secret_' . uniqid(),
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('driver cannot access session from another company', function () {
    $companyA = Company::factory()->create(['slug' => 'cmp-cross-a', 'is_active' => true]);
    $companyB = Company::factory()->create(['slug' => 'cmp-cross-b', 'is_active' => true]);

    // Driver in company A starts a session
    app(CompanyContext::class)->set($companyA->id);
    try {
        $driverA = User::factory()->create([
            'email' => 'driver.cross.a@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);
        $vehicleA = Vehicle::factory()->create([
            'plate_number' => 'CROSS-A-001',
            'status' => 'idle',
        ]);
        $driverA->update(['vehicle_id' => $vehicleA->id]);
        $vehicleA->update(['user_id' => $driverA->id]);

        Sanctum::actingAs($driverA);
        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $startResponse->assertStatus(201);
        $sessionId = $startResponse->json('data.id');
    } finally {
        app(CompanyContext::class)->clear();
    }

    // Driver from company B tries to end session from company A
    app(CompanyContext::class)->set($companyB->id);
    try {
        $driverB = User::factory()->create([
            'email' => 'driver.cross.b@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);
        Sanctum::actingAs($driverB);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_cross_company_' . uniqid(),
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => 'inst_' . uniqid(),
            'instance_secret' => 'secret_' . uniqid(),
        ]);
        $response->assertStatus(404);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

// ============================================================
// Timestamp Tests
// ============================================================

test('ended_at is stored correctly from frontend', function () {
    $company = Company::factory()->create(['slug' => 'cmp-ts', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.ts@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'TS-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_ts_' . uniqid();
        $secret = 'secret_ts_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $customEndedAt = now()->subMinutes(5)->toISOString();

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_ts_' . uniqid(),
            'ended_at' => $customEndedAt,
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response->assertStatus(200);
        expect($response->json('data.ended_at'))->toBe($customEndedAt);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('ended_at before started_at is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-before', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.before@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'BEFORE-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_before_' . uniqid();
        $secret = 'secret_before_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_before_' . uniqid(),
            'ended_at' => $session->started_at->subHour()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response->assertStatus(422);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('ended_at in the future is rejected', function () {
    $company = Company::factory()->create(['slug' => 'cmp-future', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.future@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'FUTURE-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_future_' . uniqid();
        $secret = 'secret_future_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $response = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => 'req_future_' . uniqid(),
            'ended_at' => now()->addHour()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response->assertStatus(422);
    } finally {
        app(CompanyContext::class)->clear();
    }
});

test('retry does not change ended_at', function () {
    $company = Company::factory()->create(['slug' => 'cmp-nochange', 'is_active' => true]);

    app(CompanyContext::class)->set($company->id);

    try {
        $driver = User::factory()->create([
            'email' => 'driver.nochange@test.com',
            'role' => 'driver',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::factory()->create([
            'plate_number' => 'NOCHANGE-001',
            'status' => 'idle',
        ]);
        $driver->update(['vehicle_id' => $vehicle->id]);
        $vehicle->update(['user_id' => $driver->id]);

        Sanctum::actingAs($driver);

        $startResponse = $this->postJson('/api/tracking-sessions/start');
        $sessionId = $startResponse->json('data.id');
        $session = TrackingSession::find($sessionId);
        $instanceId = 'inst_nochange_' . uniqid();
        $secret = 'secret_nochange_' . uniqid();
        $session->update([
            'tracking_instance_id' => $instanceId,
            'instance_secret' => Hash::make($secret),
        ]);

        $endRequestId = 'req_nochange_' . uniqid();
        $originalEndedAt = now()->subMinutes(10)->toISOString();

        // First end
        $response1 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => $originalEndedAt,
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response1->assertStatus(200);

        // Retry with different ended_at - should be rejected
        $response2 = $this->postJson('/api/tracking-sessions/end', [
            'session_id' => $sessionId,
            'end_request_id' => $endRequestId,
            'ended_at' => now()->toISOString(),
            'tracking_instance_id' => $instanceId,
            'instance_secret' => $secret,
        ]);
        $response2->assertStatus(404);

        // Verify ended_at in database hasn't changed
        $session->refresh();
        expect($session->ended_at->toISOString())->toBe($originalEndedAt);
    } finally {
        app(CompanyContext::class)->clear();
    }
});
