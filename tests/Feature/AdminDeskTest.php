<?php

namespace Tests\Feature;

use App\Authorization\Permissions;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Sanction;
use App\Models\Source;
use App\Moderation\ModerationCases;
use App\Moderation\ModerationException;
use App\Moderation\ModerationQueries;
use App\Moderation\ModerationService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ModerationFixtures;
use Tests\TestCase;

/** The admin desk: hide and restore a comment directly, take a decision back, and see only one's own work. */
class AdminDeskTest extends TestCase
{
    use ModerationFixtures;

    private function events(string $commentId): array
    {
        $case = DB::connection('mongodb')->table('moderation_cases')->where('comment_id', $commentId)->first();

        return array_column(json_decode(json_encode($case->events), true), 'type');
    }

    public function test_comments_are_hidden_and_restored_directly_and_every_time_is_logged(): void
    {
        $admin = $this->admin();
        [$one, $two] = [$this->comment($author = $this->user(), $article = $this->article(), 'Một'), $this->comment($author, $article, 'Hai')];

        $hidden = $this->actingAs($admin)->postJson(route('admin.comments.visibility'), ['ids' => [$one->id, $two->id], 'hidden' => 1])
            ->assertOk()->assertJsonPath('message', 'Đã ẩn 2 bình luận.');
        $this->assertTrue($one->fresh()->is_hidden && $two->fresh()->is_hidden);
        $this->assertSame(0, Sanction::count());
        $this->postJson(route('admin.comments.visibility'), ['ids' => [$one->id], 'hidden' => 1])->assertUnprocessable();

        $this->postJson($hidden->json('undo.url'), $hidden->json('undo.data'))->assertOk();
        $this->assertFalse($one->fresh()->is_hidden || $two->fresh()->is_hidden);
        $this->assertSame(['COMMENT_HIDDEN', 'COMMENT_UNHIDDEN'], $this->events($one->id));
        $this->assertNull(DB::connection('mongodb')->table('comments')->where('_id', $one->id)->first()->hide_log ?? null);
        // Nobody reported it, so the review queue stays empty.
        $this->assertSame(0, app(ModerationQueries::class)->pendingCaseCount());
    }

    public function test_a_comment_hidden_by_a_sanction_returns_only_with_that_sanction(): void
    {
        $admin = $this->admin();
        $comment = $this->comment($author = $this->user(), $this->article());
        $report = $this->report($this->user(), $comment);
        $this->actingAs($admin)->putJson(route('admin.reports.update', $report), ['status' => 'warning', 'reason' => 'Xúc phạm', 'hide_comment' => 1])->assertOk();

        $this->postJson(route('admin.comments.visibility'), ['ids' => [$comment->id], 'hidden' => 0])->assertUnprocessable();
        $this->assertTrue($comment->fresh()->is_hidden);
    }

    public function test_a_sanction_takes_over_a_comment_an_admin_had_already_hidden(): void
    {
        [$admin, $service] = [$this->admin(), app(ModerationService::class)];
        [$direct, $reported] = [$this->comment($author = $this->user(), $article = $this->article()), $this->comment($author, $article)];
        $first = $this->report($this->user(), $direct);
        $service->hideComment($admin, $direct, null);

        // Hidden through a report while another reader's report was being written.
        $old = $this->report($this->user(), $reported);
        $undo = $this->actingAs($admin)->putJson(route('admin.reports.update', $old), ['status' => 'hide'])->assertOk();
        $second = Report::create(['reporter_id' => (string) $this->user()->id, 'comment_id' => (string) $reported->id, 'reason' => 'spam', 'status' => 'pending',
            'comment_body' => $reported->body, 'comment_user_id' => (string) $author->id, 'comment_article_id' => (string) $article->id]);

        foreach ([[$direct, $first], [$reported, $second]] as [$comment, $report]) {
            $sanction = $service->issueSanction($admin, $author, 'mute', 'Lý do', 3, (string) $report->id, true);
            $this->assertSame((string) $sanction->id, $comment->fresh()->hidden_by_sanction_id);

            $this->postJson(route('admin.comments.visibility'), ['ids' => [$comment->id], 'hidden' => 0])->assertUnprocessable();
            if ($comment->is($reported)) {
                $this->postJson($undo->json('undo.url'), $undo->json('undo.data'))->assertUnprocessable();
            }
            $service->repair();
            $this->assertTrue($comment->fresh()->is_hidden);

            $service->revokeSanction($admin, $sanction, null);
            $this->assertFalse($comment->fresh()->is_hidden);
        }
    }

