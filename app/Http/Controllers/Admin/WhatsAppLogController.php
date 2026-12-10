<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\WhatsAppLog;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class WhatsAppLogController extends Controller
{
    /**
     * Menampilkan daftar riwayat & monitoring pengiriman notifikasi WhatsApp ke orang tua.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'status' => 'nullable|in:sent,simulated,failed',
            'type' => 'nullable|in:clock_in,clock_out,absent,daily_summary,leave_approved,leave_rejected,test,general',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|in:15,25,50,100',
        ]);

        $query = WhatsAppLog::with(['student.schoolClass', 'parent'])
            ->latest('id');

        if (!empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }
        if (!empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (!empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }
        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->where('recipient_phone', 'like', "%{$search}%")
                    ->orWhere('recipient_name', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = (int) ($validated['per_page'] ?? 25);
        $logs = $query->paginate($perPage)->withQueryString();

        $today = now()->toDateString();
        $summary = [
            'today_total' => WhatsAppLog::whereDate('created_at', $today)->count(),
            'today_sent' => WhatsAppLog::whereDate('created_at', $today)->where('status', 'sent')->count(),
            'today_simulated' => WhatsAppLog::whereDate('created_at', $today)->where('status', 'simulated')->count(),
            'today_failed' => WhatsAppLog::whereDate('created_at', $today)->where('status', 'failed')->count(),
        ];

        $dailySummaryEnabled = Setting::where('key', 'wa_notify_daily_summary')->value('value') === 'on';

        return view('admin.whatsapp-logs.index', [
            'logs' => $logs,
            'summary' => $summary,
            'filters' => $validated,
            'dailySummaryEnabled' => $dailySummaryEnabled,
        ]);
    }

    /**
     * Mengirim ulang pesan WhatsApp yang gagal.
     */
    public function retry(WhatsAppLog $whatsappLog, WhatsAppNotificationService $waService)
    {
        $result = $waService->sendMessage(
            $whatsappLog->recipient_phone,
            $whatsappLog->message,
            [
                'student_id' => $whatsappLog->student_id,
                'parent_id' => $whatsappLog->parent_id,
                'recipient_name' => $whatsappLog->recipient_name,
                'type' => $whatsappLog->type,
            ]
        );

        if (!empty($result['success'])) {
            return redirect()->back()->with('success', "Pengiriman ulang ke {$whatsappLog->recipient_phone} berhasil diproses.");
        }

        return redirect()->back()->with('error', 'Pengiriman ulang gagal: ' . ($result['message'] ?? 'Terjadi kesalahan pada gateway.'));
    }

    /**
     * Memicu pengiriman rekap absensi harian WhatsApp secara manual.
     */
    public function sendDailyNow()
    {
        $isEnabled = Setting::where('key', 'wa_notify_daily_summary')->value('value') === 'on';
        if (!$isEnabled) {
            return redirect()->back()->with('error', 'Aktifkan terlebih dahulu pemicu "Laporan Absensi Harian Orang Tua" di Pengaturan WhatsApp.');
        }

        Artisan::call('attendance:send-daily-whatsapp', ['--force' => true]);
        $output = trim(Artisan::output());

        return redirect()->back()->with('success', $output ?: 'Notifikasi WhatsApp rekap harian berhasil dijadwalkan.');
    }
}
