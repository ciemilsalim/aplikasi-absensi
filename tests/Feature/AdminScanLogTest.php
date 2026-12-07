<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminScanLogTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function setupScanLogContext(): array
    {
        Carbon::setTestNow('2026-10-12 08:30:00');

        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'admin', 'name' => 'Petugas Piket']);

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
            'nis' => '1001',
            'nisn' => '0012345678',
            'name' => 'Budi Pratama',
            'school_class_id' => $schoolClass->id,
            'gender' => 'L',
            'status' => 'aktif',
        ]);

        $logMasuk = ScanLog::create([
            'user_id' => $operator->id,
            'user_name' => $operator->name,
            'user_role' => 'admin',
            'student_id' => $student->id,
            'student_name' => $student->name,
            'student_nis' => $student->nis,
            'scan_type' => 'masuk',
            'device_name' => 'Chrome • Windows',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/124.0.0.0',
            'ip_address' => '192.168.1.55',
            'scanned_at' => Carbon::parse('2026-10-12 06:45:00'),
        ]);

        $logPulang = ScanLog::create([
            'user_id' => $operator->id,
            'user_name' => $operator->name,
            'user_role' => 'admin',
            'student_id' => $student->id,
            'student_name' => $student->name,
            'student_nis' => $student->nis,
            'scan_type' => 'pulang',
            'device_name' => 'Chrome • Android (SM-A546E)',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 13; SM-A546E) Chrome/120.0.0.0',
            'ip_address' => '10.0.0.42',
            'scanned_at' => Carbon::parse('2026-10-12 14:15:00'),
        ]);

        $logGagal = ScanLog::create([
            'user_id' => $operator->id,
            'user_name' => $operator->name,
            'user_role' => 'admin',
            'student_id' => null,
            'student_name' => 'Tidak Dikenal',
            'student_nis' => '-',
            'scan_type' => 'gagal',
            'failure_reason' => 'Wajah tidak cocok dengan database',
            'device_name' => 'Chrome • Windows',
            'scanned_at' => Carbon::parse('2026-10-12 07:10:00'),
        ]);

        return compact('admin', 'operator', 'student', 'schoolClass', 'logMasuk', 'logPulang', 'logGagal');
    }

    public function test_admin_can_view_scan_logs_index_with_statistics(): void
    {
        $context = $this->setupScanLogContext();

        $response = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index'));

        $response->assertOk();
        $response->assertViewIs('admin.scan-logs.index');
        $response->assertViewHasAll([
            'logs',
            'dateFrom',
            'dateTo',
            'todayStats',
            'scannerUsers',
            'scannerDevices',
            'topScanners',
            'deviceStats',
            'perPage',
        ]);

        $deviceStats = $response->viewData('deviceStats');
        $this->assertCount(2, $deviceStats);
        $this->assertEquals('Chrome • Windows', $deviceStats->first()->device_name);
        $this->assertEquals(2, $deviceStats->first()->total_scan);

        $response->assertSee('data-device-icon="windows"', false);
        $response->assertSee('data-device-icon="android"', false);
        $response->assertSee('192.168.1.55');

        $todayStats = $response->viewData('todayStats');
        $this->assertEquals(3, $todayStats->total);
        $this->assertEquals(1, $todayStats->total_masuk);
        $this->assertEquals(1, $todayStats->total_pulang);
        $this->assertEquals(1, $todayStats->total_gagal);
    }

    public function test_admin_can_filter_scan_logs_by_type_and_search(): void
    {
        $context = $this->setupScanLogContext();

        // Filter scan masuk
        $response = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'scan_type' => 'masuk',
            ]));

        $response->assertOk();
        $logs = $response->viewData('logs');
        $this->assertCount(1, $logs);
        $this->assertEquals('masuk', $logs->first()->scan_type);

        // Filter search Budi
        $searchResponse = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'search' => 'Budi Pratama',
            ]));

        $searchResponse->assertOk();
        $searchLogs = $searchResponse->viewData('logs');
        $this->assertCount(2, $searchLogs); // masuk and pulang
    }

    public function test_admin_can_filter_scan_logs_by_operator_user(): void
    {
        $context = $this->setupScanLogContext();

        $response = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'user_id' => $context['operator']->id,
            ]));

        $response->assertOk();
        $logs = $response->viewData('logs');
        $this->assertCount(3, $logs);
    }

    public function test_admin_can_filter_and_search_scan_logs_by_device_name(): void
    {
        $context = $this->setupScanLogContext();

        $filterResponse = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'device_name' => 'Chrome • Android (SM-A546E)',
            ]));

        $filterResponse->assertOk();
        $filteredLogs = $filterResponse->viewData('logs');
        $this->assertCount(1, $filteredLogs);
        $this->assertEquals('Chrome • Android (SM-A546E)', $filteredLogs->first()->device_name);

        $searchResponse = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'search' => 'SM-A546E',
            ]));

        $searchResponse->assertOk();
        $this->assertCount(1, $searchResponse->viewData('logs'));

        $ipFilterResponse = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'ip_address' => '192.168.1.55',
            ]));

        $ipFilterResponse->assertOk();
        $this->assertCount(1, $ipFilterResponse->viewData('logs'));
        $this->assertEquals('192.168.1.55', $ipFilterResponse->viewData('logs')->first()->ip_address);

        $ipSearchResponse = $this->actingAs($context['admin'])
            ->get(route('admin.scan-logs.index', [
                'search' => '10.0.0.42',
            ]));

        $ipSearchResponse->assertOk();
        $this->assertCount(1, $ipSearchResponse->viewData('logs'));
    }

    public function test_attendance_scan_records_detected_device_name_from_user_agent_and_payload(): void
    {
        $context = $this->setupScanLogContext();

        \App\Models\Setting::updateOrCreate(['key' => 'school_latitude'], ['value' => '-8.583333']);
        \App\Models\Setting::updateOrCreate(['key' => 'school_longitude'], ['value' => '116.116667']);
        \App\Models\Setting::updateOrCreate(['key' => 'attendance_radius'], ['value' => '500']);
        \App\Models\Setting::updateOrCreate(['key' => 'jam_masuk'], ['value' => '07:30']);

        // 1. Scan gagal (siswa tidak ditemukan) otomatis mendeteksi perangkat & IP
        $failResponse = $this->actingAs($context['operator'])
            ->withServerVariables(['REMOTE_ADDR' => '192.168.10.88'])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Linux; Android 13; SM-A546E Build/TP1A) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36',
            ])
            ->postJson(route('attendance.store'), [
                'student_unique_id' => 'NON-EXISTENT-QR',
                'latitude' => -8.583333,
                'longitude' => 116.116667,
            ]);

        $failResponse->assertStatus(404);
        $this->assertDatabaseHas('scan_logs', [
            'scan_type' => 'gagal',
            'device_name' => 'Chrome • Android (SM-A546E)',
            'ip_address' => '192.168.10.88',
        ]);

        // 2. Scan berhasil menggunakan device_name eksplisit dari client (mis. User-Agent Client Hints)
        $successResponse = $this->actingAs($context['operator'])
            ->withServerVariables(['REMOTE_ADDR' => '192.168.10.99'])
            ->postJson(route('attendance.store'), [
                'student_unique_id' => $context['student']->unique_id,
                'latitude' => -8.583333,
                'longitude' => 116.116667,
                'device_name' => 'Chrome • Android (Redmi Note 13)',
            ]);

        $successResponse->assertStatus(200);
        $this->assertDatabaseHas('scan_logs', [
            'student_id' => $context['student']->id,
            'scan_type' => 'masuk',
            'device_name' => 'Chrome • Android (Redmi Note 13)',
            'ip_address' => '192.168.10.99',
        ]);
    }

    public function test_non_admin_cannot_access_scan_logs_and_overlong_device_name_is_rejected(): void
    {
        $context = $this->setupScanLogContext();
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->get(route('admin.scan-logs.index'))
            ->assertForbidden();

        $this->actingAs($context['operator'])
            ->postJson(route('attendance.store'), [
                'student_unique_id' => $context['student']->unique_id,
                'latitude' => -8.583333,
                'longitude' => 116.116667,
                'device_name' => str_repeat('A', 151),
            ])
            ->assertStatus(422);
    }
}
