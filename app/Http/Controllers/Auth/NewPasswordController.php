<?php

namespace App\Http\Controllers\Auth;

use App\Auth\PasswordResetCodes;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules;
use Illuminate\View\View;
use Throwable;

/** Step 2 of the password reset: the six-digit code plus the new password in one form. */
class NewPasswordController extends Controller
{
    public function create(Request $request, PasswordResetCodes $codes): View|RedirectResponse
    {
        $email = $request->session()->get(PasswordResetLinkController::SESSION_EMAIL);
        if (! is_string($email) || $email === '') {
            return redirect()->route('password.request')->with('status', __('passwords.code_missing'));
        }
        $sentAt = (int) $request->session()->get(PasswordResetLinkController::SESSION_SENT_AT, 0);

        return view('auth.reset-password', [
            'email' => $email,
            'cooldown' => max(0, $codes->cooldownSeconds() - (now()->getTimestamp() - $sentAt)),
            'minutes' => $codes->expireMinutes(),
        ]);
    }

    /** Old reset links (sent before the code flow) land on the request page instead of failing. */
    public function legacyLink(): RedirectResponse
    {
        return redirect()->route('password.request')->with('status', __('passwords.link_retired'));
    }

    public function store(Request $request, PasswordResetCodes $codes): RedirectResponse
    {
        // Accept pasted codes with spaces or dashes ("123 456").
        $request->merge(['code' => preg_replace('/\D+/', '', (string) $request->input('code'))]);
        $validator = Validator::make($request->only('email', 'code', 'password', 'password_confirmation'), [
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], ['code.required' => __('passwords.code_invalid'), 'code.digits' => __('passwords.code_invalid')]);
        if ($validator->fails()) {
            // Flash the email only: the code must never land in the session.
            return back()->withInput($request->only('email'))->withErrors($validator);
        }
        $validated = $validator->validated();

        // Unknown email, ineligible account and wrong/expired/used code all answer the same way.
        // The code is consumed before the password write, so two concurrent submits cannot both reset.
        $user = User::where('email', $validated['email'])->eligibleForPasswordReset()->first();
        try {
            $consumed = $codes->consume($user, $validated['code']);
        } catch (Throwable $e) {
            report($e); // Redis down: fail closed with the same answer as a wrong code.
            $consumed = false;
        }
        if (! $consumed || ! $user->resetPasswordIfEligible($validated['password'])) {
            return back()->withInput($request->only('email'))->withErrors(['code' => __('passwords.code_invalid')]);
        }

        event(new PasswordReset($user));
        $request->session()->forget([PasswordResetLinkController::SESSION_EMAIL, PasswordResetLinkController::SESSION_SENT_AT]);

        return redirect()->route('login')->with('status', __('passwords.reset'));
    }
}
