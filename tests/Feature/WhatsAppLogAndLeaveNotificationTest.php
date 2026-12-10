<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppNotificationJob;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\ParentModel;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\Admin\AdminLeaveRequestService;
use App\Services\Notification\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppLogAndLeaveNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function setupContext(): array
    {
        Carbon::setTestNow('2026-10-12 08:30:00');

        $admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create(['role' => 'teacher']);
        $parentUser = User::factory()->create(['role' => 'parent']);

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
            'name' => 'Wali Kelas VIII-A',
            'nip' => '198501012010011009',
        ]);

        $schoolClass = SchoolClass::create([
            'name' => 'VIII-A',
            'teacher_id' => $teacher->id,
            'academic_year_id' => $academicYear->id,
            'semester_id' => $semester->id,
        ]);

        $student = Student::create([
            'school_class_id' => $schoolClass->id,
            'nis' => '4001',
            'name' => 'Siti Rahma',
            'gender' => 'P',
            'unique_id' => (string) Str::uuid(),
            'status' => 'aktif',
        ]);

        $parent = ParentModel::create([
            'user_id' => $parentUser->id,
            'name' => 'Ibu Rahma',
            'phone_number' => '081298765432',
            'is_onboarding_completed' => true,
        ]);
        $student->parents()->attach($parent->id);

        return compact('admin', 'teacherUser', 'parentUser', 'student', 'parent');
    }

    public function test_whatsapp_service_records_database_logs_for_simulated_sent_and_failed(): void
    {
        $context = $this->setupContext();
        $service = app(WhatsAppNotificationService::class);

        // 1. Simulated (log mode)
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'log']);
        $service->sendMessage('081298765432', 'Pesan simulasi', [
            'student_id' => $context['student']->id,
            'parent_id' => $context['parent']->id,
            'recipient_name' => $context['parent']->name,
            'type' => 'clock_in',
        ]);

        $this->assertDatabaseHas('whatsapp_logs', [
            'student_id' => $context['student']->id,
            'parent_id' => $context['parent']->id,
            'type' => 'clock_in',
            'recipient_phone' => '6281298765432',
            'provider' => 'log',
            'status' => 'simulated',
        ]);

        // 2. Sent via Fonnte
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'fonnte']);
        Setting::updateOrCreate(['key' => 'wa_gateway_token'], ['value' => 'token-valid']);
        Http::fake([
            'https://api.fonnte.com/send' => Http::sequence()
                ->push(['status' => true, 'detail' => 'sent'], 200)
                ->push(['status' => false, 'reason' => 'invalid device'], 500),
        ]);

        $service->sendMessage('081298765432', 'Pesan sukses', ['type' => 'clock_out']);
        $this->assertDatabaseHas('whatsapp_logs', [
            'type' => 'clock_out',
            'provider' => 'fonnte',
            'status' => 'sent',
            'http_status' => 200,
        ]);

        // 3. Failed via Fonnte (HTTP 500)
        $service->sendMessage('081298765432', 'Pesan gagal', ['type' => 'absent']);
        $this->assertDatabaseHas('whatsapp_logs', [
            'type' => 'absent',
            'provider' => 'fonnte',
            'status' => 'failed',
            'http_status' => 500,
        ]);
    }

    public function test_leave_approval_and_rejection_dispatch_and_log_whatsapp_notifications(): void
    {
        $context = $this->setupContext();
        Setting::updateOrCreate(['key' => 'wa_notify_leave'], ['value' => 'on']);
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'log']);

        Queue::fake();

        $leaveApprove = LeaveRequest::create([
            'student_id' => $context['student']->id,
            'parent_id' => $context['parent']->id,
            'type' => 'sakit',
            'start_date' => '2026-10-12',
            'end_date' => '2026-10-12',
            'reason' => 'Demam tinggi',
            'status' => 'pending',
            'submission_source' => 'aplikasi_ortu',
        ]);

        $leaveReject = LeaveRequest::create([
            'student_id' => $context['student']->id,
            'parent_id' => $context['parent']->id,
            'type' => 'izin',
            'start_date' => '2026-10-13',
            'end_date' => '2026-10-13',
            'reason' => 'Acara keluarga',
            'status' => 'pending',
            'submission_source' => 'aplikasi_ortu',
        ]);

        $leaveService = app(AdminLeaveRequestService::class);
        $leaveService->approveParentRequest($leaveApprove, $context['admin']->id);
        $leaveService->rejectParentRequest($leaveReject, 'Surat pendukung belum dilampirkan', $context['admin']->id);

        Queue::assertPushed(SendWhatsAppNotificationJob::class, function ($job) use ($leaveApprove) {
            return $job->type === 'leave_approved' && $job->attendanceId === $leaveApprove->id;
        });

        Queue::assertPushed(SendWhatsAppNotificationJob::class, function ($job) use ($leaveReject) {
            return $job->type === 'leave_rejected' && $job->attendanceId === $leaveReject->id;
        });

        // Eksekusi job langsung untuk memverifikasi pencatatan log
        $waService = app(WhatsAppNotificationService::class);
        (new SendWhatsAppNotificationJob('leave_approved', $context['student']->id, $leaveApprove->id))->handle($waService);
        (new SendWhatsAppNotificationJob('leave_rejected', $context['student']->id, $leaveReject->id))->handle($waService);

        $this->assertDatabaseHas('whatsapp_logs', [
            'student_id' => $context['student']->id,
            'type' => 'leave_approved',
            'status' => 'simulated',
        ]);
        $this->assertDatabaseHas('whatsapp_logs', [
            'student_id' => $context['student']->id,
            'type' => 'leave_rejected',
            'status' => 'simulated',
        ]);
    }

    public function test_admin_can_view_filter_and_retry_whatsapp_logs(): void
    {
        $context = $this->setupContext();

        $failedLog = WhatsAppLog::create([
            'student_id' => $context['student']->id,
            'parent_id' => $context['parent']->id,
            'type' => 'clock_in',
            'recipient_name' => $context['parent']->name,
            'recipient_phone' => '6281298765432',
            'message' => 'Ananda Siti Rahma hadir tepat waktu.',
            'provider' => 'fonnte',
            'status' => 'failed',
            'error_message' => 'Timeout',
        ]);

        $this->actingAs($context['admin'])
            ->get(route('admin.whatsapp-logs.index', ['status' => 'failed', 'search' => 'Siti']))
            ->assertOk()
            ->assertSee('Siti Rahma')
            ->assertSee('6281298765432')
            ->assertSee('Kirim Ulang');

        // Retry in log mode
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'log']);
        $this->actingAs($context['admin'])
            ->post(route('admin.whatsapp-logs.retry', $failedLog))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('whatsapp_logs', [
            'student_id' => $context['student']->id,
            'type' => 'clock_in',
            'status' => 'simulated',
        ]);
    }

    public function test_whatsapp_logs_endpoints_enforce_admin_authorization(): void
    {
        $context = $this->setupContext();

        $log = WhatsAppLog::create([
            'type' => 'test',
            'recipient_phone' => '6281298765432',
            'message' => 'Test',
            'provider' => 'log',
            'status' => 'failed',
        ]);

        // Guest redirected to login
        $this->get(route('admin.whatsapp-logs.index'))->assertRedirect(route('login'));

        // Non-admin (teacher & parent) forbidden (403)
        $this->actingAs($context['teacherUser'])
            ->get(route('admin.whatsapp-logs.index'))
            ->assertForbidden();

        $this->actingAs($context['parentUser'])
            ->post(route('admin.whatsapp-logs.retry', $log))
            ->assertForbidden();

        $this->actingAs($context['parentUser'])
            ->post(route('admin.whatsapp-logs.send-daily-now'))
            ->assertForbidden();
    }
}
