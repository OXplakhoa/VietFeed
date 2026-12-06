<?php

namespace Tests\Feature\Auth;

use App\Auth\PasswordResetCodes;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_forgot_password_and_code_screens_render_and_old_links_redirect(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('Gửi mã đặt lại');
        $this->get('/reset-password/code')->assertRedirect(route('password.request'));
        $this->get('/reset-password/old-link-token')->assertRedirect(route('password.request'))
            ->assertSessionHas('status', __('passwords.link_retired'));

        $this->withSession(['password_reset.email' => 'a@example.com', 'password_reset.sent_at' => now()->getTimestamp()])
            ->get('/reset-password/code')->assertOk()
            ->assertSee('autocomplete="one-time-code"', false)->assertSee('inputmode="numeric"', false)->assertSee('Gửi lại mã');
    }

    public function test_request_mails_a_code_in_the_subject_and_stores_only_a_keyed_hash(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect(route('password.code'))->assertSessionHas('status', __('passwords.code_sent'));

        $code = $this->sentCode($user);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $mail = (new PasswordResetCode($code, 10))->toMail($user);
        $this->assertSame("$code là mã đặt lại mật khẩu VietFeed", $mail->subject);
        $stored = Redis::connection('nosql')->hgetall(PasswordResetCodes::key((string) $user->id));
        $this->assertNotEmpty($stored['h']);
        $this->assertStringNotContainsString($code, implode('|', $stored), 'the plaintext code is never stored');
        $this->assertNotSame(hash('sha256', $code), $stored['h'], 'not an unkeyed hash either');
    }

    public function test_correct_code_resets_once_rotates_sessions_and_fires_the_event(): void
    {
        Notification::fake();
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create(['remember_token' => 'remember-me']);
        $epoch = (int) $user->fresh()->api_token_epoch;
        $this->post('/forgot-password', ['email' => $user->email]);
        $code = $this->sentCode($user);

        // A password validation error neither burns the code nor flashes it into the session.
        $this->from(route('password.code'))->post('/reset-password', ['email' => $user->email, 'code' => $code, 'password' => 'brand-new-password', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.code');

        // A pasted code with a space is accepted.
        $this->reset($user, substr($code, 0, 3).' '.substr($code, 3), 'brand-new-password')
            ->assertSessionHasNoErrors()->assertRedirect(route('login'))->assertSessionHas('status', __('passwords.reset'));
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('brand-new-password', $fresh->password));
        $this->assertNotSame('remember-me', $fresh->getRawOriginal('remember_token'));
        $this->assertSame($epoch + 1, (int) $fresh->api_token_epoch);
        Event::assertDispatchedTimes(PasswordReset::class, 1);

        $this->reset($user, $code, 'second-password')->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password), 'a code is single-use');
    }

    public function test_five_wrong_codes_burn_the_code(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $code = $this->sentCode($user);
        $wrong = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);

        for ($i = 0; $i < 5; $i++) {
            $this->reset($user, $wrong)->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        }
        $this->reset($user, $code)->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertSame(0, Redis::connection('nosql')->exists(PasswordResetCodes::key((string) $user->id)));
    }

    public function test_expired_replaced_and_rebound_codes_are_rejected(): void
    {
        $codes = app(PasswordResetCodes::class);
        $user = User::factory()->create();

        // Re-issuing after the cooldown invalidates the previous code.
        $old = $codes->issue($user);
        $codes->forget((string) $user->id);
        $new = $codes->issue($user);
        $this->assertFalse($codes->consume($user, $old));

        // A code is bound to the email it was sent to.
        $user->forceFill(['email' => 'changed@example.test'])->save();
        $this->assertFalse($codes->consume($user->fresh(), $new));

        $codes->forget((string) $user->id);
        $code = $codes->issue($user->fresh());
        $this->travel(11)->minutes();
        $this->reset($user->fresh(), $code)->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_daily_budgets_stop_guessing_across_codes_and_mail_bombing(): void
    {
        $codes = app(PasswordResetCodes::class);
        $user = User::factory()->create();
        $guess = function (string $code, int $times) use ($codes, $user): void {
            $wrong = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
            for ($i = 0; $i < $times; $i++) {
                $this->assertFalse($codes->consume($user, $wrong));
            }
        };
        foreach ([5, 5, 4, 1] as $wrongAttempts) { // 15 failures over 4 codes
            $codes->forget((string) $user->id);
            $code = $codes->issue($user);
            $guess($code, $wrongAttempts);
        }
        $this->assertFalse($codes->consume($user, $code), 'the budget refuses even the right, live code');
        $codes->forget((string) $user->id);
        $this->assertNull($codes->issue($user), 'and no new code is mailed');

        $other = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $codes->forget((string) $other->id);
            $this->assertNotNull($codes->issue($other));
        }
        $codes->forget((string) $other->id);
        $this->assertNull($codes->issue($other), 'at most 5 codes per day');
    }

    public function test_unknown_and_ineligible_emails_get_the_same_response_and_no_mail(): void
    {
        Notification::fake();
        $known = User::factory()->create();
        $pending = User::factory()->create(['deletion' => ['state' => 'pending']]);
        $unverified = User::factory()->unverified()->create(['password_reset_requires_verified_email' => true]);

        $expected = $this->post('/forgot-password', ['email' => $known->email]);
        foreach (['nobody@example.com', $pending->email, $unverified->email] as $email) {
            $response = $this->post('/forgot-password', ['email' => $email]);
            $this->assertSame($expected->headers->get('Location'), $response->headers->get('Location'));
            $response->assertSessionHas('status', __('passwords.code_sent'))->assertSessionHasNoErrors();
        }
        Notification::assertSentTimes(PasswordResetCode::class, 1);
        $this->post('/forgot-password', ['email' => 'x@example.com']);
        $this->post('/forgot-password', ['email' => 'y@example.com']);
        $this->post('/forgot-password', ['email' => 'z@example.com'])->assertTooManyRequests();

        // Even a code issued before the account became ineligible cannot reset it, with the same error as a wrong code.
        $code = app(PasswordResetCodes::class)->issue($pending);
        $this->reset($pending, $code)->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        $this->reset(new User(['email' => 'nobody@example.com']), '123456')->assertSessionHasErrors(['code' => __('passwords.code_invalid')]);
        $this->assertTrue(Hash::check('password', $pending->fresh()->password));
    }

    private function sentCode(User $user): string
    {
        $code = null;
        Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    private function reset(User $user, string $code, string $password = 'new-password-1'): TestResponse
    {
        return $this->from(route('password.code'))->post('/reset-password', [
            'email' => $user->email, 'code' => $code, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }
}
