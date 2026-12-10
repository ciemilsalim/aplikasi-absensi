<?php

namespace App\Imports;

use App\Models\ParentModel;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ParentPhoneImport implements ToCollection, WithHeadingRow
{
    public int $updatedCount = 0;

    public int $skippedCount = 0;

    /** @var array<int, string> */
    public array $rowErrors = [];

    public function __construct(
        protected WhatsAppNotificationService $waService
    ) {}

    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // +1 heading row, +1 0-index
            $rawPhone = (string) ($row['nomor_hp'] ?? $row['no_wa'] ?? $row['phone_number'] ?? '');
            $email = trim((string) ($row['email'] ?? ''));
            $nama = trim((string) ($row['nama'] ?? $row['nama_ortu'] ?? ''));
            $parentId = $row['parent_id'] ?? $row['id'] ?? null;

            if (empty(trim($rawPhone))) {
                $this->skippedCount++;
                $this->rowErrors[] = "Baris {$rowNumber}: Kolom nomor_hp kosong.";
                continue;
            }

            if (!$this->waService->isValidWhatsAppPhone($rawPhone)) {
                $this->skippedCount++;
                $this->rowErrors[] = "Baris {$rowNumber}: Format nomor HP '{$rawPhone}' tidak valid (gunakan 08... atau 628...).";
                continue;
            }

            $normalizedPhone = $this->waService->normalizePhoneNumber($rawPhone);
            $parent = null;

            if (!empty($parentId) && is_numeric($parentId)) {
                $parent = ParentModel::find((int) $parentId);
            }

            if (!$parent && !empty($email)) {
                $parent = ParentModel::whereHas('user', function ($q) use ($email) {
                    $q->where('email', $email);
                })->first();
            }

            if (!$parent && !empty($nama)) {
                $parent = ParentModel::whereRaw('LOWER(name) = ?', [mb_strtolower($nama)])->first();
            }

            if (!$parent) {
                $this->skippedCount++;
                $identifier = $email ?: ($nama ?: ($parentId ?: 'tanpa identitas'));
                $this->rowErrors[] = "Baris {$rowNumber}: Data orang tua ({$identifier}) tidak ditemukan.";
                continue;
            }

            $duplicateExists = ParentModel::where('id', '!=', $parent->id)
                ->where(function ($q) use ($normalizedPhone, $rawPhone) {
                    $q->where('phone_number', $normalizedPhone)
                        ->orWhere('phone_number', trim($rawPhone));
                })
                ->exists();

            if ($duplicateExists) {
                $this->skippedCount++;
                $this->rowErrors[] = "Baris {$rowNumber}: Nomor HP '{$normalizedPhone}' sudah digunakan oleh akun orang tua lain.";
                continue;
            }

            $parent->update(['phone_number' => $normalizedPhone]);
            $this->updatedCount++;
        }
    }
}
