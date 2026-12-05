<?php

namespace App\Auth;

use App\Interaction\RedisResult;
use App\Models\User;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Six-digit password reset codes (replaces the link-based broker for the web flow).
 *
 * One Redis hash per user on the `nosql` connection holds the HMAC of the code (never the code), a random nonce, the
 * wrong-attempt counter and the expiry. The HMAC is keyed by a subkey of APP_KEY and binds the user id, the email the
 * code was sent to and the nonce, so a stored value is useless without the app key and dies when the email changes.
 *
 * Every state change is one Lua script, so it is atomic in Redis: issuing (budgets + cooldown + replace), counting a
 * wrong attempt (burned at the limit) and consuming (compare-and-delete on the nonce).
 *
 * The digest is compared in PHP with hash_equals() against a READ snapshot, so between READ and CONSUME the code may
 * have been replaced (new nonce), used, or burned by concurrent wrong attempts. CONSUME therefore re-checks the nonce
 * AND `a < max` (and the daily failure budget) before its DEL: dropping the attempt check would let a right guess
 * that raced with the 5th wrong one still succeed. Only one of several concurrent submits of the right code can win
 * the DEL, and the code is consumed before the password write.
 *
 * Per-user rolling budgets (window `budget_window` seconds from the first event) stop brute force across codes and
 * mail-bombing: after `daily_failures` wrong attempts no code is issued or accepted, and at most `daily_codes` codes
 * are mailed. Refusals look exactly like the normal responses. A successful reset clears the failure budget.
 */
final class PasswordResetCodes
{
    public const PREFIX = 'password-reset-code:';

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

    public static function key(string $userId): string
    {
        return self::PREFIX.$userId;
    }

    public static function throttleKey(string $userId): string
    {
        return self::PREFIX.$userId.':throttle';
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
        return max(1, (int) config('auth.password_codes.expire', 10));
    }

    public function maxAttempts(): int
    {
        return max(1, (int) config('auth.password_codes.max_attempts', 5));
    }

    /** Resend cooldown per account, reusing the broker's `throttle` seconds. */
    public function cooldownSeconds(): int
    {
        return max(1, (int) config('auth.passwords.users.throttle', 60));
    }

    private function config(string $key, int $default): int
    {
        return max(1, (int) config("auth.password_codes.$key", $default));
    }

    /**
     * Issue a new code for the user, replacing any pending one. Returns null while the per-account cooldown runs or a
     * budget is exhausted. The caller has already checked eligibility.
     */
    public function issue(User $user): ?string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $nonce = Str::random(32);
        $id = (string) $user->id;
        $issued = $this->eval('password code issue', self::ISSUE,
            [self::key($id), self::throttleKey($id), self::failsKey($id), self::issuedKey($id)], [
                $this->digest($user, $nonce, $code), $nonce, now()->addMinutes($this->expireMinutes())->getTimestampMs(),
                $this->expireMinutes() * 60, $this->cooldownSeconds(), $this->config('daily_failures', 15),
                $this->config('daily_codes', 5), $this->config('budget_window', 86400),
            ], fn ($r) => $r === 0 || $r === 1);

        return $issued === 1 ? $code : null;
    }

    /**
     * Verify and burn the user's code in one step. True for exactly one caller holding the right, unexpired code;
     * a wrong code counts an attempt and burns the code at the limit. A null user (unknown or ineligible email) still
     * costs one READ round trip so the response time does not tell it apart.
     */
    public function consume(?User $user, #[SensitiveParameter] string $code): bool
    {
        if ($user === null) {
            $this->eval('password code read', self::READ, [self::PREFIX.'none'], [], is_array(...));

            return false;
        }
        $id = (string) $user->id;
        $key = self::key($id);
        [$digest, $nonce, $attempts, $expiresAt] = $this->eval('password code read', self::READ, [$key], [],
            fn ($r) => is_array($r) && count($r) === 4);
        if (! is_string($digest) || ! is_string($nonce) || (int) $attempts >= $this->maxAttempts()
            || (int) $expiresAt <= now()->getTimestampMs()) {
            return false;
        }

        if (! hash_equals($digest, $this->digest($user, $nonce, $code))) {
            $this->eval('password code fail', self::FAIL, [$key, self::failsKey($id)],
                [$nonce, $this->maxAttempts(), $this->config('budget_window', 86400)], is_int(...));

            return false;
        }

        return $this->eval('password code consume', self::CONSUME, [$key, self::failsKey($id)],
            [$nonce, $this->maxAttempts(), $this->config('daily_failures', 15)], fn ($r) => $r === 0 || $r === 1) === 1;
    }

    /** Drop any pending code and its cooldown (account deletion, tests). The daily budgets stay. */
    public function forget(string $userId): void
    {
        $this->guard();
        RedisResult::run('password code forget', fn () => Redis::connection('nosql')->del(self::key($userId), self::throttleKey($userId)), is_int(...));
    }

    private function digest(User $user, string $nonce, #[SensitiveParameter] string $code): string
    {
        $key = hash_hmac('sha256', 'vietfeed/password-reset-code/v1', (string) config('app.key'), true);

        return hash_hmac('sha256', implode("\0", [(string) $user->id, (string) $user->email, $nonce, $code]), $key);
    }

    private function eval(string $context, string $script, array $keys, array $args, callable $valid): mixed
    {
        $this->guard();

        return RedisResult::run($context, fn () => Redis::connection('nosql')->eval($script, count($keys), ...$keys, ...$args), $valid);
    }

    private function guard(): void
    {
        if (app()->runningUnitTests() && Redis::connection('nosql')->client()->getDbNum() !== 15) {
            throw new \RuntimeException('Refusing password reset code test outside Redis DB15');
        }
    }
}