    public function test_undoing_a_sanction_never_publishes_a_comment_that_was_already_hidden(): void
    {
        [$admin, $service] = [$this->admin(), app(ModerationService::class)];
        $report = $this->report($this->user(), $comment = $this->comment($this->user(), $this->article()));
        $service->hideComment($admin, $comment, null);
        $url = route('admin.reports.update', $report);
        $mute = ['status' => 'mute', 'reason' => 'Lý do', 'hide_comment' => 1];

        $undo = $this->actingAs($this->admin())->putJson($url, $mute)->assertOk();
        $this->postJson($undo->json('undo.url'), $undo->json('undo.data'))->assertOk();
        $service->repair();
        $this->assertTrue($comment->fresh()->is_hidden);
        $this->assertNull($comment->fresh()->hidden_by_sanction_id);
        $this->assertNotContains('COMMENT_UNHIDDEN', array_column(json_decode(json_encode(Sanction::first()->events), true), 'type'));

        // It is an ordinary direct hide again: shown by hand, then hidden by a new sanction whose undo shows it.
        $service->restoreComment($admin, $comment->fresh(), null);
        $undo = $this->putJson($url, $mute)->assertOk();
        $this->assertTrue($comment->fresh()->is_hidden);
        $this->postJson($undo->json('undo.url'), $undo->json('undo.data'))->assertOk();
        $this->assertFalse($comment->fresh()->is_hidden);
    }

    public function test_only_hiding_a_deleted_comment_is_refused_and_the_report_keeps_waiting(): void
    {
        $report = $this->report($this->user(), $comment = $this->comment($this->user(), $this->article()));
        $comment->delete();

        $this->actingAs($this->admin())->get(route('admin.reports.show', $report))->assertOk()
            ->assertSee('value="dismissed"', false)->assertDontSee('value="hide"', false);
        $this->putJson(route('admin.reports.update', $report), ['status' => 'hide'])->assertUnprocessable();
        $this->assertSame('pending', $report->fresh()->status);
    }

    public function test_a_log_entry_lost_between_the_two_writes_is_finished_by_repair(): void
    {
        $comment = $this->comment($this->user(), $this->article());
        DB::connection('mongodb')->getCollection('comments')->updateOne(['_id' => $comment->id], ['$set' => ['is_hidden' => true, 'hide_log' => [[
            'event_id' => '019b0000-0000-7000-8000-000000000001', 'type' => 'COMMENT_HIDDEN', 'actor_id' => (string) $this->admin()->id,
            'note' => null, 'occurred_at' => '2026-12-24T01:00:00.000Z',
        ]]]]);

        app(ModerationService::class)->repair();
        app(ModerationService::class)->repair();

        $this->assertSame(['COMMENT_HIDDEN'], $this->events($comment->id));
    }

    public function test_every_decision_can_be_taken_back_and_decided_again(): void
    {
        $admin = $this->admin();
        $article = $this->article();
        foreach (['dismissed' => 'CASE_DISMISSED', 'hide' => 'CASE_ACTIONED', 'mute' => null] as $status => $event) {
            $comment = $this->comment($author = $this->user(), $article);
            $first = $this->report($this->user(), $comment);
            $second = $this->report($this->user(), $comment);

            $done = $this->actingAs($admin)->putJson(route('admin.reports.update', $first), ['status' => $status, 'reason' => 'Lý do', 'duration_days' => 3, 'hide_comment' => 1])->assertOk();
            $this->assertNotSame('pending', $second->fresh()->status, $status);
            $this->assertSame($status !== 'dismissed', $comment->fresh()->is_hidden, $status);

            $this->postJson($done->json('undo.url'), $done->json('undo.data'))->assertOk();
            $this->assertFalse($comment->fresh()->is_hidden, $status);
            $this->assertSame(['pending', 'pending'], [$first->fresh()->status, $second->fresh()->status], $status);
            $this->assertNull($first->fresh()->decided_at, $status);
            $this->assertFalse($author->fresh()->isMuted(), $status);
            $this->assertSame(1, app(ModerationQueries::class)->pendingCaseCount(), $status);
            $this->postJson($done->json('undo.url'), $done->json('undo.data'))->assertUnprocessable();

            // The next decision covers both reports again and the log keeps every step.
            $this->putJson(route('admin.reports.update', $second), ['status' => 'false_report'])->assertOk();
            $this->assertSame(['false_report', 'false_report'], [$first->fresh()->status, $second->fresh()->status], $status);
            $events = $this->events($comment->id);
            $this->assertContains('CASE_REOPENED', $events, $status);
            $this->assertSame('CASE_FALSE_REPORT', end($events), $status);
            if ($event) {
                $this->assertContains($event, $events);
            }
        }
    }

