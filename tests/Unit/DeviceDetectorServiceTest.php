<?php

namespace Tests\Unit;

use App\Services\Attendance\DeviceDetectorService;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class DeviceDetectorServiceTest extends TestCase
{
    private DeviceDetectorService $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new DeviceDetectorService();
    }

    public function test_detects_chrome_on_windows(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'REMOTE_ADDR' => '192.168.10.25',
        ]);

        $result = $this->detector->detect($request);

        $this->assertSame('Chrome • Windows', $result['device_name']);
        $this->assertNotNull($result['user_agent']);
        $this->assertSame('192.168.10.25', $result['ip_address']);
    }

    public function test_detects_android_model_from_user_agent(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 13; SM-A546E Build/TP1A.220624.014) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36',
        ]);

        $result = $this->detector->detect($request);

        $this->assertSame('Chrome • Android (SM-A546E)', $result['device_name']);
    }

    public function test_detects_iphone_safari(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1',
        ]);

        $result = $this->detector->detect($request);

        $this->assertSame('Safari • iPhone', $result['device_name']);
    }

    public function test_uses_client_hints_when_user_agent_model_is_reduced(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Mobile Safari/537.36',
            'HTTP_SEC_CH_UA_PLATFORM' => '"Android"',
            'HTTP_SEC_CH_UA_MODEL' => '"Redmi Note 12"',
        ]);

        $result = $this->detector->detect($request);

        $this->assertSame('Chrome • Android (Redmi Note 12)', $result['device_name']);
    }

    public function test_sanitizes_explicit_client_device_name(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0',
        ]);

        $result = $this->detector->detect($request, "  <script>alert(1)</script>Kiosk   Gerbang   Utama\n ");

        $this->assertSame('alert(1)Kiosk Gerbang Utama', $result['device_name']);
    }

    public function test_falls_back_when_user_agent_is_empty(): void
    {
        $request = Request::create('/scanner/store', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => '',
        ]);

        $result = $this->detector->detect($request);

        $this->assertSame('Perangkat Tidak Diketahui', $result['device_name']);
        $this->assertNull($result['user_agent']);
    }

    public function test_resolves_device_categories_for_ui_icons(): void
    {
        $this->assertSame('windows', DeviceDetectorService::resolveDeviceCategory('Chrome • Windows'));
        $this->assertSame('android', DeviceDetectorService::resolveDeviceCategory('Chrome • Android (SM-A546E)'));
        $this->assertSame('android', DeviceDetectorService::resolveDeviceCategory('Redmi Note 12'));
        $this->assertSame('iphone', DeviceDetectorService::resolveDeviceCategory('Safari • iPhone'));
        $this->assertSame('ipad', DeviceDetectorService::resolveDeviceCategory('Safari • iPad'));
        $this->assertSame('mac', DeviceDetectorService::resolveDeviceCategory('Chrome • Mac'));
        $this->assertSame('chromebook', DeviceDetectorService::resolveDeviceCategory('Chrome • Chromebook'));
        $this->assertSame('linux', DeviceDetectorService::resolveDeviceCategory('Firefox • Linux'));
        $this->assertSame('unknown', DeviceDetectorService::resolveDeviceCategory(null));
    }
}
