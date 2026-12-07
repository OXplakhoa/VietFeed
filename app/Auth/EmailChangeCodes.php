<?php

namespace App\Auth;

use App\Interaction\RedisResult;
use App\Models\User;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Six-digit email change verification codes.
 *
 * Separate code and cooldown keys per (userId, purpose) allow issuing the new-email code right after
 * consuming the old-email code without colliding with the old-email resend cooldown, while daily
 * failure and issued budgets are shared across the user account.
 */
final class EmailChangeCodes
{
    public const PREFIX = 'email-change-code:';

    public const PURPOSE_OLD = 'old';

    public const PURPOSE_NEW = 'new';

    /** KEYS: code, cooldown, fails, issued. ARGV: digest, nonce, expires ms, ttl s, cooldown s, max fails, max codes, window s. */
    private const ISSUE = <<<'LUA'
if tonumber(redis.call('GET', KEYS[3]) or '0') >= tonumber(ARGV[6]) then return 0 end
if tonumber(redis.call('GET', KEYS[4]) or '0') >= tonumber(ARGV[7]) then return 0 end
if not redis.call('SET', KEYS[2], '1', 'NX', 'EX', ARGV[5]) then return 0 end
if redis.call('INCR', KEYS[4]) == 1 then redis.call('EXPIRE', KEYS[4], ARGV[8]) end
redis.call('DEL', KEYS[1])
redis.call('HSET', KEYS[1], 'h', ARGV[1], 'n', ARGV[2], 'a', 0, 'e', ARGV[3])
redis.call('EXPIRE', KEYS[1], ARGV[4])
return 1
LUA;

    private const READ = <<<'LUA'
return redis.call('HMGET', KEYS[1], 'h', 'n', 'a', 'e')
LUA;

    /** KEYS: code, fails. ARGV: nonce, max attempts, max fails. */
    private const CONSUME = <<<'LUA'
local v = redis.call('HMGET', KEYS[1], 'n', 'a')
if v[1] ~= ARGV[1] or tonumber(v[2]) >= tonumber(ARGV[2]) then return 0 end
if tonumber(redis.call('GET', KEYS[2]) or '0') >= tonumber(ARGV[3]) then return 0 end
redis.call('DEL', KEYS[1], KEYS[2])
return 1
LUA;

    /** KEYS: code, fails. ARGV: nonce, max attempts, window s. */
    private const FAIL = <<<'LUA'
if redis.call('HGET', KEYS[1], 'n') ~= ARGV[1] then return 0 end
if redis.call('INCR', KEYS[2]) == 1 then redis.call('EXPIRE', KEYS[2], ARGV[3]) end
local attempts = redis.call('HINCRBY', KEYS[1], 'a', 1)
if attempts >= tonumber(ARGV[2]) then redis.call('DEL', KEYS[1]) end
return attempts
LUA;

    public static function key(string $userId, string $purpose): string
    {
        return self::PREFIX.$userId.':'.$purpose;
    }

    public static function throttleKey(string $userId, string $purpose): string
    {
        return self::PREFIX.$userId.':'.$purpose.':throttle';
    }

    public static function failsKey(string $userId): string
    {
        return self::PREFIX.$userId.':fails';
    }

    public static function issuedKey(string $userId): string
    {
        return self::PREFIX.$userId.':issued';
    }

    public function expireMinutes(): int
    {
        return max(1, (int) config('auth.email_change_codes.expire', config('auth.password_codes.expire', 10)));
    }

    public function cooldownSeconds(): int
    {
        return max(1, (int) config('auth.email_change_codes.cooldown', config('auth.passwords.users.throttle', 60)));
    }

    public function maxAttempts(): int
    {
        return max(1, (int) config('auth.email_change_codes.max_attempts', config('auth.password_codes.max_attempts', 5)));
    }

    private function config(string $key, int $default): int
    {
        return max(1, (int) config("auth.email_change_codes.$key", $default));
    }

