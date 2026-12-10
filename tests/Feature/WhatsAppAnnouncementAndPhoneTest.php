<?php

namespace Tests\Feature;

use App\Jobs\BroadcastAnnouncementWhatsAppJob;
use App\Models\Announcement;
use App\Models\ParentModel;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppAnnouncementAndPhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_phone_validator_accepts_valid_and_rejects_invalid_numbers(): void
    {
        $service = app(WhatsAppNotificationService::class);

        $this->assertTrue($service->isValidWhatsAppPhone('081234567890'));
        $this->assertTrue($service->isValidWhatsAppPhone('6281234567890'));
        $this->assertTrue($service->isValidWhatsAppPhone('+62 812-3456-7890'));

        $this->assertFalse($service->isValidWhatsAppPhone(''));
        $this->assertFalse($service->isValidWhatsAppPhone(null));
        $this->assertFalse($service->isValidWhatsAppPhone('12345'));
        $this->assertFalse($service->isValidWhatsAppPhone('00000000000'));
        $this->assertFalse($service->isValidWhatsAppPhone('0215551234'));
        $this->assertFalse($service->isValidWhatsAppPhone('08123'));
    }

    public function test_admin_can_broadcast_published_announcement_to_valid_parent_phones_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'log']);

        $p1User = User::factory()->create(['role' => 'parent']);
        $p1 = ParentModel::create([
            'user_id' => $p1User->id,
            'name' => 'Ortu Valid 1',
            'phone_number' => '081234567890',
            'is_onboarding_completed' => true,
        ]);

        $p2User = User::factory()->create(['role' => 'parent']);
        $p2 = ParentModel::create([
            'user_id' => $p2User->id,
            'name' => 'Ortu Duplikat HP',
            'phone_number' => '6281234567890', // Sama dengan p1 setelah normalisasi
            'is_onboarding_completed' => true,
        ]);

        $p3User = User::factory()->create(['role' => 'parent']);
        $p3 = ParentModel::create([
            'user_id' => $p3User->id,
            'name' => 'Ortu Tidak Valid',
            'phone_number' => '12345',
            'is_onboarding_completed' => true,
        ]);

        Queue::fake();

        // Store announcement with broadcast_whatsapp = 1
        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Libur Awal Semester',
                'content' => 'Sekolah diliburkan besok.',
                'publish_now' => '1',
                'broadcast_whatsapp' => '1',
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $announcement = Announcement::where('title', 'Libur Awal Semester')->firstOrFail();

        Queue::assertPushed(BroadcastAnnouncementWhatsAppJob::class, function ($job) use ($announcement) {
            return $job->announcementId === $announcement->id;
        });

        // Jalankan job secara langsung untuk verifikasi deduplikasi & log
        (new BroadcastAnnouncementWhatsAppJob($announcement->id))->handle(app(WhatsAppNotificationService::class));

        $this->assertDatabaseCount('whatsapp_logs', 1);
        $this->assertDatabaseHas('whatsapp_logs', [
            'parent_id' => $p1->id,
            'type' => 'announcement',
            'recipient_phone' => '6281234567890',
            'status' => 'simulated',
        ]);

        // Draft announcement tidak boleh dibroadcast
        $draft = Announcement::create([
            'user_id' => $admin->id,
            'title' => 'Draft Pengumuman',
            'content' => 'Belum terbit.',
            'published_at' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.announcements.broadcast-whatsapp', $draft))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_parent_dashboard_detects_invalid_phone_and_allows_self_service_update(): void
    {
        $parentUser = User::factory()->create(['role' => 'parent']);
        $parent = ParentModel::create([
            'user_id' => $parentUser->id,
            'name' => 'Bapak Budi',
            'phone_number' => '0812', // Tidak valid
            'is_onboarding_completed' => true,
        ]);

        // Dashboard menampilkan peringatan nomor tidak valid
        $this->actingAs($parentUser)
            ->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('Nomor WhatsApp Anda Belum Aktif / Format Tidak Valid', false)
            ->assertSee('Simpan Nomor WhatsApp');

        // Submit nomor tidak valid ditolak
        $this->actingAs($parentUser)
            ->patch(route('parent.whatsapp-phone.update'), [
                'phone_number' => '12345',
            ])
            ->assertSessionHasErrors('phone_number');

        // Submit nomor valid berhasil dan dinormalisasi ke 628...
        $this->actingAs($parentUser)
            ->patch(route('parent.whatsapp-phone.update'), [
                'phone_number' => '081234567891',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('6281234567891', $parent->fresh()->phone_number);

        // Setelah valid, banner peringatan hilang
        $this->actingAs($parentUser)
            ->get(route('parent.dashboard'))
            ->assertOk()
            ->assertDontSee('Nomor WhatsApp Anda Belum Aktif / Format Tidak Valid', false);
    }

    public function test_admin_can_import_parent_whatsapp_phones_from_csv_and_non_admin_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $u1 = User::factory()->create(['role' => 'parent', 'email' => 'ortu1@example.com']);
        $p1 = ParentModel::create([
            'user_id' => $u1->id,
            'name' => 'Ibu Ani',
            'phone_number' => '',
            'is_onboarding_completed' => true,
        ]);

        $csvContent = "email,nomor_hp\nortu1@example.com,081355556666\ntidakada@example.com,081377778888\nortu1@example.com,123\n";
        $file = UploadedFile::fake()->createWithContent('phones.csv', $csvContent);

        // Non-admin ditolak
        $this->actingAs($teacher)
            ->get(route('admin.whatsapp-logs.import-phones.form'))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->post(route('admin.whatsapp-logs.import-phones'), ['file' => $file])
            ->assertForbidden();

        // Admin berhasil import
        $this->actingAs($admin)
            ->get(route('admin.whatsapp-logs.import-phones.form'))
            ->assertOk()
            ->assertSee('Ibu Ani');

        $this->actingAs($admin)
            ->post(route('admin.whatsapp-logs.import-phones'), ['file' => $file])
            ->assertRedirect(route('admin.whatsapp-logs.import-phones.form'))
            ->assertSessionHas('success');

        $this->assertEquals('6281355556666', $p1->fresh()->phone_number);
    }

    public function test_duplicate_phone_number_is_rejected_gracefully_in_self_update_and_excel_import(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $u1 = User::factory()->create(['role' => 'parent', 'email' => 'ortu_a@example.com']);
        ParentModel::create([
            'user_id' => $u1->id,
            'name' => 'Ortu A',
            'phone_number' => '6281200001111',
            'is_onboarding_completed' => true,
        ]);

        $u2 = User::factory()->create(['role' => 'parent', 'email' => 'ortu_b@example.com']);
        $p2 = ParentModel::create([
            'user_id' => $u2->id,
            'name' => 'Ortu B',
            'phone_number' => '',
            'is_onboarding_completed' => true,
        ]);

        // 1. Self-update oleh Ortu B memakai nomor Ortu A harus gagal validasi (bukan 500 QueryException)
        $this->actingAs($u2)
            ->patch(route('parent.whatsapp-phone.update'), [
                'phone_number' => '081200001111',
            ])
            ->assertSessionHasErrors('phone_number');

        $this->assertEquals('', $p2->fresh()->phone_number);

        // 2. Import CSV dengan nomor duplikat Ortu A untuk Ortu B dilewati dengan aman
        $csvContent = "email,nomor_hp\nortu_b@example.com,081200001111\n";
        $file = UploadedFile::fake()->createWithContent('dup.csv', $csvContent);

        $this->actingAs($admin)
            ->post(route('admin.whatsapp-logs.import-phones'), ['file' => $file])
            ->assertRedirect(route('admin.whatsapp-logs.import-phones.form'))
            ->assertSessionHas('success')
            ->assertSessionHas('import_row_errors');

        $this->assertEquals('', $p2->fresh()->phone_number);

        // 3. sendMessage menolak nomor invalid tanpa memanggil gateway eksternal
        Setting::updateOrCreate(['key' => 'wa_gateway_provider'], ['value' => 'fonnte']);
        Setting::updateOrCreate(['key' => 'wa_gateway_token'], ['value' => 'token-valid']);
        $res = app(WhatsAppNotificationService::class)->sendMessage('12345', 'Tes invalid');
        $this->assertFalse($res['success']);
        $this->assertDatabaseHas('whatsapp_logs', [
            'recipient_phone' => '12345',
            'status' => 'failed',
        ]);
    }
}