    public function test_an_appealed_sanction_is_not_taken_back_from_the_report(): void
    {
        $admin = $this->admin();
        $report = $this->report($this->user(), $this->comment($author = $this->user(), $this->article()));
        $done = $this->actingAs($admin)->putJson(route('admin.reports.update', $report), ['status' => 'mute', 'reason' => 'Lý do'])->assertOk();
        app(ModerationService::class)->submitAppeal($author, Sanction::first(), 'Mình không có ý đó');

        $this->postJson($done->json('undo.url'), $done->json('undo.data'))->assertUnprocessable();
        $this->assertNull(Sanction::first()->revoked_at);
        $this->assertSame('actioned', Report::find($report->id)->status);
    }

    public function test_an_old_undo_never_takes_back_a_newer_decision_of_another_admin(): void
    {
        [$first, $second] = [$this->admin(), $this->admin()];
        $report = $this->report($this->user(), $comment = $this->comment($author = $this->user(), $this->article()));
        $url = route('admin.reports.update', $report);

        $old = $this->actingAs($first)->putJson($url, ['status' => 'dismissed'])->assertOk();
        $this->actingAs($second)->postJson($old->json('undo.url'), $old->json('undo.data'))->assertOk();
        $this->putJson($url, ['status' => 'mute', 'reason' => 'Đe dọa', 'hide_comment' => 1])->assertOk();

        $this->actingAs($first)->postJson($old->json('undo.url'), $old->json('undo.data'))->assertUnprocessable();
        $this->assertTrue($author->fresh()->isMuted() && $comment->fresh()->is_hidden);
    }

    public function test_repair_finishes_a_hide_and_an_undo_that_were_interrupted(): void
    {
        [$admin, $service, $cases] = [$this->admin(), app(ModerationService::class), app(ModerationCases::class)];
        $report = $this->report($this->user(), $comment = $this->comment($this->user(), $this->article()));
        $service->hideReported($admin, $report, null);
        $caseId = (string) $report->fresh()->case_id;
        $opId = $service->ownDecision($admin, $report);

        // Stopped after the comment was hidden and before the outcome was recorded.
        $cases->collection()->updateOne(['_id' => $caseId], ['$set' => ['decisions.0.hide_state' => 'requested']]);
        $service->repair();
        $this->assertSame('applied', $cases->decision($caseId, $opId)['hide_state']);

        // Stopped after the case was reopened and before the comment was shown.
        $cases->reopen($caseId, $opId, (string) $admin->id, null);
        $this->assertTrue($comment->fresh()->is_hidden);
        $service->repair();
        $this->assertFalse($comment->fresh()->is_hidden);
        $this->assertSame(['CASE_ACTIONED', 'COMMENT_HIDDEN', 'CASE_REOPENED', 'COMMENT_UNHIDDEN'], array_slice($this->events($comment->id), 1));
    }

    public function test_an_undo_keeps_reports_filed_since_and_reports_a_late_write_closed_again(): void
    {
        [$admin, $service, $queries] = [$this->admin(), app(ModerationService::class), app(ModerationQueries::class)];
        $first = $this->report($this->user(), $comment = $this->comment($author = $this->user(), $this->article()));
        $service->issueSanction($admin, $author, 'mute', 'Lý do', 3, (string) $first->id);
        $closed = $first->fresh();
        $second = $this->report($this->user(), $comment);

        $service->undoDecision($admin, $first, $service->ownDecision($admin, $first), null);
        $this->assertFalse($author->fresh()->isMuted());
        $this->assertSame([1, 2], [$queries->pendingCaseCount(), app(ModerationCases::class)->find((string) $closed->case_id)['pending_count']]);

        // A request that was still writing the decision when it was taken back.
        Report::where('_id', $first->id)->update(['status' => 'actioned', 'decided_at' => $closed->decided_at]);
        $service->repair();
        $this->assertSame('pending', $first->fresh()->status);

        $this->assertSame(2, $service->resolveCase($admin, $second->fresh(), 'dismissed', null));
        $this->assertSame(['dismissed', 'dismissed'], [$first->fresh()->status, $second->fresh()->status]);
    }

    public function test_an_appeal_sent_while_the_sanction_is_being_taken_back_wins(): void
    {
        [$admin, $service] = [$this->admin(), app(ModerationService::class)];
        $report = $this->report($this->user(), $this->comment($author = $this->user(), $this->article()));
        $read = $service->issueSanction($admin, $author, 'mute', 'Lý do', 3, (string) $report->id);
        $service->submitAppeal($author, Sanction::find($read->id), 'Mình không có ý đó');

        try {
            $service->revokeSanction($admin, $read, null, undo: true);
            $this->fail('The appealed sanction was lifted.');
        } catch (ModerationException) {
            $this->assertNull(Sanction::find($read->id)->revoked_at);
        }
    }

