<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class BroadcastAnnouncementWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public int $announcementId
    ) {}

    public function handle(WhatsAppNotificationService $waService): void
    {
        $announcement = Announcement::find($this->announcementId);
        if (!$announcement) {
            Log::warning("[BroadcastAnnouncementWhatsAppJob] Pengumuman ID {$this->announcementId} tidak ditemukan.");
            return;
        }

        $result = $waService->dispatchSafeAnnouncementBroadcast($announcement);
        Log::info("[BroadcastAnnouncementWhatsAppJob] Pengumuman '{$announcement->title}' dijadwalkan bertahap.", $result);
    }
}
