<?php

namespace App\Http\Controllers;

use App\Models\ScanLog;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentFingerprint;
use App\Services\Attendance\DeviceDetectorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FingerprintAttendanceController extends Controller
{
    private const CHALLENGE_SESSION_KEY = 'fingerprint_webauthn_challenge';
    private const CHALLENGE_EXPIRY_SESSION_KEY = 'fingerprint_webauthn_challenge_expires_at';

    public function __construct(
        protected DeviceDetectorService $deviceDetector,
        protected AttendanceController $attendanceController
    ) {}

    /**
     * Daftar siswa aktif beserta sidik jari yang sudah terdaftar.
     */
    public function students(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        $query = Student::active()
            ->with(['schoolClass:id,name', 'fingerprints' => function ($q) {
                $q->orderByDesc('created_at');
            }])
            ->select('id', 'unique_id', 'nis', 'name', 'school_class_id', 'photo')
            ->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('nis', 'like', '%' . $search . '%');
            });
        }

        $students = $query->limit(200)->get()->map(function (Student $student) {
            return [
                'id' => $student->id,
                'unique_id' => $student->unique_id,
                'nis' => $student->nis,
                'name' => $student->name,
                'class_name' => $student->schoolClass?->name ?? '-',
                'photo_url' => $student->photo_url,
                'fingerprints' => $student->fingerprints->map(function (StudentFingerprint $fp) {
                    return [
                        'id' => $fp->id,
                        'finger_label' => $fp->finger_label,
                        'finger_label_text' => StudentFingerprint::FINGER_LABELS[$fp->finger_label] ?? $fp->finger_label,
                        'mode' => $fp->credential_id ? 'webauthn' : 'hardware_code',
                        'device_label' => $fp->device_label,
                        'last_used_at' => $fp->last_used_at?->toIso8601String(),
                    ];
                })->values(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'students' => $students,
            'finger_labels' => StudentFingerprint::FINGER_LABELS,
        ]);
    }

    /**
     * Mengembalikan daftar kode sidik jari USB reader yang terdaftar untuk auto-submit di kiosk.
     */
    public function codes()
    {
        $codes = StudentFingerprint::query()
            ->whereNotNull('fingerprint_code')
            ->pluck('fingerprint_code')
            ->values();

        return response()->json([
            'status' => 'success',
            'codes' => $codes,
        ]);
    }

    /**
     * Membuat challenge WebAuthn baru untuk registrasi atau pemindaian sidik jari.
     */
    public function challenge(Request $request)
    {
        $challengeBytes = random_bytes(32);
        $challenge = $this->base64UrlEncode($challengeBytes);

        $request->session()->put(self::CHALLENGE_SESSION_KEY, $challenge);
        $request->session()->put(self::CHALLENGE_EXPIRY_SESSION_KEY, now()->addMinutes(5)->timestamp);

        $allowCredentials = StudentFingerprint::query()
            ->whereNotNull('credential_id')
            ->pluck('credential_id')
            ->values();

        return response()->json([
            'status' => 'success',
            'challenge' => $challenge,
            'rp_id' => $request->getHost(),
            'rp_name' => config('app.name', 'SIASEK Absensi'),
            'allow_credentials' => $allowCredentials,
        ]);
    }

    /**
     * Mendaftarkan sidik jari siswa (WebAuthn sensor perangkat atau kode reader USB).
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'student_unique_id' => 'required|string|exists:students,unique_id',
            'finger_label' => ['required', 'string', Rule::in(array_keys(StudentFingerprint::FINGER_LABELS))],
            'mode' => 'required|in:webauthn,hardware_code',
            'credential_id' => 'required_if:mode,webauthn|nullable|string|max:512|unique:student_fingerprints,credential_id',
            'client_data_json' => 'required_if:mode,webauthn|nullable|string',
            'public_key' => 'nullable|string|max:4096',
            'fingerprint_code' => 'required_if:mode,hardware_code|nullable|string|min:4|max:191|unique:student_fingerprints,fingerprint_code',
            'device_label' => 'nullable|string|max:150',
        ]);

        $student = Student::where('unique_id', $validated['student_unique_id'])->firstOrFail();

        if (!$student->isStudentActive()) {
            return response()->json([
                'status' => 'inactive_error',
                'message' => 'Pendaftaran ditolak. Siswa berstatus tidak aktif (' . ($student->status ?? 'nonaktif') . ').',
            ], 403);
        }

        if ($validated['mode'] === 'webauthn') {
            $challengeCheck = $this->verifyWebAuthnClientData(
                $request,
                $validated['client_data_json'] ?? '',
                'webauthn.create'
            );

            if (!$challengeCheck['valid']) {
                return response()->json([
                    'status' => 'challenge_error',
                    'message' => $challengeCheck['message'],
                ], 422);
            }
        }

        $fingerprint = DB::transaction(function () use ($student, $validated, $request) {
            return StudentFingerprint::create([
                'student_id' => $student->id,
                'finger_label' => $validated['finger_label'],
                'credential_id' => $validated['mode'] === 'webauthn' ? $validated['credential_id'] : null,
                'public_key' => $validated['mode'] === 'webauthn' ? ($validated['public_key'] ?? null) : null,
                'fingerprint_code' => $validated['mode'] === 'hardware_code' ? trim((string) $validated['fingerprint_code']) : null,
                'device_label' => $validated['device_label'] ?? $this->deviceDetector->detect($request)['device_name'] ?? null,
                'registered_by' => auth()->id(),
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Sidik jari (' . (StudentFingerprint::FINGER_LABELS[$fingerprint->finger_label] ?? $fingerprint->finger_label) . ') berhasil didaftarkan untuk ' . $student->name . '.',
            'fingerprint' => [
                'id' => $fingerprint->id,
                'finger_label' => $fingerprint->finger_label,
                'finger_label_text' => StudentFingerprint::FINGER_LABELS[$fingerprint->finger_label] ?? $fingerprint->finger_label,
                'mode' => $fingerprint->credential_id ? 'webauthn' : 'hardware_code',
                'device_label' => $fingerprint->device_label,
            ],
        ], 201);
    }

    /**
     * Menghapus data sidik jari siswa yang terdaftar.
     */
    public function destroy(StudentFingerprint $fingerprint)
    {
        $fingerprint->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Data sidik jari siswa berhasil dihapus.',
        ]);
    }

    /**
     * Memproses pemindaian absensi menggunakan sidik jari siswa.
     */
    public function scan(Request $request)
    {
        $validated = $request->validate([
            'mode' => 'required|in:webauthn,hardware_code',
            'credential_id' => 'required_if:mode,webauthn|nullable|string|max:512',
            'client_data_json' => 'required_if:mode,webauthn|nullable|string',
            'fingerprint_code' => 'required_if:mode,hardware_code|nullable|string|max:191',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'scanned_at' => 'nullable|date',
            'device_name' => 'nullable|string|max:150',
        ]);

        $scanner = auth()->user();
        $appTimezone = config('app.timezone', 'Asia/Makassar');
        $scannedAt = $request->filled('scanned_at')
            ? Carbon::parse($validated['scanned_at'])->setTimezone($appTimezone)
            : now($appTimezone);
        $deviceInfo = $this->deviceDetector->detect($request, $validated['device_name'] ?? null);

        if ($validated['mode'] === 'webauthn') {
            $challengeCheck = $this->verifyWebAuthnClientData(
                $request,
                $validated['client_data_json'] ?? '',
                'webauthn.get'
            );

            if (!$challengeCheck['valid']) {
                return response()->json([
                    'status' => 'challenge_error',
                    'message' => $challengeCheck['message'],
                ], 422);
            }

            $fingerprint = StudentFingerprint::with('student')
                ->where('credential_id', $validated['credential_id'])
                ->first();
        } else {
            $fingerprint = StudentFingerprint::with('student')
                ->where('fingerprint_code', trim((string) $validated['fingerprint_code']))
                ->first();
        }

        if (!$fingerprint || !$fingerprint->student) {
            ScanLog::create([
                'user_id' => $scanner?->id,
                'user_name' => $scanner?->name ?? 'Sistem',
                'user_role' => $scanner?->role ?? 'unknown',
                'scan_type' => 'gagal',
                'failure_reason' => 'Sidik jari tidak dikenali',
                'device_name' => $deviceInfo['device_name'] ?? null,
                'user_agent' => $deviceInfo['user_agent'] ?? null,
                'ip_address' => $deviceInfo['ip_address'] ?? null,
                'scanned_at' => $scannedAt,
            ]);

            return response()->json([
                'status' => 'not_found',
                'message' => 'Sidik jari belum terdaftar di sistem. Silakan daftarkan sidik jari siswa terlebih dahulu.',
            ], 404);
        }

        $fingerprint->update(['last_used_at' => $scannedAt]);

        $settings = Setting::pluck('value', 'key');
        $result = $this->attendanceController->processSingleAttendance(
            $fingerprint->student->unique_id,
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            $scannedAt,
            $scanner,
            $settings,
            $deviceInfo
        );

        $body = $result['body'];
        $body['finger_label'] = StudentFingerprint::FINGER_LABELS[$fingerprint->finger_label] ?? $fingerprint->finger_label;
        $body['student_photo_url'] = $fingerprint->student->photo_url;

        return response()->json($body, $result['code']);
    }

    private function verifyWebAuthnClientData(Request $request, string $clientDataJsonB64, string $expectedType): array
    {
        $sessionChallenge = $request->session()->pull(self::CHALLENGE_SESSION_KEY);
        $expiresAt = $request->session()->pull(self::CHALLENGE_EXPIRY_SESSION_KEY);

        if (!$sessionChallenge || !$expiresAt || now()->timestamp > (int) $expiresAt) {
            return [
                'valid' => false,
                'message' => 'Sesi verifikasi sidik jari telah kedaluwarsa. Silakan ulangi pemindaian.',
            ];
        }

        $decoded = $this->base64UrlDecode($clientDataJsonB64);
        if ($decoded === false) {
            return [
                'valid' => false,
                'message' => 'Data biometrik WebAuthn tidak valid.',
            ];
        }

        $clientData = json_decode($decoded, true);
        if (!is_array($clientData)) {
            return [
                'valid' => false,
                'message' => 'Format clientDataJSON WebAuthn tidak valid.',
            ];
        }

        if (($clientData['type'] ?? null) !== $expectedType) {
            return [
                'valid' => false,
                'message' => 'Tipe operasi WebAuthn tidak sesuai.',
            ];
        }

        if (!hash_equals((string) $sessionChallenge, (string) ($clientData['challenge'] ?? ''))) {
            return [
                'valid' => false,
                'message' => 'Challenge biometrik tidak cocok.',
            ];
        }

        return ['valid' => true, 'message' => 'OK'];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
