<?php

namespace App\Study;

use App\Models\User;

/** Whether this reader can keep words and clippings, and the one step to take if not. */
final class Keep
{
    /** @return array{can: bool, hint?: string, link?: string, url?: string} */
    public static function for(?User $user): array
    {
        return match (true) {
            $user === null => ['can' => false, 'hint' => __('Đăng nhập để giữ lại.'), 'link' => __('Đăng nhập'), 'url' => route('login')],
            ! $user->hasVerifiedEmail() => ['can' => false, 'hint' => __('Xác minh email để giữ lại.'), 'link' => __('Xác minh'), 'url' => route('profile.edit')],
            default => ['can' => true],
        };
    }
}
