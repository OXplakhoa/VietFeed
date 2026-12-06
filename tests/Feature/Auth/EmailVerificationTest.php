<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\AccountEmailChanged;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_mail_is_vietnamese_branded_and_keeps_the_signed_url(): void
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) app(Markdown::class)->render('notifications::email', $mail->data());

        $this->assertSame('Xác minh email VietFeed của bạn', $mail->subject);
        $this->assertStringContainsString('Xác minh email', $html);
        $this->assertStringContainsString('Tin tức Việt Nam, gọn và đáng tin.', $html);
        $this->assertStringContainsString('#D62839', $html);
        $this->assertStringNotContainsString('Laravel', $html);

        $this->assertStringContainsString('/verify-email/'.$user->getKey().'/', $mail->actionUrl);
        $this->assertTrue(URL::hasValidSignature(Request::create($mail->actionUrl)));
    }

    public function test_user_name_in_the_verification_mail_cannot_inject_a_markdown_link(): void
    {
        $user = User::factory()->unverified()->create(['name' => "[x](https://e.x)\n# Nhận quà"]);

        $html = (string) app(Markdown::class)->render('notifications::email', (new VerifyEmail)->toMail($user)->data());

        $this->assertStringNotContainsString('<a href="https://e.x"', $html);
        $this->assertStringContainsString('[x](https://e.x) # Nhận quà', $html, 'the name is shown literally');
    }

    public function test_account_email_changed_mail_uses_the_branded_layout(): void
    {
        $mail = (new AccountEmailChanged)->toMail(new User);
        $html = (string) app(Markdown::class)->render('notifications::email', $mail->data());

        $this->assertSame('Email tài khoản VietFeed đã thay đổi', $mail->subject);
        $this->assertStringContainsString('Tin tức Việt Nam, gọn và đáng tin.', $html);
        $this->assertStringContainsString('Xin chào!', $html);
    }
}
