<?php

namespace App\Content;

use App\Models\User;

/**
 * The reader's edition (Ấn bản): Việt Nam (default) or Quốc tế.
 * Signed-in readers keep it on their account; guests keep it in a cookie.
 */
class Edition
{
    public const VIET_NAM = 'viet_nam';

    public const QUOC_TE = 'quoc_te';

    public const COOKIE = 'vf_edition';

    public const LABELS = [
        self::VIET_NAM => 'Việt Nam',
        self::QUOC_TE => 'Quốc tế',
    ];

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && array_key_exists($value, self::LABELS);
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

    public function isInternational(): bool
    {
        return $this->current() === self::QUOC_TE;
    }
}