    public function issueForOldEmail(User $user): ?string
    {
        return $this->issue($user, self::PURPOSE_OLD, (string) $user->email);
    }

    public function consumeForOldEmail(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->consume($user, self::PURPOSE_OLD, (string) $user->email, $code);
    }

    public function issueForNewEmail(User $user, string $newEmail): ?string
    {
        return $this->issue($user, self::PURPOSE_NEW, $newEmail);
    }

    public function consumeForNewEmail(User $user, string $newEmail, #[SensitiveParameter] string $code): bool
    {
        return $this->consume($user, self::PURPOSE_NEW, $newEmail, $code);
    }

    public function forget(string $userId): void
    {
        $this->guard();
        RedisResult::run('email change code forget', fn () => Redis::connection('nosql')->del(
            self::key($userId, self::PURPOSE_OLD),
            self::throttleKey($userId, self::PURPOSE_OLD),
            self::key($userId, self::PURPOSE_NEW),
            self::throttleKey($userId, self::PURPOSE_NEW),
        ), is_int(...));
    }

    private function issue(User $user, string $purpose, string $targetEmail): ?string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $nonce = Str::random(32);
        $id = (string) $user->id;
        $issued = $this->eval('email change code issue', self::ISSUE,
            [self::key($id, $purpose), self::throttleKey($id, $purpose), self::failsKey($id), self::issuedKey($id)], [
                $this->digest($user, $purpose, $targetEmail, $nonce, $code),
                $nonce,
                now()->addMinutes($this->expireMinutes())->getTimestampMs(),
                $this->expireMinutes() * 60,
                $this->cooldownSeconds(),
                $this->config('daily_failures', 15),
                $this->config('daily_codes', 10),
                $this->config('budget_window', 86400),
            ], fn ($r) => $r === 0 || $r === 1);

        return $issued === 1 ? $code : null;
    }

    private function consume(User $user, string $purpose, string $targetEmail, #[SensitiveParameter] string $code): bool
    {
        $id = (string) $user->id;
        $key = self::key($id, $purpose);
        [$digest, $nonce, $attempts, $expiresAt] = $this->eval('email change code read', self::READ, [$key], [],
            fn ($r) => is_array($r) && count($r) === 4);
        if (! is_string($digest) || ! is_string($nonce) || (int) $attempts >= $this->maxAttempts()
            || (int) $expiresAt <= now()->getTimestampMs()) {
            return false;
        }

        if (! hash_equals($digest, $this->digest($user, $purpose, $targetEmail, $nonce, $code))) {
            $this->eval('email change code fail', self::FAIL, [$key, self::failsKey($id)],
                [$nonce, $this->maxAttempts(), $this->config('budget_window', 86400)], is_int(...));

            return false;
        }

        return $this->eval('email change code consume', self::CONSUME, [$key, self::failsKey($id)],
            [$nonce, $this->maxAttempts(), $this->config('daily_failures', 15)], fn ($r) => $r === 0 || $r === 1) === 1;
    }

    private function digest(User $user, string $purpose, string $targetEmail, string $nonce, #[SensitiveParameter] string $code): string
    {
        $key = hash_hmac('sha256', 'vietfeed/email-change-code/v1', (string) config('app.key'), true);

        return hash_hmac('sha256', implode("\0", [
            (string) $user->id,
            $purpose,
            mb_strtolower((string) $user->email),
            mb_strtolower($targetEmail),
            $nonce,
            $code,
        ]), $key);
    }

    private function eval(string $context, string $script, array $keys, array $args, callable $valid): mixed
    {
        $this->guard();

        return RedisResult::run($context, fn () => Redis::connection('nosql')->eval($script, count($keys), ...$keys, ...$args), $valid);
    }

    private function guard(): void
    {
        if (app()->runningUnitTests() && Redis::connection('nosql')->client()->getDbNum() !== 15) {
            throw new \RuntimeException('Refusing email change code test outside Redis DB15');
        }
    }
}
