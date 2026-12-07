<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppNotificationJob;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Calendar;
use App\Models\LeaveRequest;
use App\Models\ParentModel;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Notification\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SendDailyAttendanceWhatsAppCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    protected function setupContext(string $testNow = '2026-10-12 09:00:00'): array
    {
        Carbon::setTestNow($testNow);
        Cache::flush();

        $admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);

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

        // 1. Siswa Hadir Tepat Waktu (punya ortu + no HP)
        $studentPresent = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '4001',
            'name' => 'Budi Santoso',
            'gender' => 'L',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);
        $attendancePresent = Attendance::create([
            'student_id' => $studentPresent->id,
            'attendance_time' => Carbon::parse('2026-10-12 07:10:00'),
            'status' => 'tepat_waktu',
        ]);
        $parentPresentUser = User::factory()->create(['role' => 'parent']);
        $parentPresent = ParentModel::create([
            'user_id' => $parentPresentUser->id,
            'name' => 'Ibu Budi',
            'phone_number' => '081234567891',
        ]);
        $studentPresent->parents()->attach($parentPresent->id);

        // 2. Siswa Alpa (punya ortu + no HP)
        $studentAlpa = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '4002',
            'name' => 'Siti Aminah',
            'gender' => 'P',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);
        $attendanceAlpa = Attendance::create([
            'student_id' => $studentAlpa->id,
            'attendance_time' => Carbon::parse('2026-10-12 08:30:00'),
            'status' => 'alpa',
        ]);
        $parentAlpaUser = User::factory()->create(['role' => 'parent']);
        $parentAlpa = ParentModel::create([
            'user_id' => $parentAlpaUser->id,
            'name' => 'Bapak Siti',
            'phone_number' => '081234567892',
        ]);
        $studentAlpa->parents()->attach($parentAlpa->id);

        // 3. Siswa Aktif tanpa no HP orang tua (harus dilewati)
        $studentNoPhone = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '4003',
            'name' => 'Andi Tanpa HP',
            'gender' => 'L',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);

        // 4. Siswa Inaktif / Lulus (harus dilewati meski punya ortu)
        $studentAlumni = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '4004',
            'name' => 'Dewi Alumni',
            'gender' => 'P',
            'unique_id' => (string) Str::uuid(),
            'status' => 'lulus',
        ]);
        $parentAlumniUser = User::factory()->create(['role' => 'parent']);
        $parentAlumni = ParentModel::create([
            'user_id' => $parentAlumniUser->id,
            'name' => 'Orang Tua Dewi',
            'phone_number' => '081234567893',
        ]);
        $studentAlumni->parents()->attach($parentAlumni->id);

        return compact(
            'admin',
            'teacherUser',
            'schoolClass',
            'studentPresent',
            'attendancePresent',
            'studentAlpa',
            'attendanceAlpa',
            'studentNoPhone',
            'studentAlumni'
        );
    }

    public function test_command_skips_when_daily_summary_setting_is_off(): void
    {
        Queue::fake();
        $this->setupContext();
        Setting::updateOrCreate(['key' => 'wa_notify_daily_summary'], ['value' => 'off']);

        $this->artisan('attendance:send-daily-whatsapp')
            ->expectsOutputToContain('sedang dinonaktifkan')
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_command_skips_on_weekend(): void
    {
        Queue::fake();
        $this->setupContext('2026-10-10 09:00:00'); // Sabtu
        Setting::updateOrCreate(['key' => 'wa_notify_daily_summary'], ['value' => 'on']);

        $this->artisan('attendance:send-daily-whatsapp')
            ->expectsOutputToContain('akhir pekan')
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_command_skips_on_calendar_holiday(): void
    {
        Queue::fake();
        $this->setupContext('2026-10-12 09:00:00');
        Setting::updateOrCreate(['key' => 'wa_notify_daily_summary'], ['value' => 'on']);

        Calendar::create([
            'title' => 'Hari Libur Nasional',
            'start_date' => '2026-10-12',
            'end_date' => '2026-10-12',
            'is_holiday' => true,
            'is_self_study' => false,
        ]);

        $this->artisan('attendance:send-daily-whatsapp')
            ->expectsOutputToContain('Hari Libur Nasional')
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_command_dispatches_daily_whatsapp_jobs_for_active_students_with_parent_phone_and_is_idempotent(): void
    {
        Queue::fake();
        $context = $this->setupContext('2026-10-12 09:00:00');
        Setting::updateOrCreate(['key' => 'wa_notify_daily_summary'], ['value' => 'on']);

        // Eksekusi pertama
        $this->artisan('attendance:send-daily-whatsapp')
            ->expectsOutputToContain('2 notifikasi WA absensi harian dijadwalkan')
            ->assertExitCode(0);

        Queue::assertPushed(SendWhatsAppNotificationJob::class, 2);
        Queue::assertPushed(SendWhatsAppNotificationJob::class, function (SendWhatsAppNotificationJob $job) use ($context) {
            return $job->type === 'daily_summary'
                && $job->studentId === $context['studentPresent']->id
                && $job->attendanceId === $context['attendancePresent']->id
                && $job->date === '2026-10-12';
        });
        Queue::assertPushed(SendWhatsAppNotificationJob::class, function (SendWhatsAppNotificationJob $job) use ($context) {
            return $job->type === 'daily_summary'
                && $job->studentId === $context['studentAlpa']->id
                && $job->attendanceId === $context['attendanceAlpa']->id
                && $job->date === '2026-10-12';
        });

        // Eksekusi kedua pada hari yang sama tanpa --force tidak boleh mengirim ulang
        Queue::fake();
        $this->artisan('attendance:send-daily-whatsapp')
            ->expectsOutputToContain('0 notifikasi WA absensi harian dijadwalkan (dilewati tanpa no HP: 1, sudah dikirim: 2)')
            ->assertExitCode(0);
        Queue::assertNothingPushed();

        // Dengan --force harus mengirim ulang
        $this->artisan('attendance:send-daily-whatsapp --force')
            ->expectsOutputToContain('2 notifikasi WA absensi harian dijadwalkan')
            ->assertExitCode(0);
        Queue::assertPushed(SendWhatsAppNotificationJob::class, 2);
    }

    public function test_service_sends_formatted_daily_summary_via_fonnte_for_present_and_leave_students(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);

        $context = $this->setupContext('2026-10-12 09:00:00');
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'fonnte']);
        Setting::updateOrCreate(['key' => 'wa_gateway_token'], ['value' => 'token-test-0900']);
        Setting::updateOrCreate(['key' => 'wa_notify_daily_summary'], ['value' => 'on']);
        Setting::updateOrCreate(['key' => 'school_name'], ['value' => 'SMPN 1 Nusantara']);

        $service = app(WhatsAppNotificationService::class);
        $results = $service->sendDailyAttendanceSummaryNotification(
            $context['studentPresent'],
            $context['attendancePresent'],
            Carbon::parse('2026-10-12')
        );

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['result']['success']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request['target'] === '6281234567891'
                && str_contains($request['message'], 'SMPN 1 Nusantara')
                && str_contains($request['message'], 'Budi Santoso')
                && str_contains($request['message'], 'VII-A')
                && str_contains($request['message'], 'Hadir (Tepat Waktu)')
                && str_contains($request['message'], '07:10 WITA');
        });

        // Cek fallback LeaveRequest jika attendance null
        $studentLeave = Student::create([
            'school_class_id' => $context['schoolClass']->id,
            'nis' => '4005',
            'name' => 'Rina Sakit',
            'gender' => 'P',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);
        $parentLeaveUser = User::factory()->create(['role' => 'parent']);
        $parentLeave = ParentModel::create([
            'user_id' => $parentLeaveUser->id,
            'name' => 'Ibu Rina',
            'phone_number' => '081234567899',
        ]);
        $studentLeave->parents()->attach($parentLeave->id);

        LeaveRequest::create([
            'student_id' => $studentLeave->id,
            'start_date' => '2026-10-12',
            'end_date' => '2026-10-12',
            'type' => 'sakit',
            'status' => 'approved',
            'reason' => 'Demam',
        ]);

        $leaveResults = $service->sendDailyAttendanceSummaryNotification(
            $studentLeave,
            null,
            Carbon::parse('2026-10-12')
        );

        $this->assertCount(1, $leaveResults);
        Http::assertSent(function ($request) {
            return $request['target'] === '6281234567899'
                && str_contains($request['message'], 'Rina Sakit')
                && str_contains($request['message'], 'Sakit (Disetujui)');
        });
    }

    public function test_admin_can_toggle_daily_summary_setting_and_non_admin_is_forbidden(): void
    {
        $context = $this->setupContext();

        // Non-admin ditolak (403)
        $this->actingAs($context['teacherUser'])
            ->post(route('admin.settings.update'), [
                'form_type' => 'whatsapp',
                'wa_gateway_provider' => 'log',
                'wa_notify_daily_summary' => 'on',
            ])
            ->assertForbidden();

        // Admin berhasil menyimpan
        $this->actingAs($context['admin'])
            ->post(route('admin.settings.update'), [
                'form_type' => 'whatsapp',
                'wa_gateway_provider' => 'log',
                'wa_notify_daily_summary' => 'on',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('on', Setting::where('key', 'wa_notify_daily_summary')->value('value'));

        $this->actingAs($context['admin'])
            ->get(route('admin.settings.whatsapp'))
            ->assertOk()
            ->assertSee('wa_notify_daily_summary', false);
    }

    public function test_daily_whatsapp_command_is_scheduled_at_09_00_weekdays(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->filter(function ($event) {
            return str_contains((string) $event->command, 'attendance:send-daily-whatsapp');
        });

        $this->assertCount(1, $events);
        $this->assertEquals('0 9 * * 1-5', $events->first()->expression);
    }
}
