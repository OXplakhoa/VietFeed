<?php

namespace App\Content;

use App\Models\User;

/**
 * The reader's edition (Ấn bản): Việt Nam (default), Quốc tế, or Nhật Bản.
 * Signed-in readers keep it on their account; guests keep it in a cookie.
 */
class Edition
{
    public const VIET_NAM = 'viet_nam';

    public const QUOC_TE = 'quoc_te';

    public const NHAT_BAN = 'nhat_ban';

    public const COOKIE = 'vf_edition';

    public const LABELS = [
        self::VIET_NAM => 'Việt Nam',
        self::QUOC_TE => 'Quốc tế',
        self::NHAT_BAN => 'Nhật Bản',
    ];

    public const LOCALES = [
        self::VIET_NAM => 'vi',
        self::QUOC_TE => 'en',
        self::NHAT_BAN => 'ja',
    ];

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && array_key_exists($value, self::LABELS);
    }

    public static function localeFor(string $edition): string
    {
        return self::LOCALES[$edition] ?? 'vi';
    }

    public function current(): string
    {
        // Read the request at call time: this object may outlive one request (tests, queued warmers).
        $request = request();

        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && self::isValid($user->edition ?? null)) {
            return $user->edition;
        }

        $cookie = $request->cookie(self::COOKIE);

        return self::isValid($cookie) ? $cookie : self::VIET_NAM;
    }

    public function locale(): string
    {
        return self::localeFor($this->current());
    }

    public function isInternational(): bool
    {
        return $this->current() === self::QUOC_TE;
    }

    public function isJapan(): bool
    {
        return $this->current() === self::NHAT_BAN;
    }
}
