<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_unverified_user_can_view_profile_and_resend_verification_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Xác minh email để mở đủ quyền')
            ->assertSee('Gửi email xác minh');

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        // Gate 9.7b: deletion is a recoverable request; the document goes at purge time.
        $this->assertSame('pending', $user->fresh()->deletion['state']);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_failed_account_deletion_reopens_the_delete_modal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'wrong'])->assertRedirect('/profile');
        $this->get('/profile')->assertOk()->assertSee("getOrCreateInstance(document.getElementById('deleteModal')).show()", false);
    }

    public function test_unverified_redirect_never_lands_on_an_api_url(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->withSession(['_previous' => ['url' => url('/api/ticker')]])
            ->get('/bookmarks')->assertRedirect(route('home'))->assertSessionHas('verify_email_required');
        $this->withSession(['_previous' => ['url' => url('/articles')]])
            ->get('/bookmarks')->assertRedirect(url('/articles'));
    }

    public function test_unverified_bookmark_toggle_returns_verify_required(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson('/bookmarks/toggle', ['article_id' => 'x'])
            ->assertForbidden()->assertJsonPath('verify_required', true);
    }
}