    public function test_switching_a_source_sets_the_state_asked_for(): void
    {
        $this->article();
        $source = Source::first();
        $url = route('admin.sources.toggle-active', $source);

        $off = $this->actingAs($this->admin())->patchJson($url, ['active' => 0])->assertOk();
        $this->assertFalse($source->fresh()->is_active);
        $this->patchJson($url, ['active' => 1])->assertOk(); // another admin turned it on again
        $this->patchJson($off->json('undo.url'), $off->json('undo.data'))->assertOk();
        $this->assertTrue($source->fresh()->is_active);
    }

    public function test_today_shows_only_the_work_the_admin_may_do(): void
    {
        $report = $this->report($this->user(), $this->comment($this->user(), $this->article(), 'Bình luận đang chờ xử lý'));

        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Bình luận đang chờ xử lý')->assertSee(route('admin.reports.update', $report), false);
        $writer = $this->user(['role' => 'admin', 'permissions' => [Permissions::CONTENT]]);
        $this->actingAs($writer)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Bình luận đang chờ xử lý')->assertDontSee(route('admin.reports.index'), false);
    }

    public function test_figures_follow_the_permissions_of_the_admin(): void
    {
        $this->article();
        Source::query()->update(['name' => 'Báo Mẫu']);
        $accounts = ['admin.dashboard' => ['Người đọc mới', 'Đang dùng Pro'], 'admin.figures' => ['Tài khoản mới trong 30 ngày', 'Đang dùng Pro']];
        $everyone = ['admin.dashboard' => ['Bài mới', 'Bình luận', 'Lượt mở bài'], 'admin.figures' => ['Bài viết', 'Bình luận', 'Lượt mở bài hôm nay']];
        // permission => [sees accounts, sees sources]
        $cases = [Permissions::USERS => [true, false], Permissions::CONTENT => [false, true], Permissions::OPERATIONS => [false, true], Permissions::COMMENTS => [false, false], 'super' => [true, true]];

        foreach ($cases as $permission => [$seesAccounts, $seesSources]) {
            $this->actingAs($this->user($permission === 'super' ? ['role' => 'super_admin'] : ['role' => 'admin', 'permissions' => [$permission]]));
            foreach (['admin.dashboard', 'admin.figures'] as $page) {
                $response = $this->get(route($page))->assertOk()->assertSee($everyone[$page]);
                foreach ($accounts[$page] as $text) {
                    $seesAccounts ? $response->assertSee($text) : $response->assertDontSee($text);
                }
                $seesSources ? $response->assertSee('Báo Mẫu') : $response->assertDontSee('Báo Mẫu');
            }
        }
    }

    public function test_quick_find_returns_only_what_the_admin_may_open(): void
    {
        $this->article();
        $this->user(['name' => 'Bài Văn Test']);
        $writer = $this->user(['role' => 'admin', 'permissions' => [Permissions::CONTENT]]);

        $this->actingAs($writer)->getJson(route('admin.find', ['q' => 'bài']))->assertOk()
            ->assertJsonPath('0.kind', 'Bài viết')->assertJsonCount(1);
        $this->actingAs($this->admin())->getJson(route('admin.find', ['q' => 'bài']))->assertJsonCount(2);
    }

    public function test_quick_find_ignores_accents_and_reads_symbols_as_text(): void
    {
        $category = Category::create(['name' => 'Fixture', 'slug' => 'fixture', 'is_active' => true]);
        foreach (['Báo Lỗi', "Ba\u{301}o Lo\u{302}\u{303}i 2", 'Döner (Đức)'] as $name) { // the second one is written with separate accent marks
            Source::create(['name' => $name, 'url' => 'https://example.test', 'feed_url' => 'https://example.test/'.md5($name), 'category_id' => $category->id, 'is_active' => true]);
        }
        $this->actingAs($this->admin());
        foreach (['bao loi' => 2, 'BÁO LỖI' => 2, 'döner (duc' => 1, 'b.o' => 0] as $q => $found) {
            $this->getJson(route('admin.find', ['q' => $q]))->assertOk()->assertJsonCount($found);
        }
    }

    public function test_an_admin_without_any_area_is_told_whom_to_ask(): void
    {
        $this->user(['name' => 'Trưởng Nhóm', 'role' => 'super_admin']);
        $this->actingAs($this->user(['role' => 'admin', 'permissions' => []]))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Bạn chưa được giao phần nào')->assertSee('Trưởng Nhóm')->assertDontSee('Xong hết việc rồi');
    }

    public function test_the_reason_for_other_is_left_for_the_admin_to_write(): void
    {
        $comment = $this->comment($this->user(), $this->article(), 'Lạc đề');
        $report = $this->report($this->user(), $comment, ['reason' => 'other']);
        $this->actingAs($this->admin())->get(route('admin.reports.show', $report))->assertOk()
            ->assertSee('name="reason"', false)->assertDontSee('Khác: bình luận');
    }
}
