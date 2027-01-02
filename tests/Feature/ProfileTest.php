<?php

namespace Tests\Feature;

use App\Accounts\AccountDeletionCode;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Source;
use App\Models\User;
use App\Notifications\AccountEmailChanged;
use App\Notifications\EmailChangeCode;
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

    public function test_profile_update_no_longer_changes_email(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'changed@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertNotNull($user->email_verified_at);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Updated Again',
                '_tab' => 'ho-so',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile?tab=ho-so');

        $this->assertSame('Updated Again', $user->fresh()->name);
    }

    public function test_all_profile_tabs_render_for_normal_user(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe', 'is_active' => true]);
        $source = Source::create([
            'name' => 'VnExpress',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss',
            'category_id' => (string) $category->id,
            'is_active' => true,
        ]);
        $article = Article::create([
            'source_id' => (string) $source->id,
            'category_id' => (string) $category->id,
            'title' => 'Bài viết công nghệ',
            'slug' => 'bai-viet-cong-nghe',
            'description' => 'Mô tả bài viết',
            'original_url' => 'https://vnexpress.net/bai-viet-cong-nghe',
            'published_at' => now(),
        ]);
        Bookmark::create(['user_id' => (string) $user->id, 'article_id' => (string) $article->id]);
        Boost::create(['user_id' => (string) $user->id, 'article_id' => (string) $article->id]);
        Comment::create(['user_id' => (string) $user->id, 'article_id' => (string) $article->id, 'body' => 'Bình luận Gu đọc']);

        foreach (['tong-quan', 'ho-so', 'bao-mat', 'hoat-dong', 'goi-pro', 'so-thich', 'nguy-hiem'] as $tab) {
            $response = $this->actingAs($user)
                ->get('/profile?tab='.$tab)
                ->assertOk();

            if ($tab === 'tong-quan') {
                $response->assertSee('Công nghệ');
                $this->assertFalse(str_contains(mb_strtolower($response->getContent()), 'sắp ra mắt'));
            }
        }
    }

    public function test_activity_tab_lists_only_readers_own_comments(): void
    {
        $reader = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su', 'is_active' => true]);
        $source = Source::create([
            'name' => 'Tuổi Trẻ',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss',
            'category_id' => (string) $category->id,
            'is_active' => true,
        ]);
        $article = Article::create([
            'source_id' => (string) $source->id,
            'category_id' => (string) $category->id,
            'title' => 'Bài viết thời sự',
            'slug' => 'bai-viet-thoi-su',
            'description' => 'Mô tả bài viết',
            'original_url' => 'https://tuoitre.vn/bai-viet-thoi-su',
            'published_at' => now(),
        ]);

        $ownComment = Comment::create([
            'user_id' => (string) $reader->id,
            'article_id' => (string) $article->id,
            'body' => 'Bình luận của chính độc giả',
        ]);
        $otherComment = Comment::create([
            'user_id' => (string) $otherUser->id,
            'article_id' => (string) $article->id,
            'body' => 'Bình luận của người khác không được hiển thị',
        ]);
        $reportedComment = Comment::create([
            'user_id' => (string) $otherUser->id,
            'article_id' => (string) $article->id,
            'body' => 'Bình luận bị độc giả báo cáo',
        ]);

        Report::create([
            'reporter_id' => (string) $reader->id,
            'comment_id' => (string) $reportedComment->id,
            'reason' => 'spam',
            'description' => 'Báo cáo của độc giả',
            'status' => 'pending',
            'comment_body' => $reportedComment->body,
            'comment_user_id' => (string) $otherUser->id,
            'comment_article_id' => (string) $article->id,
        ]);
        Report::create([
            'reporter_id' => (string) $otherUser->id,
            'comment_id' => (string) $ownComment->id,
            'reason' => 'harassment',
            'description' => 'Báo cáo của người khác',
            'status' => 'pending',
            'comment_body' => $ownComment->body,
            'comment_user_id' => (string) $reader->id,
            'comment_article_id' => (string) $article->id,
        ]);

        $this->actingAs($reader)
            ->get('/profile?tab=hoat-dong')
            ->assertOk()
            ->assertSee($ownComment->body)
            ->assertDontSee($otherComment->body)
            ->assertSee('Spam / quảng cáo')
            ->assertDontSee('Quấy rối / đe dọa');
    }

    public function test_email_change_requires_code_from_new_address_and_notifies_old_address(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $oldEmail = $user->email;
        $newEmail = 'new-reader@example.com';

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/request', [
                'current_password' => 'wrong-password',
                'email' => $newEmail,
            ])
            ->assertSessionHasErrorsIn('emailChange', 'current_password');

        Notification::assertNothingSent();
        $this->assertSame($oldEmail, $user->fresh()->email);

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/request', [
                'current_password' => 'password',
                'email' => $newEmail,
            ])
            ->assertSessionHasNoErrors();

        $code = null;
        Notification::assertSentOnDemand(EmailChangeCode::class, function (EmailChangeCode $notification, array $channels, object $notifiable) use (&$code, $newEmail): bool {
            if ($notification->purpose !== 'new' || ($notifiable->routes['mail'] ?? null) !== $newEmail) {
                return false;
            }

            $code = $notification->code;

            return true;
        });

        $this->assertNotNull($code);
        $this->assertSame($oldEmail, $user->fresh()->email);

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/confirm', [
                'code' => $code,
            ])
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame($newEmail, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);

        Notification::assertSentOnDemand(AccountEmailChanged::class, function (AccountEmailChanged $notification, array $channels, object $notifiable) use ($oldEmail): bool {
            return ($notifiable->routes['mail'] ?? null) === $oldEmail;
        });
    }

    public function test_wrong_or_expired_email_change_code_does_not_change_email(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $oldEmail = $user->email;
        $newEmail = 'expired-check@example.com';

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/request', [
                'current_password' => 'password',
                'email' => $newEmail,
            ])
            ->assertSessionHasNoErrors();

        $code = null;
        Notification::assertSentOnDemand(EmailChangeCode::class, function (EmailChangeCode $notification, array $channels, object $notifiable) use (&$code, $newEmail): bool {
            if ($notification->purpose !== 'new' || ($notifiable->routes['mail'] ?? null) !== $newEmail) {
                return false;
            }

            $code = $notification->code;

            return true;
        });

        $this->assertNotNull($code);

        $wrongCode = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/confirm', [
                'code' => $wrongCode,
            ])
            ->assertSessionHasErrorsIn('emailChange', 'code');

        $this->assertSame($oldEmail, $user->fresh()->email);

        $this->travel(11)->minutes();

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/confirm', [
                'code' => $code,
            ])
            ->assertSessionHasErrorsIn('emailChange', 'code');

        $this->assertSame($oldEmail, $user->fresh()->email);
    }

    public function test_google_only_user_confirms_old_address_before_changing_email(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'google_id' => 'google-123',
            'has_password' => false,
        ]);
        $oldEmail = $user->email;
        $newEmail = 'google-new@example.com';

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/request', [
                'old_code' => '000000',
                'email' => $newEmail,
            ])
            ->assertSessionHasErrorsIn('emailChange', 'old_code');

        $this->assertSame($oldEmail, $user->fresh()->email);
        Notification::assertNothingSent();

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/old-code')
            ->assertSessionHasNoErrors();

        $oldCode = null;
        Notification::assertSentOnDemand(EmailChangeCode::class, function (EmailChangeCode $notification, array $channels, object $notifiable) use (&$oldCode, $oldEmail): bool {
            if ($notification->purpose !== 'old' || ($notifiable->routes['mail'] ?? null) !== $oldEmail) {
                return false;
            }

            $oldCode = $notification->code;

            return true;
        });

        $this->assertNotNull($oldCode);

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/request', [
                'old_code' => $oldCode,
                'email' => $newEmail,
            ])
            ->assertSessionHasNoErrors();

        $newCode = null;
        Notification::assertSentOnDemand(EmailChangeCode::class, function (EmailChangeCode $notification, array $channels, object $notifiable) use (&$newCode, $newEmail): bool {
            if ($notification->purpose !== 'new' || ($notifiable->routes['mail'] ?? null) !== $newEmail) {
                return false;
            }

            $newCode = $notification->code;

            return true;
        });

        $this->assertNotNull($newCode);
        $this->assertSame($oldEmail, $user->fresh()->email);

        $this->actingAs($user)
            ->from('/profile?tab=bao-mat')
            ->post('/profile/email/confirm', [
                'code' => $newCode,
            ])
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame($newEmail, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);

        Notification::assertSentOnDemand(AccountEmailChanged::class, function (AccountEmailChanged $notification, array $channels, object $notifiable) use ($oldEmail): bool {
            return ($notifiable->routes['mail'] ?? null) === $oldEmail;
        });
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
        // How to get the account back must not vanish with the toast's timer.
        $this->get('/')->assertSee('<p id="vf-flash" hidden data-stays>', false);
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

    public function test_google_only_user_deletes_the_account_with_an_emailed_code(): void
    {
        Notification::fake();
        $user = User::factory()->create(['google_id' => 'google-123', 'has_password' => false]);
        $danger = route('profile.edit', ['tab' => 'nguy-hiem']);

        // A code mailed for an email change must not delete the account.
        $this->actingAs($user)->post('/profile/email/old-code')->assertSessionHasNoErrors();
        $emailCode = null;
        Notification::assertSentOnDemand(EmailChangeCode::class, function (EmailChangeCode $n) use (&$emailCode): bool {
            return ($emailCode = $n->code) !== '';
        });
        $this->post('/profile/deletion-code')->assertSessionHasNoErrors()->assertRedirect($danger);
        $this->get($danger)->assertOk()->assertSee('id="delete-account-code"', false)->assertDontSee('id="delete-account-password"', false)
            ->assertSee('window.vfBootstrap().then(', false);
        $code = null;
        Notification::assertSentOnDemand(AccountDeletionCode::class, function (AccountDeletionCode $n, array $channels, object $to) use (&$code, $user): bool {
            $code = $n->code;

            return $to->routes['mail'] === $user->email && str_contains((string) $n->toMail($to)->render(), $n->code);
        });

        foreach (['', $emailCode === $code ? '000000' : $emailCode] as $wrong) {
            $this->delete('/profile', ['code' => $wrong])->assertRedirect($danger)->assertSessionHasErrorsIn('userDeletion', 'code');
        }
        $this->assertNull($user->fresh()->getAttribute('deletion'));

        $this->delete('/profile', ['code' => $code])->assertRedirect('/');
        $this->assertGuest();
        $this->assertSame('pending', $user->fresh()->deletion['state']);
    }

    public function test_failed_account_deletion_reopens_the_delete_modal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'wrong'])->assertRedirect('/profile');
        $this->get('/profile')->assertOk()->assertSee('window.vfBootstrap().then(', false);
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
