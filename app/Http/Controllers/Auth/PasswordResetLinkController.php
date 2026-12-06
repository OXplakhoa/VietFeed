<?php

namespace App\Http\Controllers\Auth;

use App\Auth\PasswordResetCodes;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** Step 1 of the password reset: request a six-digit code by email. */
class PasswordResetLinkController extends Controller
{
    public const SESSION_EMAIL = 'password_reset.email';

    public const SESSION_SENT_AT = 'password_reset.sent_at';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Unknown, ineligible and throttled emails get exactly the same response as a sent code (no enumeration).
     */
    public function store(Request $request, PasswordResetCodes $codes): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];

        $user = User::where('email', $email)->eligibleForPasswordReset()->first();
        try {
            if ($user !== null && ($code = $codes->issue($user)) !== null) {
                $user->notify(new PasswordResetCode($code, $codes->expireMinutes()));
            }
        } catch (Throwable $e) {
            // Redis or SMTP down: fail closed with the normal answer, otherwise a 500 only for real accounts would
            // enumerate them during the outage.
            report($e);
        }

        $request->session()->put(self::SESSION_EMAIL, $email);
        $request->session()->put(self::SESSION_SENT_AT, now()->getTimestamp());

        return redirect()->route('password.code')->with('status', __('passwords.code_sent'));
    }
}
