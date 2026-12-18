<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentFingerprint;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentFingerprintScanTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function setupContext(): array
    {
        Carbon::setTestNow('2026-10-12 07:15:00'); // Senin, 07:15 (tepat waktu)

        $scannerUser = User::factory()->create([
            'role' => 'operator',
            'name' => 'Petugas Kiosk',
        ]);

        Setting::updateOrCreate(['key' => 'school_latitude'], ['value' => '-6.200000']);
        Setting::updateOrCreate(['key' => 'school_longitude'], ['value' => '106.816666']);
        Setting::updateOrCreate(['key' => 'attendance_radius'], ['value' => '500']);
        Setting::updateOrCreate(['key' => 'jam_masuk'], ['value' => '07:30']);
        Setting::updateOrCreate(['key' => 'jam_pulang'], ['value' => '16:00']);

        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $semester = Semester::create([
            'academic_year_id' => $academicYear->id,
            'name' => 'Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $teacher = Teacher::create([
            'user_id' => $teacherUser->id,
            'name' => 'Wali Kelas VII-A',
            'nip' => '198401012010011005',
        ]);

        $schoolClass = SchoolClass::create([
            'name' => 'VII-A',
            'teacher_id' => $teacher->id,
            'academic_year_id' => $academicYear->id,
            'semester_id' => $semester->id,
        ]);

        $student = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '2026001',
            'name' => 'Siti Aisyah',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);

        $inactiveStudent = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '2026002',
            'name' => 'Alumni Siswa',
            'unique_id' => (string) Str::uuid(),
            'status' => 'lulus',
        ]);

        return compact('scannerUser', 'student', 'inactiveStudent');
    }

    public function test_guest_and_parent_cannot_access_fingerprint_endpoints(): void
    {
        $this->get(route('attendance.fingerprint.students'))->assertRedirect(route('login'));
        $this->postJson(route('attendance.fingerprint.scan'), [])->assertStatus(401);

        $parent = User::factory()->create(['role' => 'parent']);
        $this->actingAs($parent)
            ->post(route('attendance.fingerprint.challenge'))
            ->assertRedirect();

        $studentUser = User::factory()->create(['role' => 'student']);
        $this->actingAs($studentUser)
            ->post(route('attendance.fingerprint.challenge'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_can_enroll_and_scan_student_with_hardware_fingerprint_code(): void
    {
        $ctx = $this->setupContext();

        $enrollResponse = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.register'), [
            'student_unique_id' => $ctx['student']->unique_id,
            'finger_label' => 'telunjuk_kanan',
            'mode' => 'hardware_code',
            'fingerprint_code' => 'FP-USB-10001',
        ]);

        $enrollResponse->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('student_fingerprints', [
            'student_id' => $ctx['student']->id,
            'finger_label' => 'telunjuk_kanan',
            'fingerprint_code' => 'FP-USB-10001',
        ]);

        // Scan clock-in
        $scanResponse = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.scan'), [
            'mode' => 'hardware_code',
            'fingerprint_code' => 'FP-USB-10001',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $scanResponse->assertStatus(200)
            ->assertJsonPath('status', 'clock_in')
            ->assertJsonPath('attendance_status', 'tepat_waktu')
            ->assertJsonPath('student_name', 'Siti Aisyah')
            ->assertJsonPath('finger_label', 'Telunjuk Kanan');

        $this->assertDatabaseHas('attendances', [
            'student_id' => $ctx['student']->id,
            'status' => 'tepat_waktu',
        ]);

        $this->assertDatabaseHas('scan_logs', [
            'student_id' => $ctx['student']->id,
            'scan_type' => 'masuk',
        ]);

        // Scan clock-out after jam_pulang
        Carbon::setTestNow('2026-10-12 16:15:00');
        $clockOutResponse = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.scan'), [
            'mode' => 'hardware_code',
            'fingerprint_code' => 'FP-USB-10001',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $clockOutResponse->assertStatus(200)
            ->assertJsonPath('status', 'clock_out');

        $attendance = Attendance::where('student_id', $ctx['student']->id)->first();
        $this->assertNotNull($attendance->checkout_time);
    }

    public function test_can_enroll_and_scan_student_with_webauthn_challenge_verification(): void
    {
        $ctx = $this->setupContext();

        // 1. Request WebAuthn challenge for enrollment
        $challengeRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.challenge'));
        $challengeRes->assertStatus(200);
        $challenge = $challengeRes->json('challenge');

        $clientDataCreate = $this->base64UrlEncode(json_encode([
            'type' => 'webauthn.create',
            'challenge' => $challenge,
            'origin' => 'http://localhost',
        ]));

        $credentialId = $this->base64UrlEncode('cred-siti-telunjuk-kanan-001');

        $enrollRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.register'), [
            'student_unique_id' => $ctx['student']->unique_id,
            'finger_label' => 'jempol_kanan',
            'mode' => 'webauthn',
            'credential_id' => $credentialId,
            'client_data_json' => $clientDataCreate,
        ]);

        $enrollRes->assertStatus(201)->assertJsonPath('status', 'success');

        // 2. Request WebAuthn challenge for scan
        $scanChallengeRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.challenge'));
        $scanChallengeRes->assertStatus(200);
        $scanChallenge = $scanChallengeRes->json('challenge');
        $this->assertContains($credentialId, $scanChallengeRes->json('allow_credentials'));

        $clientDataGet = $this->base64UrlEncode(json_encode([
            'type' => 'webauthn.get',
            'challenge' => $scanChallenge,
            'origin' => 'http://localhost',
        ]));

        $scanRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.scan'), [
            'mode' => 'webauthn',
            'credential_id' => $credentialId,
            'client_data_json' => $clientDataGet,
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $scanRes->assertStatus(200)
            ->assertJsonPath('status', 'clock_in')
            ->assertJsonPath('finger_label', 'Jempol Kanan');

        // 3. Replay attack with same challenge must fail (422)
        $replayRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.scan'), [
            'mode' => 'webauthn',
            'credential_id' => $credentialId,
            'client_data_json' => $clientDataGet,
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $replayRes->assertStatus(422)
            ->assertJsonPath('status', 'challenge_error');
    }

    public function test_inactive_student_cannot_enroll_and_unknown_fingerprint_returns_404(): void
    {
        $ctx = $this->setupContext();

        $inactiveRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.register'), [
            'student_unique_id' => $ctx['inactiveStudent']->unique_id,
            'finger_label' => 'telunjuk_kiri',
            'mode' => 'hardware_code',
            'fingerprint_code' => 'FP-INACTIVE-999',
        ]);

        $inactiveRes->assertStatus(403)
            ->assertJsonPath('status', 'inactive_error');

        $unknownRes = $this->actingAs($ctx['scannerUser'])->postJson(route('attendance.fingerprint.scan'), [
            'mode' => 'hardware_code',
            'fingerprint_code' => 'FP-UNKNOWN-000',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $unknownRes->assertStatus(404)
            ->assertJsonPath('status', 'not_found');

        $this->assertDatabaseHas('scan_logs', [
            'scan_type' => 'gagal',
            'failure_reason' => 'Sidik jari tidak dikenali',
        ]);
    }

    public function test_can_list_and_delete_student_fingerprint(): void
    {
        $ctx = $this->setupContext();

        $fp = StudentFingerprint::create([
            'student_id' => $ctx['student']->id,
            'finger_label' => 'telunjuk_kiri',
            'fingerprint_code' => 'FP-DEL-001',
            'registered_by' => $ctx['scannerUser']->id,
        ]);

        $listRes = $this->actingAs($ctx['scannerUser'])->getJson(route('attendance.fingerprint.students', ['q' => 'Siti']));
        $listRes->assertStatus(200)
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.fingerprints.0.id', $fp->id);

        $codesRes = $this->actingAs($ctx['scannerUser'])->getJson(route('attendance.fingerprint.codes'));
        $codesRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['FP-DEL-001']);

        $delRes = $this->actingAs($ctx['scannerUser'])->deleteJson(route('attendance.fingerprint.destroy', $fp));
        $delRes->assertStatus(200);

        $this->assertDatabaseMissing('student_fingerprints', ['id' => $fp->id]);
    }
}
