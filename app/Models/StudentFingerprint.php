<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentFingerprint extends Model
{
    use HasFactory;

    public const FINGER_LABELS = [
        'jempol_kanan' => 'Jempol Kanan',
        'telunjuk_kanan' => 'Telunjuk Kanan',
        'tengah_kanan' => 'Jari Tengah Kanan',
        'manis_kanan' => 'Jari Manis Kanan',
        'kelingking_kanan' => 'Kelingking Kanan',
        'jempol_kiri' => 'Jempol Kiri',
        'telunjuk_kiri' => 'Telunjuk Kiri',
        'tengah_kiri' => 'Jari Tengah Kiri',
        'manis_kiri' => 'Jari Manis Kiri',
        'kelingking_kiri' => 'Kelingking Kiri',
    ];

    protected $fillable = [
        'student_id',
        'finger_label',
        'credential_id',
        'public_key',
        'fingerprint_code',
        'device_label',
        'registered_by',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function registeredBy()
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
