<?php

namespace App\Services\Attendance;

use Illuminate\Http\Request;

class DeviceDetectorService
{
    /**
     * Deteksi nama perangkat, user-agent, dan alamat IP dari HTTP Request serta input opsional dari klien.
     *
     * @return array{device_name: string, user_agent: ?string, ip_address: ?string}
     */
    public function detect(Request $request, ?string $clientDeviceName = null): array
    {
        $rawUserAgent = $request->userAgent();
        $userAgent = $rawUserAgent ? mb_substr(trim($rawUserAgent), 0, 500) : null;
        $ipAddress = $this->resolveIpAddress($request);

        $sanitizedClient = $this->sanitizeDeviceName($clientDeviceName);
        if ($sanitizedClient !== null) {
            return [
                'device_name' => $sanitizedClient,
                'user_agent' => $userAgent,
                'ip_address' => $ipAddress,
            ];
        }

        $modelHint = $this->cleanHeaderValue($request->header('Sec-CH-UA-Model'));
        $platformHint = $this->cleanHeaderValue($request->header('Sec-CH-UA-Platform'));

        $deviceName = $this->parseUserAgent($rawUserAgent, $modelHint, $platformHint);

        return [
            'device_name' => mb_substr($deviceName, 0, 150),
            'user_agent' => $userAgent,
            'ip_address' => $ipAddress,
        ];
    }

    /**
     * Mengambil alamat IP klien secara aman melalui resolver request Laravel.
     */
    public function resolveIpAddress(Request $request): ?string
    {
        $ip = trim((string) $request->ip());

        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return mb_substr($ip, 0, 45);
    }

    /**
     * Mengubah string User-Agent (dan Client Hints bila tersedia) menjadi nama perangkat yang mudah dibaca.
     */
    public function parseUserAgent(?string $userAgent, ?string $modelHint = null, ?string $platformHint = null): string
    {
        $ua = trim((string) $userAgent);

        if ($ua === '' && empty($modelHint) && empty($platformHint)) {
            return 'Perangkat Tidak Diketahui';
        }

        $browser = $this->detectBrowser($ua);
        $device = $this->detectPlatformAndModel($ua, $modelHint, $platformHint);

        if ($browser !== null && $device !== null) {
            return "{$browser} • {$device}";
        }

        return $device ?? $browser ?? 'Perangkat Tidak Diketahui';
    }

    /**
     * Menentukan kategori perangkat untuk pemilihan ikon UI (windows, android, iphone, ipad, mac, chromebook, linux, unknown).
     */
    public static function resolveDeviceCategory(?string $deviceName, ?string $userAgent = null): string
    {
        $haystack = strtolower(trim(($deviceName ?? '') . ' ' . ($userAgent ?? '')));

        if ($haystack === '') {
            return 'unknown';
        }

        if (str_contains($haystack, 'ipad')) {
            return 'ipad';
        }

        if (str_contains($haystack, 'iphone')) {
            return 'iphone';
        }

        if (
            str_contains($haystack, 'android') ||
            preg_match('/\b(sm-[a-z0-9]+|redmi|xiaomi|oppo|vivo|realme|poco|pixel)\b/i', $haystack) === 1
        ) {
            return 'android';
        }

        if (str_contains($haystack, 'windows')) {
            return 'windows';
        }

        if (str_contains($haystack, 'chromebook') || str_contains($haystack, 'cros')) {
            return 'chromebook';
        }

        if (str_contains($haystack, 'macintosh') || str_contains($haystack, 'macos') || preg_match('/\bmac\b/', $haystack) === 1) {
            return 'mac';
        }

        if (str_contains($haystack, 'linux')) {
            return 'linux';
        }

        return 'unknown';
    }

    /**
     * Membersihkan input nama perangkat dari klien agar aman disimpan dan ditampilkan.
     */
    public function sanitizeDeviceName(?string $deviceName): ?string
    {
        if ($deviceName === null) {
            return null;
        }

        $cleaned = strip_tags($deviceName);
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $cleaned) ?? '';
        $cleaned = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? '');

        if ($cleaned === '') {
            return null;
        }

        return mb_substr($cleaned, 0, 150);
    }

    protected function detectBrowser(string $ua): ?string
    {
        if ($ua === '') {
            return null;
        }

        $browsers = [
            'Edg/' => 'Edge',
            'EdgA/' => 'Edge',
            'EdgiOS/' => 'Edge',
            'OPR/' => 'Opera',
            'Opera/' => 'Opera',
            'SamsungBrowser/' => 'Samsung Internet',
            'UCBrowser/' => 'UC Browser',
            'Firefox/' => 'Firefox',
            'FxiOS/' => 'Firefox',
            'CriOS/' => 'Chrome',
            'Chrome/' => 'Chrome',
            'Safari/' => 'Safari',
        ];

        foreach ($browsers as $signature => $label) {
            if (stripos($ua, $signature) !== false) {
                return $label;
            }
        }

        if (stripos($ua, 'Dalvik/') !== false || stripos($ua, 'okhttp/') !== false) {
            return 'Aplikasi Mobile';
        }

        return null;
    }

    protected function detectPlatformAndModel(string $ua, ?string $modelHint, ?string $platformHint): ?string
    {
        if (stripos($ua, 'iPhone') !== false) {
            return 'iPhone';
        }

        if (stripos($ua, 'iPad') !== false) {
            return 'iPad';
        }

        if (stripos($ua, 'CrOS') !== false) {
            return 'Chromebook';
        }

        if (stripos($ua, 'Android') !== false || strcasecmp((string) $platformHint, 'Android') === 0) {
            $model = $modelHint ?: $this->extractAndroidModel($ua);
            return $model ? "Android ({$model})" : 'Android';
        }

        if (stripos($ua, 'Windows NT 10.0') !== false || strcasecmp((string) $platformHint, 'Windows') === 0) {
            return 'Windows';
        }

        if (stripos($ua, 'Windows') !== false) {
            return 'Windows';
        }

        if (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false || strcasecmp((string) $platformHint, 'macOS') === 0) {
            return 'Mac';
        }

        if (stripos($ua, 'Linux') !== false || strcasecmp((string) $platformHint, 'Linux') === 0) {
            return 'Linux';
        }

        return $platformHint ?: null;
    }

    protected function extractAndroidModel(string $ua): ?string
    {
        // Pola umum UA Android: "Linux; Android 13; SM-A546E Build/..." atau "Linux; Android 10; K)"
        if (preg_match('/Android\s+[^;)]+;\s*([^;)]+?)(?:\s+Build\/|[;)])/i', $ua, $matches)) {
            $candidate = trim($matches[1]);
            // Abaikan token generik UA tereduksi ("K") atau locale ("en-US")
            if ($candidate !== '' && strtoupper($candidate) !== 'K' && !preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', $candidate)) {
                return mb_substr($candidate, 0, 60);
            }
        }

        return null;
    }

    protected function cleanHeaderValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value, " \t\n\r\0\x0B\"'");

        return $trimmed !== '' ? mb_substr($trimmed, 0, 60) : null;
    }
}
