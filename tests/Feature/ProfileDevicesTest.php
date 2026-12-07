<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\GuardsRedisTestDatabase;
use Tests\TestCase;

class ProfileDevicesTest extends TestCase
{
    use GuardsRedisTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'session.driver' => 'redis',
            'session.connection' => 'default',
            'database.redis.default.url' => null,
            'database.redis.default.database' => 15,
        ]);

        $this->assertSame(15, Redis::connection('default')->client()->getDbNum());
    }

    protected function tearDown(): void
    {
        try {
            $this->flushTestDatabase(Redis::connection('default'));
        } finally {
            parent::tearDown();
        }
    }

    private function syncCookies(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue());
        }
    }

    private function sessionKeys(string $id): array
    {
        return Redis::connection('default')->keys("*{$id}*");
    }

    private function login(array $credentials, string $userAgent): array
    {
        $this->syncCookies($this->withHeader('User-Agent', $userAgent)->get('/login'));
        $guestId = $this->app['session']->getId();

        $response = $this->withHeader('User-Agent', $userAgent)->post('/login', $credentials);
        $this->syncCookies($response);

        return [$guestId, $this->app['session']->getId(), $response];
    }

    public function test_sign_out_other_devices_removes_other_session_and_keeps_current(): void
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $uaA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';
        $uaB = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/125.0.0.0';

        [, $deviceA] = $this->login($credentials, $uaA);

        // Second device: garbage session cookie forces a clean fresh session.
        $this->withUnencryptedCookie((string) config('session.cookie'), 'device-b');
        [, $deviceB] = $this->login($credentials, $uaB);

        $this->assertNotSame($deviceA, $deviceB);
        $this->assertNotEmpty($this->sessionKeys($deviceA));
        $this->assertNotEmpty($this->sessionKeys($deviceB));

        $this->withHeader('User-Agent', $uaB)
            ->get('/profile?tab=bao-mat')
            ->assertOk()
            ->assertSee('Thiết bị này')
            ->assertSee('Safari')
            ->assertSee('Chrome');

        $this->withHeader('User-Agent', $uaB)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/devices/logout-others', [
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrorsIn('otherDevices', 'current_password');

        $this->assertNotEmpty($this->sessionKeys($deviceA));
        $this->assertNotEmpty($this->sessionKeys($deviceB));

        $logoutOthers = $this->withHeader('User-Agent', $uaB)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/devices/logout-others', [
                'current_password' => 'password',
            ]);
        $this->syncCookies($logoutOthers);

        $logoutOthers->assertSessionHasNoErrors();
        $this->assertEmpty($this->sessionKeys($deviceA));
        $this->assertNotEmpty($this->sessionKeys($deviceB));

        $this->withHeader('User-Agent', $uaB)
            ->get('/profile?tab=bao-mat')
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
