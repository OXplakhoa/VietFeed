<?php

namespace App\Http\Controllers;

use App\Auth\EmailChangeCodes;
use App\Auth\PasswordResetCodes;
use App\Authorization\UserAuthorization;
use App\Models\User;
use App\Notifications\EmailChangeCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use MongoDB\Driver\Exception\BulkWriteException as MongoBulkWriteException;
use Throwable;

class ProfileEmailController extends Controller
{
    public const SESSION_STAGE = 'email_change.stage';

    public const SESSION_NEW_EMAIL = 'email_change.new_email';

    public const SESSION_SENT_AT = 'email_change.sent_at';

    public function requestOldCode(Request $request, EmailChangeCodes $codes): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasPassword()) {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat']);
        }

        try {
            $code = $codes->issueForOldEmail($user);
        } catch (Throwable $e) {
            report($e);
            $code = null;
        }

        if ($code === null) {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors(['old_code' => 'Vui lòng chờ một lát trước khi gửi lại mã xác nhận.'], 'emailChange');
        }

        Notification::route('mail', $user->email)
            ->notify(new EmailChangeCode($code, $codes->expireMinutes(), EmailChangeCodes::PURPOSE_OLD));

        $request->session()->put([
            self::SESSION_STAGE => 'verify_old',
            self::SESSION_SENT_AT => now()->getTimestamp(),
        ]);

        return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
            ->with('status', 'email-old-code-sent');
    }

    public function requestChange(Request $request, EmailChangeCodes $codes): RedirectResponse
    {
        $user = $request->user();
        $newEmail = mb_strtolower(trim((string) $request->input('email')));
        $request->merge(['email' => $newEmail]);

        $emailRules = [
            'required',
            'string',
            'lowercase',
            'email',
            'max:255',
            Rule::notIn([mb_strtolower((string) $user->email)]),
            Rule::unique('mongodb.users', 'email')->ignore($user->getKey(), '_id'),
        ];

        $messages = [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'old_code.required' => 'Vui lòng nhập mã xác nhận gồm 6 số.',
            'old_code.digits' => 'Mã xác nhận gồm 6 số không đúng hoặc đã hết hạn.',
            'email.required' => 'Vui lòng nhập địa chỉ email mới.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'email.max' => 'Địa chỉ email không được dài hơn 255 ký tự.',
            'email.not_in' => 'Email mới phải khác với email hiện tại.',
            'email.unique' => 'Địa chỉ email này đã được sử dụng.',
        ];

        if ($user->hasPassword()) {
            $validator = Validator::make($request->only('current_password', 'email'), [
                'current_password' => ['required', 'current_password'],
                'email' => $emailRules,
            ], $messages);

            if ($validator->fails()) {
                return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                    ->withInput($request->only('email'))
                    ->withErrors($validator, 'emailChange');
            }
        } else {
            $request->merge(['old_code' => preg_replace('/\D+/', '', (string) $request->input('old_code'))]);
            $validator = Validator::make($request->only('old_code', 'email'), [
                'old_code' => ['required', 'digits:6'],
                'email' => $emailRules,
            ], $messages);

            if ($validator->fails()) {
                return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                    ->withInput($request->only('email'))
                    ->withErrors($validator, 'emailChange');
            }

            $validated = $validator->validated();
            try {
                $consumed = $codes->consumeForOldEmail($user, $validated['old_code']);
            } catch (Throwable $e) {
                report($e);
                $consumed = false;
            }

            if (! $consumed) {
                return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                    ->withInput($request->only('email'))
                    ->withErrors(['old_code' => 'Mã xác nhận gồm 6 số không đúng hoặc đã hết hạn.'], 'emailChange');
            }
        }

        try {
            $code = $codes->issueForNewEmail($user, $newEmail);
        } catch (Throwable $e) {
            report($e);
            $code = null;
        }

        if ($code === null) {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Vui lòng chờ một lát trước khi yêu cầu mã mới.'], 'emailChange');
        }

        Notification::route('mail', $newEmail)
            ->notify(new EmailChangeCode($code, $codes->expireMinutes(), EmailChangeCodes::PURPOSE_NEW));

        $request->session()->put([
            self::SESSION_STAGE => 'confirm_new',
            self::SESSION_NEW_EMAIL => $newEmail,
            self::SESSION_SENT_AT => now()->getTimestamp(),
        ]);

        return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
            ->with('status', 'email-code-sent');
    }

    public function confirmChange(
        Request $request,
        EmailChangeCodes $codes,
        UserAuthorization $authorization,
        PasswordResetCodes $passwordCodes,
    ): RedirectResponse {
        $user = $request->user();
        $newEmail = $request->session()->get(self::SESSION_NEW_EMAIL);
        if (! is_string($newEmail) || $newEmail === '' || $request->session()->get(self::SESSION_STAGE) !== 'confirm_new') {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors(['code' => 'Yêu cầu đổi email đã hết hạn. Vui lòng thực hiện lại.'], 'emailChange');
        }

        $request->merge(['code' => preg_replace('/\D+/', '', (string) $request->input('code'))]);
        $validator = Validator::make($request->only('code'), [
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Vui lòng nhập mã xác nhận gồm 6 số.',
            'code.digits' => 'Mã xác nhận gồm 6 số không đúng hoặc đã hết hạn.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors($validator, 'emailChange');
        }

        $code = $validator->validated()['code'];
        try {
            $consumed = $codes->consumeForNewEmail($user, $newEmail, $code);
        } catch (Throwable $e) {
            report($e);
            $consumed = false;
        }

        if (! $consumed) {
            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors(['code' => 'Mã xác nhận gồm 6 số không đúng hoặc đã hết hạn.'], 'emailChange');
        }

        if (User::where('email', $newEmail)->where('_id', '!=', $user->getKey())->exists()) {
            $request->session()->forget([self::SESSION_STAGE, self::SESSION_NEW_EMAIL, self::SESSION_SENT_AT]);

            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors(['email' => 'Địa chỉ email này đã được sử dụng.'], 'emailChange');
        }

        try {
            $authorization->changeVerifiedEmail($user, $newEmail);
        } catch (MongoBulkWriteException $e) {
            if ($e->getCode() !== 11000) {
                throw $e;
            }
            $request->session()->forget([self::SESSION_STAGE, self::SESSION_NEW_EMAIL, self::SESSION_SENT_AT]);

            return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
                ->withErrors(['email' => 'Địa chỉ email này đã được sử dụng.'], 'emailChange');
        }

        $user->refresh();

        try {
            $passwordCodes->forget((string) $user->id);
        } catch (Throwable) {
            // Best-effort cleanup of any pending password reset code for the old address.
        }

        $request->session()->forget([self::SESSION_STAGE, self::SESSION_NEW_EMAIL, self::SESSION_SENT_AT]);

        return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
            ->with('status', 'email-changed')
            ->with('success', 'Địa chỉ email đã được cập nhật.');
    }

    public function cancelChange(Request $request, EmailChangeCodes $codes): RedirectResponse
    {
        try {
            $codes->forget((string) $request->user()->id);
        } catch (Throwable) {
            // Best-effort cleanup.
        }

        $request->session()->forget([self::SESSION_STAGE, self::SESSION_NEW_EMAIL, self::SESSION_SENT_AT]);

        return redirect()->route('profile.edit', ['tab' => 'bao-mat'])
            ->with('status', 'email-change-cancelled');
    }
}
