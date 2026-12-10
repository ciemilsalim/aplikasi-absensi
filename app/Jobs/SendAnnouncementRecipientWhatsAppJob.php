<?php

namespace App\Jobs;

use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendAnnouncementRecipientWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * Jeda antar percobaan ulang jika gateway gagal sementara (detik).
     *
     * @var array<int, int>
     */
    public array $backoff = [15, 45, 90];

    public function __construct(
        public int $announcementId,
        public int $parentId,
        public string $recipientName,
        public string $normalizedPhone,
        public string $message
    ) {}

    public function handle(WhatsAppNotificationService $waService): void
    {
        $idempotencyKey = "wa_announcement_sent:{$this->announcementId}:{$this->normalizedPhone}";

        if (!Cache::add($idempotencyKey, true, now()->addHours(24))) {
            Log::info("[SendAnnouncementRecipientWhatsAppJob] Duplikat dicegah untuk pengumuman #{$this->announcementId} ke {$this->normalizedPhone}.");
            return;
        }

        $result = $waService->sendMessage($this->normalizedPhone, $this->message, [
            'parent_id' => $this->parentId,
            'recipient_name' => $this->recipientName,
            'type' => 'announcement',
        ]);

        if (empty($result['success'])) {
            Cache::forget($idempotencyKey);
            Log::warning("[SendAnnouncementRecipientWhatsAppJob] Gagal mengirim pengumuman #{$this->announcementId} ke {$this->normalizedPhone}.");
        }
    }
}
