<?php

namespace App\Services\Notification;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Student;
use App\Models\WhatsAppLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppNotificationService
{
    /**
     * Normalisasi nomor telepon ke format internasional (misal: 628123456789)
     */
    public function normalizePhoneNumber(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        // Hapus karakter selain digit
        $cleaned = preg_replace('/[^0-9]/', '', $phone);
        if (empty($cleaned)) {
            return null;
        }

        // Ubah 08xxx menjadi 628xxx
        if (str_starts_with($cleaned, '0')) {
            $cleaned = '62' . substr($cleaned, 1);
        } elseif (str_starts_with($cleaned, '8')) {
            $cleaned = '62' . $cleaned;
        }

        return $cleaned;
    }

    /**
     * Memeriksa apakah nomor telepon sesuai format nomor WhatsApp seluler Indonesia yang valid (628xxxxxxxxx).
     */
    public function isValidWhatsAppPhone(?string $phone): bool
    {
        $normalized = $this->normalizePhoneNumber($phone);
        if (!$normalized) {
            return false;
        }

        return (bool) preg_match('/^628[1-9][0-9]{7,11}$/', $normalized);
    }

    /**
     * Mengambil konfigurasi WhatsApp Gateway dari database settings
     */
    public function getConfig(): array
    {
        $settings = Setting::pluck('value', 'key');

        return [
            'provider' => $settings->get('wa_gateway_provider', 'log'), // fonnte, wablas, generic, log
            'token' => $settings->get('wa_gateway_token', env('WA_GATEWAY_TOKEN', '')),
            'url' => $settings->get('wa_gateway_url', env('WA_GATEWAY_URL', '')),
            'notify_clock_in' => $settings->get('wa_notify_clock_in', 'off') === 'on',
            'notify_clock_out' => $settings->get('wa_notify_clock_out', 'off') === 'on',
            'notify_absent' => $settings->get('wa_notify_absent', 'off') === 'on',
            'notify_daily_summary' => $settings->get('wa_notify_daily_summary', 'off') === 'on',
            'notify_leave' => $settings->get('wa_notify_leave', 'off') === 'on',
            'broadcast_delay_min' => max(2, (int) $settings->get('wa_broadcast_delay_min', 5)),
            'broadcast_delay_max' => max(2, (int) $settings->get('wa_broadcast_delay_max', 12)),
            'broadcast_batch_size' => max(5, (int) $settings->get('wa_broadcast_batch_size', 30)),
            'broadcast_batch_cooldown' => max(10, (int) $settings->get('wa_broadcast_batch_cooldown', 60)),
        ];
    }

    /**
     * Catat riwayat pengiriman WhatsApp ke database secara aman.
     */
    protected function recordLog(array $data): void
    {
        try {
            WhatsAppLog::create($data);
        } catch (\Throwable $e) {
            Log::warning('[WhatsAppLog] Gagal menyimpan log ke database: ' . $e->getMessage());
        }
    }

    /**
     * Kirim notifikasi pesan teks ke nomor tujuan
     */
    public function sendMessage(string $phone, string $message, array $context = []): array
    {
        $type = $context['type'] ?? 'general';
        $studentId = $context['student_id'] ?? null;
        $parentId = $context['parent_id'] ?? null;
        $recipientName = $context['recipient_name'] ?? null;

        $normalizedPhone = $this->normalizePhoneNumber($phone);
        if (!$normalizedPhone || !$this->isValidWhatsAppPhone($phone)) {
            if (!empty(trim($phone))) {
                $this->recordLog([
                    'student_id' => $studentId,
                    'parent_id' => $parentId,
                    'type' => $type,
                    'recipient_name' => $recipientName,
                    'recipient_phone' => substr(trim($phone), 0, 30),
                    'message' => $message,
                    'provider' => 'log',
                    'status' => 'failed',
                    'error_message' => 'Nomor WhatsApp tidak valid atau bukan format seluler Indonesia (628...).',
                ]);
            }

            return [
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid atau kosong.',
            ];
        }

        $config = $this->getConfig();
        $provider = strtolower($config['provider'] ?? 'log');
        $token = $config['token'] ?? '';
        $customUrl = $config['url'] ?? '';

        // Mode Simulasi / Log (default jika provider 'log' atau token kosong)
        if ($provider === 'log' || (empty($token) && $provider !== 'generic')) {
            Log::info("[WhatsApp Gateway Simulasi] Ke: {$normalizedPhone} | Pesan: {$message}");
            $this->recordLog([
                'student_id' => $studentId,
                'parent_id' => $parentId,
                'type' => $type,
                'recipient_name' => $recipientName,
                'recipient_phone' => $normalizedPhone,
                'message' => $message,
                'provider' => 'log',
                'status' => 'simulated',
                'gateway_response' => 'Simulasi dicatat ke Laravel log.',
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'provider' => 'log',
                'message' => "Pesan disimulasikan dan dicatat ke log (Provider: {$provider}).",
                'target' => $normalizedPhone,
            ];
        }

        try {
            $result = null;

            if ($provider === 'fonnte') {
                $endpoint = !empty($customUrl) ? $customUrl : 'https://api.fonnte.com/send';
                $response = Http::timeout(8)
                    ->withHeaders(['Authorization' => $token])
                    ->post($endpoint, [
                        'target' => $normalizedPhone,
                        'message' => $message,
                    ]);

                $isOk = $response->successful();
                $result = [
                    'success' => $isOk,
                    'provider' => 'fonnte',
                    'status_code' => $response->status(),
                    'response' => $response->json() ?? $response->body(),
                ];
            } elseif ($provider === 'wablas') {
                $endpoint = !empty($customUrl) ? $customUrl : 'https://phone.wablas.com/api/send-message';
                $response = Http::timeout(8)
                    ->withHeaders(['Authorization' => $token])
                    ->post($endpoint, [
                        'phone' => $normalizedPhone,
                        'message' => $message,
                    ]);

                $isOk = $response->successful();
                $result = [
                    'success' => $isOk,
                    'provider' => 'wablas',
                    'status_code' => $response->status(),
                    'response' => $response->json() ?? $response->body(),
                ];
            } elseif ($provider === 'generic') {
                if (empty($customUrl)) {
                    $this->recordLog([
                        'student_id' => $studentId,
                        'parent_id' => $parentId,
                        'type' => $type,
                        'recipient_name' => $recipientName,
                        'recipient_phone' => $normalizedPhone,
                        'message' => $message,
                        'provider' => 'generic',
                        'status' => 'failed',
                        'error_message' => 'URL Endpoint Webhook Generic belum dikonfigurasi.',
                    ]);

                    return [
                        'success' => false,
                        'message' => 'URL Endpoint Webhook Generic belum dikonfigurasi.',
                    ];
                }

                $request = Http::timeout(8);
                if (!empty($token)) {
                    $request = $request->withToken($token);
                }

                $response = $request->post($customUrl, [
                    'phone' => $normalizedPhone,
                    'message' => $message,
                    'timestamp' => now()->toISOString(),
                ]);

                $isOk = $response->successful();
                $result = [
                    'success' => $isOk,
                    'provider' => 'generic',
                    'status_code' => $response->status(),
                    'response' => $response->json() ?? $response->body(),
                ];
            } else {
                $this->recordLog([
                    'student_id' => $studentId,
                    'parent_id' => $parentId,
                    'type' => $type,
                    'recipient_name' => $recipientName,
                    'recipient_phone' => $normalizedPhone,
                    'message' => $message,
                    'provider' => $provider,
                    'status' => 'failed',
                    'error_message' => "Provider WhatsApp '{$provider}' tidak didukung.",
                ]);

                return [
                    'success' => false,
                    'message' => "Provider WhatsApp '{$provider}' tidak didukung.",
                ];
            }

            $encodedResponse = is_string($result['response'])
                ? $result['response']
                : json_encode($result['response'], JSON_UNESCAPED_UNICODE);

            $this->recordLog([
                'student_id' => $studentId,
                'parent_id' => $parentId,
                'type' => $type,
                'recipient_name' => $recipientName,
                'recipient_phone' => $normalizedPhone,
                'message' => $message,
                'provider' => $provider,
                'status' => $result['success'] ? 'sent' : 'failed',
                'http_status' => $result['status_code'] ?? null,
                'gateway_response' => $encodedResponse ? mb_substr($encodedResponse, 0, 2000) : null,
                'error_message' => $result['success'] ? null : "HTTP {$result['status_code']}",
                'sent_at' => $result['success'] ? now() : null,
            ]);

            return $result;
        } catch (\Exception $e) {
            Log::error("[WhatsApp Gateway Error] Gagal mengirim pesan ke {$normalizedPhone}: " . $e->getMessage());
            $this->recordLog([
                'student_id' => $studentId,
                'parent_id' => $parentId,
                'type' => $type,
                'recipient_name' => $recipientName,
                'recipient_phone' => $normalizedPhone,
                'message' => $message,
                'provider' => $provider,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Gagal menghubungi WhatsApp Gateway: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim notifikasi WhatsApp ke seluruh wali murid yang terhubung dengan siswa
     */
    public function sendToStudentParents(Student $student, string $message, string $type = 'general'): array
    {
        $student->loadMissing('parents');
        $results = [];

        foreach ($student->parents as $parent) {
            if (!empty($parent->phone_number)) {
                $res = $this->sendMessage($parent->phone_number, $message, [
                    'student_id' => $student->id,
                    'parent_id' => $parent->id,
                    'recipient_name' => $parent->name,
                    'type' => $type,
                ]);
                $results[] = [
                    'parent_id' => $parent->id,
                    'parent_name' => $parent->name,
                    'phone' => $parent->phone_number,
                    'result' => $res,
                ];
            }
        }

        return $results;
    }

    /**
     * Format & kirim notifikasi absensi masuk
     */
    public function sendClockInNotification(Student $student, Attendance $attendance): array
    {
        $config = $this->getConfig();
        if (!$config['notify_clock_in']) {
            return ['status' => 'skipped', 'reason' => 'Notifikasi WA absen masuk dinonaktifkan.'];
        }

        $time = $attendance->attendance_time ? Carbon::parse($attendance->attendance_time)->format('H:i') : now()->format('H:i');
        $statusLabel = $attendance->status === 'terlambat' ? 'Terlambat' : 'Tepat Waktu';
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';

        $message = "📢 *Informasi Kehadiran Siswa - {$schoolName}*\n\n" .
            "Yth. Orang Tua / Wali Murid,\n" .
            "Diberitahukan bahwa ananda:\n" .
            "• *Nama:* {$student->name}\n" .
            "• *NIS:* {$student->nis}\n" .
            "• *Waktu Masuk:* {$time} WITA\n" .
            "• *Status:* {$statusLabel}\n\n" .
            "Telah hadir dan melakukan presensi di sekolah hari ini. Terima kasih.";

        return $this->sendToStudentParents($student, $message, 'clock_in');
    }

    /**
     * Format & kirim notifikasi absensi pulang
     */
    public function sendClockOutNotification(Student $student, Attendance $attendance): array
    {
        $config = $this->getConfig();
        if (!$config['notify_clock_out']) {
            return ['status' => 'skipped', 'reason' => 'Notifikasi WA absen pulang dinonaktifkan.'];
        }

        $time = $attendance->checkout_time ? Carbon::parse($attendance->checkout_time)->format('H:i') : now()->format('H:i');
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';

        $message = "🏠 *Informasi Kepulangan Siswa - {$schoolName}*\n\n" .
            "Yth. Orang Tua / Wali Murid,\n" .
            "Diberitahukan bahwa ananda:\n" .
            "• *Nama:* {$student->name}\n" .
            "• *NIS:* {$student->nis}\n" .
            "• *Waktu Pulang:* {$time} WITA\n\n" .
            "Telah selesai mengikuti kegiatan belajar dan melakukan presensi pulang sekolah. Terima kasih.";

        return $this->sendToStudentParents($student, $message, 'clock_out');
    }

    /**
     * Format & kirim notifikasi siswa tidak hadir / alpa
     */
    public function sendAbsentNotification(Student $student, ?Carbon $date = null): array
    {
        $config = $this->getConfig();
        if (!$config['notify_absent']) {
            return ['status' => 'skipped', 'reason' => 'Notifikasi WA siswa alpa dinonaktifkan.'];
        }

        $dateFormatted = ($date ?? now())->translatedFormat('l, d F Y');
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';

        $message = "⚠️ *Pemberitahuan Ketidakhadiran - {$schoolName}*\n\n" .
            "Yth. Orang Tua / Wali Murid,\n" .
            "Kami menginformasikan bahwa hingga saat ini:\n" .
            "• *Nama:* {$student->name}\n" .
            "• *NIS:* {$student->nis}\n" .
            "• *Tanggal:* {$dateFormatted}\n\n" .
            "*Belum tercatat kehadirannya* di sekolah tanpa surat keterangan (Alpa).\n\n" .
            "Mohon segera mengonfirmasi status kehadiran ananda kepada wali kelas atau melalui aplikasi SIASEK. Terima kasih.";

        return $this->sendToStudentParents($student, $message, 'absent');
    }

    /**
     * Format & kirim notifikasi rekap absensi harian siswa (pukul 09:00)
     */
    public function sendDailyAttendanceSummaryNotification(Student $student, ?Attendance $attendance = null, ?Carbon $date = null): array
    {
        $config = $this->getConfig();
        if (!$config['notify_daily_summary']) {
            return ['status' => 'skipped', 'reason' => 'Notifikasi WA rekap absensi harian dinonaktifkan.'];
        }

        $targetDate = $date ?? now();
        $dateFormatted = $targetDate->translatedFormat('l, d F Y');
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';
        $student->loadMissing(['parents', 'schoolClass']);
        $className = $student->schoolClass?->name ?? '-';

        $statusText = 'Belum Tercatat Hadir (Alpa)';
        $timeLine = '';

        if ($attendance) {
            $status = strtolower((string) $attendance->status);
            $timeFormatted = $attendance->attendance_time
                ? Carbon::parse($attendance->attendance_time)->format('H:i')
                : null;

            switch ($status) {
                case 'tepat_waktu':
                case 'hadir':
                    $statusText = 'Hadir (Tepat Waktu)';
                    if ($timeFormatted) {
                        $timeLine = "• *Waktu Masuk:* {$timeFormatted} WITA\n";
                    }
                    break;
                case 'terlambat':
                    $statusText = 'Hadir (Terlambat)';
                    if ($timeFormatted) {
                        $timeLine = "• *Waktu Masuk:* {$timeFormatted} WITA\n";
                    }
                    break;
                case 'izin':
                    $statusText = 'Izin';
                    break;
                case 'sakit':
                    $statusText = 'Sakit';
                    break;
                case 'alpa':
                default:
                    $statusText = 'Tidak Hadir (Alpa)';
                    break;
            }
        } else {
            $approvedLeave = LeaveRequest::where('student_id', $student->id)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $targetDate)
                ->whereDate('end_date', '>=', $targetDate)
                ->first();

            if ($approvedLeave) {
                $statusText = $approvedLeave->type === 'sakit' ? 'Sakit (Disetujui)' : 'Izin (Disetujui)';
            }
        }

        $message = "📋 *Laporan Absensi Harian Siswa - {$schoolName}*\n\n" .
            "Yth. Orang Tua / Wali Murid,\n" .
            "Berikut informasi status kehadiran ananda pada hari ini:\n" .
            "• *Nama:* {$student->name}\n" .
            "• *NIS:* {$student->nis}\n" .
            "• *Kelas:* {$className}\n" .
            "• *Tanggal:* {$dateFormatted}\n" .
            "• *Status:* {$statusText}\n" .
            $timeLine .
            "\nTerima kasih atas perhatian dan kerja sama Bapak/Ibu.";

        return $this->sendToStudentParents($student, $message, 'daily_summary');
    }

    /**
     * Format & kirim notifikasi status pengajuan izin/sakit ke orang tua
     */
    public function sendLeaveStatusNotification(Student $student, LeaveRequest $leaveRequest, string $decision): array
    {
        $config = $this->getConfig();
        if (!$config['notify_leave']) {
            return ['status' => 'skipped', 'reason' => 'Notifikasi WA status izin/sakit dinonaktifkan.'];
        }

        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';
        $leaveTypeLabel = $leaveRequest->type === 'sakit' ? 'Sakit' : 'Izin';
        $startFormatted = Carbon::parse($leaveRequest->start_date)->translatedFormat('d M Y');
        $endFormatted = Carbon::parse($leaveRequest->end_date)->translatedFormat('d M Y');
        $dateRange = $startFormatted === $endFormatted ? $startFormatted : "{$startFormatted} - {$endFormatted}";

        if ($decision === 'approved') {
            $message = "✅ *Pengajuan {$leaveTypeLabel} Disetujui - {$schoolName}*\n\n" .
                "Yth. Orang Tua / Wali Murid,\n" .
                "Pengajuan {$leaveTypeLabel} untuk ananda:\n" .
                "• *Nama:* {$student->name}\n" .
                "• *NIS:* {$student->nis}\n" .
                "• *Tanggal:* {$dateRange}\n\n" .
                "Telah *DISETUJUI* dan disinkronkan ke data presensi sekolah. Terima kasih.";
            $type = 'leave_approved';
        } else {
            $reason = $leaveRequest->rejection_reason ?: 'Tidak memenuhi ketentuan.';
            $message = "❌ *Pengajuan {$leaveTypeLabel} Ditolak - {$schoolName}*\n\n" .
                "Yth. Orang Tua / Wali Murid,\n" .
                "Pengajuan {$leaveTypeLabel} untuk ananda:\n" .
                "• *Nama:* {$student->name}\n" .
                "• *NIS:* {$student->nis}\n" .
                "• *Tanggal:* {$dateRange}\n" .
                "• *Alasan Penolakan:* {$reason}\n\n" .
                "Silakan hubungi wali kelas atau tata usaha untuk informasi lebih lanjut. Terima kasih.";
            $type = 'leave_rejected';
        }

        return $this->sendToStudentParents($student, $message, $type);
    }

    /**
     * Menguji koneksi WhatsApp Gateway dengan nomor tujuan tes
     */
    public function testConnection(string $targetPhone): array
    {
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'SIASEK';
        $testMessage = "✅ *Uji Coba WhatsApp Gateway SIASEK*\n\n" .
            "Pesan ini adalah uji coba koneksi gateway WhatsApp dari sistem *{$schoolName}*.\n" .
            "Waktu Uji: " . now()->format('d/m/Y H:i:s') . "\n" .
            "Status: Koneksi Berhasil!";

        return $this->sendMessage($targetPhone, $testMessage, ['type' => 'test']);
    }

    /**
     * Format isi pesan broadcast pengumuman sekolah.
     */
    public function formatAnnouncementMessage(Announcement $announcement): string
    {
        $schoolName = Setting::where('key', 'school_name')->value('value') ?? 'Sekolah';
        $decodedText = html_entity_decode(strip_tags((string) $announcement->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainContent = trim(preg_replace("/\n{3,}/", "\n\n", $decodedText));

        return "📢 *Pengumuman Sekolah - {$schoolName}*\n\n" .
            "*{$announcement->title}*\n\n" .
            "{$plainContent}\n\n" .
            "_Informasi resmi dari {$schoolName}._";
    }

    /**
     * Mengumpulkan daftar penerima orang tua yang valid dan terdeduplikasi.
     *
     * @return array{recipients: array<int, array{parent_id: int, name: string, phone: string}>, skipped_invalid: int}
     */
    public function collectValidBroadcastRecipients(): array
    {
        $parents = \App\Models\ParentModel::query()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->orderBy('id')
            ->get();

        $recipients = [];
        $skippedInvalid = 0;
        $seenPhones = [];

        foreach ($parents as $parent) {
            if (!$this->isValidWhatsAppPhone($parent->phone_number)) {
                $skippedInvalid++;
                continue;
            }

            $normalized = $this->normalizePhoneNumber($parent->phone_number);
            if (isset($seenPhones[$normalized])) {
                continue;
            }
            $seenPhones[$normalized] = true;

            $recipients[] = [
                'parent_id' => $parent->id,
                'name' => $parent->name,
                'phone' => $normalized,
            ];
        }

        return [
            'recipients' => $recipients,
            'skipped_invalid' => $skippedInvalid,
        ];
    }

    /**
     * Menjadwalkan broadcast pengumuman secara bertahap per penerima dengan jeda acak & cooldown batch (anti-ban).
     */
    public function dispatchSafeAnnouncementBroadcast(Announcement $announcement): array
    {
        $config = $this->getConfig();
        $delayMin = $config['broadcast_delay_min'];
        $delayMax = max($delayMin, $config['broadcast_delay_max']);
        $batchSize = $config['broadcast_batch_size'];
        $batchCooldown = $config['broadcast_batch_cooldown'];

        $message = $this->formatAnnouncementMessage($announcement);
        $collected = $this->collectValidBroadcastRecipients();
        $recipients = $collected['recipients'];

        $cumulativeDelay = 0;
        $scheduledCount = 0;

        foreach ($recipients as $index => $recipient) {
            if ($index > 0) {
                $cumulativeDelay += random_int($delayMin, $delayMax);
                if ($index % $batchSize === 0) {
                    $cumulativeDelay += $batchCooldown;
                }
            }

            $job = \App\Jobs\SendAnnouncementRecipientWhatsAppJob::dispatch(
                $announcement->id,
                $recipient['parent_id'],
                $recipient['name'],
                $recipient['phone'],
                $message
            );

            if ($cumulativeDelay > 0) {
                $job->delay(now()->addSeconds($cumulativeDelay));
            }

            $scheduledCount++;
        }

        return [
            'scheduled' => $scheduledCount,
            'skipped_invalid' => $collected['skipped_invalid'],
            'estimated_duration_seconds' => $cumulativeDelay,
        ];
    }

    /**
     * Mengirim broadcast pengumuman sekolah ke seluruh orang tua yang memiliki nomor WhatsApp valid.
     */
    public function sendAnnouncementBroadcast(Announcement $announcement): array
    {
        $message = $this->formatAnnouncementMessage($announcement);
        $collected = $this->collectValidBroadcastRecipients();

        $sentCount = 0;
        $failedCount = 0;

        foreach ($collected['recipients'] as $recipient) {
            $res = $this->sendMessage($recipient['phone'], $message, [
                'parent_id' => $recipient['parent_id'],
                'recipient_name' => $recipient['name'],
                'type' => 'announcement',
            ]);

            if (!empty($res['success'])) {
                $sentCount++;
            } else {
                $failedCount++;
            }
        }

        return [
            'sent' => $sentCount,
            'failed' => $failedCount,
            'skipped_invalid' => $collected['skipped_invalid'],
        ];
    }
}
