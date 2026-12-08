<?php

namespace App\Auth;

use App\Interaction\RedisResult;
use App\Models\User;
use App\Support\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use SessionHandlerInterface;

final class UserSessionIndex
{
    public const PREFIX = 'user-sessions:';

    public static function key(string $userId): string
    {
        return self::PREFIX.$userId;
    }

    public function lifetimeSeconds(): int
    {
        return max(60, (int) config('session.lifetime', 120) * 60);
    }

    public function record(User $user, string $sessionId, Request $request): void
    {
        if ($sessionId === '') {
            return;
        }

        $key = self::key((string) $user->id);
        $payload = json_encode([
            'device' => self::describeDevice($request->userAgent()),
            'ip_prefix' => self::ipPrefix(ClientIp::of($request)),
            'last_seen' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR);
        $ttl = $this->lifetimeSeconds();

        $this->guard();
        RedisResult::run(
            'session index record',
            fn () => Redis::connection('nosql')->hset($key, $sessionId, $payload),
            is_int(...),
        );
        RedisResult::run(
            'session index expire',
            fn () => Redis::connection('nosql')->expire($key, $ttl),
            fn ($r) => $r === true || $r === 1 || $r === 0,
        );
    }

    /**
     * @return list<array{device: string, ip_prefix: string, last_seen: int, is_current: bool}>
     */
    public function listFor(User $user, string $currentSessionId): array
    {
        $key = self::key((string) $user->id);
        $this->guard();
        $raw = RedisResult::run(
            'session index list',
            fn () => Redis::connection('nosql')->hgetall($key),
            is_array(...),
        );

        $cutoff = now()->getTimestamp() - $this->lifetimeSeconds();
        $stale = [];
        $items = [];

        foreach ($raw as $sid => $json) {
            $sid = (string) $sid;
            $data = json_decode((string) $json, true);
            if (! is_array($data)) {
                $stale[] = $sid;

                continue;
            }

            $lastSeen = (int) ($data['last_seen'] ?? 0);
            $isCurrent = $sid === $currentSessionId;
            if (! $isCurrent && $lastSeen < $cutoff) {
                $stale[] = $sid;

                continue;
            }

            $items[] = [
                'device' => (string) ($data['device'] ?? 'Trình duyệt khác'),
                'ip_prefix' => (string) ($data['ip_prefix'] ?? ''),
                'last_seen' => $lastSeen,
                'is_current' => $isCurrent,
            ];
        }

        if ($stale !== []) {
            RedisResult::run(
                'session index prune',
                fn () => Redis::connection('nosql')->hdel($key, ...$stale),
                is_int(...),
            );
        }

        usort($items, function (array $a, array $b): int {
            if ($a['is_current'] !== $b['is_current']) {
                return $a['is_current'] ? -1 : 1;
            }

            return $b['last_seen'] <=> $a['last_seen'];
        });

        return $items;
    }

    public function forget(string $userId, string $sessionId): void
    {
        if ($userId === '' || $sessionId === '') {
            return;
        }

        $this->guard();
        RedisResult::run(
            'session index forget',
            fn () => Redis::connection('nosql')->hdel(self::key($userId), $sessionId),
            is_int(...),
        );
    }

    public function logoutOtherDevices(User $user, string $currentSessionId, SessionHandlerInterface $handler): int
    {
        $key = self::key((string) $user->id);
        $this->guard();
        $sids = RedisResult::run(
            'session index keys',
            fn () => Redis::connection('nosql')->hkeys($key),
            is_array(...),
        );

        $removed = [];
        foreach ($sids as $sid) {
            $sid = (string) $sid;
            if ($sid === '' || $sid === $currentSessionId) {
                continue;
            }
            $handler->destroy($sid);
            $removed[] = $sid;
        }

        if ($removed !== []) {
            RedisResult::run(
                'session index revoke others',
                fn () => Redis::connection('nosql')->hdel($key, ...$removed),
                is_int(...),
            );
        }

        return count($removed);
    }

    public static function describeDevice(?string $userAgent): string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return 'Trình duyệt không xác định';
        }

        $browser = match (true) {
            str_contains($userAgent, 'coc_coc_browser') => 'Cốc Cốc',
            str_contains($userAgent, 'Edg') => 'Edge',
            str_contains($userAgent, 'OPR') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($userAgent, 'Firefox') || str_contains($userAgent, 'FxiOS') => 'Firefox',
            str_contains($userAgent, 'Chrome') || str_contains($userAgent, 'CriOS') => 'Chrome',
            str_contains($userAgent, 'Safari') => 'Safari',
            default => 'Trình duyệt khác',
        };

        $os = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'Mac OS X') => 'Mac',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        if ($os === null) {
            return $browser;
        }

        return $browser.' trên '.$os;
    }

    public static function ipPrefix(string $ip): string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return '';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);

            return $parts[0].'.'.$parts[1].'.*.*';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16) {
                $groups = array_map(
                    fn (int $n) => sprintf('%x', $n),
                    unpack('n8', $packed) ?: [],
                );
                if (count($groups) >= 3) {
                    return $groups[0].':'.$groups[1].':'.$groups[2].'::*';
                }
            }
        }

        return '';
    }

    private function guard(): void
    {
        if (app()->runningUnitTests() && Redis::connection('nosql')->client()->getDbNum() !== 15) {
            throw new \RuntimeException('Refusing user session index test outside Redis DB15');
        }
    }
}
