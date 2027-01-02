<?php

namespace App\Accounts;

use App\Auth\EmailChangeCodes;
use App\Models\User;
use SensitiveParameter;

/**
 * Six-digit codes that confirm an account deletion when the account has no password (Google sign-in). The storage,
 * budgets and atomic checks are those of EmailChangeCodes; the prefixed id gives this purpose its own keys and digest,
 * so a code mailed for an email change never deletes an account, nor the reverse.
 */
final class AccountDeletionCodes
{
    private const PURPOSE = 'delete-account:';

    public function __construct(private EmailChangeCodes $codes) {}

    public function expireMinutes(): int
    {
        return $this->codes->expireMinutes();
    }

    /** Null while the resend cooldown runs or a daily budget is exhausted. */
    public function issue(User $user): ?string
    {
        return $this->codes->issueForOldEmail($this->subject($user));
    }

    public function consume(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->codes->consumeForOldEmail($this->subject($user), $code);
    }

    /** A never-saved model that only carries the purpose-bound id and the address the code goes to. */
    private function subject(User $user): User
    {
        return (new User)->forceFill(['id' => self::PURPOSE.$user->id, 'email' => $user->email]);
    }
}
