<?php

namespace App\Console\Commands;

use App\Jobs\SendWhatsAppNotificationJob;
use App\Models\Attendance;
use App\Models\Calendar;
use App\Models\Setting;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendDailyAttendanceWhatsApp extends Command
{
    protected $signature = 'attendance:send-daily-whatsapp {--force : Kirim ulang meskipun sudah dikirim hari ini atau pada hari libur}';

    protected $description = 'Kirim notifikasi rekap absensi harian siswa (pukul 09:00) ke masing-masing orang tua via WhatsApp.';

    public function handle(): int
    {
        $isDailyEnabled = Setting::where('key', 'wa_notify_daily_summary')->value('value') === 'on';
        if (!$isDailyEnabled) {
            $this->info('Notifikasi WhatsApp rekap absensi harian (wa_notify_daily_summary) sedang dinonaktifkan.');
            return 0;
        }

        $today = Carbon::today();
        $force = (bool) $this->option('force');

        if (!$force) {
            if ($today->isWeekend()) {
                $this->info('Hari ini akhir pekan (Sabtu/Minggu). Pengiriman notifikasi absensi harian dilewati.');
                return 0;
            }

            $holiday = Calendar::where(function ($q) {
                $q->where('is_holiday', true)->orWhere('is_self_study', true);
            })
                ->whereDate('start_date', '<=', $today)
                ->where(function ($query) use ($today) {
                    $query->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $today);
                })
                ->first();

            if ($holiday) {
                $this->info('Hari ini terdaftar sebagai: ' . $holiday->title . '. Pengiriman notifikasi absensi harian dilewati.');
                return 0;
            }
        }

        $activeStudents = Student::active()
            ->with(['parents', 'schoolClass'])
            ->get();

        if ($activeStudents->isEmpty()) {
            $this->info('Tidak ada siswa aktif yang ditemukan.');
            return 0;
        }

        $attendancesByStudent = Attendance::whereDate('attendance_time', $today)
            ->get()
            ->keyBy('student_id');

        $dispatchedCount = 0;
        $skippedNoPhone = 0;
        $skippedAlreadySent = 0;

        foreach ($activeStudents as $student) {
            $hasParentPhone = $student->parents->contains(function ($parent) {
                return !empty(trim((string) $parent->phone_number));
            });

            if (!$hasParentPhone) {
                $skippedNoPhone++;
                continue;
            }

            $cacheKey = "wa_daily_summary:{$today->toDateString()}:{$student->id}";
            if ($force) {
                Cache::put($cacheKey, true, $today->copy()->endOfDay());
            } elseif (!Cache::add($cacheKey, true, $today->copy()->endOfDay())) {
                $skippedAlreadySent++;
                continue;
            }

            $attendance = $attendancesByStudent->get($student->id);

            SendWhatsAppNotificationJob::dispatch(
                'daily_summary',
                $student->id,
                $attendance?->id,
                $today->toDateString()
            );

            $dispatchedCount++;
        }

        $this->info("Proses selesai: {$dispatchedCount} notifikasi WA absensi harian dijadwalkan (dilewati tanpa no HP: {$skippedNoPhone}, sudah dikirim: {$skippedAlreadySent}).");

        return 0;
    }
}
