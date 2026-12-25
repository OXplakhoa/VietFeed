<?php

namespace App\Admin;

use App\Authorization\Permissions;
use App\Models\Article;
use App\Models\ArticleUnlock;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Sanction;
use App\Models\Source;
use App\Models\Story;
use App\Models\User;
use App\Moderation\ModerationAudit;
use App\Moderation\ModerationQueries;
use App\ReadingPass\UnlockLedger;
use App\StoryLens\Brief\BriefEvidence;
use App\StoryLens\Brief\Briefs;
use App\StoryLens\Brief\BriefStore;
use App\StoryProcessing\StoryPipeline;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use MongoDB\Laravel\Eloquent\Builder;
use Throwable;

/**
 * What is waiting for the signed-in admin: the counts beside the menu and the queue on "Hôm nay".
 * Every part is limited to the admin's permissions and stands alone: when one store is down its part
 * is left out and the rest of the desk still works.
 */
final class Desk
{
    private const PER_GROUP = 10;

    /** A warning is a detail of the feed; these three mean readers are missing news. */
    private const BROKEN = ['critical' => 3, 'failed' => 2, 'stale' => 1];

    private const STREAMS = [
        'timeline' => 'Cập nhật dòng thời gian Story', 'graph' => 'Cập nhật liên kết giữa các Story', 'moderation' => 'Ghi nhật ký kiểm duyệt',
    ];

    private ?array $counts = null;

    private ?Collection $sources = null;

    public function __construct(
        private ModerationQueries $moderation,
        private ModerationAudit $audit,
        private StoryPipeline $pipeline,
        private BriefStore $briefs,
    ) {}

    /** @return array{reports: int, sanctions: int, stories: int, sources: int, processing: int} */
    public function counts(): array
    {
        return $this->counts ??= [
            'reports' => $this->part(Permissions::MODERATION, fn () => $this->moderation->pendingCaseCount(), 0),
            'sanctions' => $this->part(Permissions::MODERATION, fn () => $this->moderation->pendingAppealsCount(), 0),
            'stories' => $this->part(Permissions::STORIES, fn () => $this->drafts()->count(), 0),
            'sources' => $this->part(Permissions::OPERATIONS, fn () => $this->broken()->count(), 0),
            'processing' => $this->part(Permissions::OPERATIONS, fn () => count(array_filter($this->stuck())), 0),
        ];
    }

    /** @return array{reports: Collection, sanctions: Collection, stories: Collection, sources: Collection, processing: array<string, int>} */
    public function queue(): array
    {
        return [
            'reports' => $this->part(Permissions::MODERATION, fn () => $this->reports(), collect()),
            'sanctions' => $this->part(Permissions::MODERATION, fn () => $this->appeals(), collect()),
            'stories' => $this->part(Permissions::STORIES, fn () => $this->stories(), collect()),
            'sources' => $this->part(Permissions::OPERATIONS, fn () => $this->broken()->take(self::PER_GROUP), collect()),
            'processing' => $this->part(Permissions::OPERATIONS, fn () => array_filter($this->stuck()), []),
        ];
    }

    /** @return array<string, string> */
    public static function streams(): array
    {
        return self::STREAMS;
    }

    /** @return list<string> the kinds of work that can reach this admin's queue */
    public static function duty(): array
    {
        return array_keys(array_filter([
            'báo cáo, kháng cáo' => Gate::allows(Permissions::MODERATION),
            'tóm tắt cần duyệt' => Gate::allows(Permissions::STORIES),
            'nguồn tin lỗi' => Gate::allows(Permissions::OPERATIONS),
        ]));
    }

    /** Source names and states are for the admins who look after the news or its fetching. */
    public static function showsSources(): bool
    {
        return Gate::any([Permissions::CONTENT, Permissions::OPERATIONS]);
    }

    /** @return Collection<int, Source> */
    public function sources(): Collection
    {
        return $this->sources ??= Source::orderBy('name')->get();
    }

    private function part(string $permission, callable $read, mixed $otherwise): mixed
    {
        if (! Gate::allows($permission)) {
            return $otherwise;
        }
        try {
            return $read();
        } catch (Throwable $error) {
            Log::warning('Admin desk part unavailable', ['permission' => $permission, 'exception_type' => $error::class]);

            return $otherwise;
        }
    }

    /** Pending cases in priority order, with who reported and what the author did before. */
    private function reports(): Collection
    {
        $cases = collect($this->moderation->priorityQueue(self::PER_GROUP)['cases']->items());
        $reports = Report::whereIn('comment_id', $cases->pluck('comment_id')->all())->where('status', 'pending')->orderBy('created_at')->get();
        $names = User::whereIn('_id', $reports->pluck('reporter_id')->unique()->values()->all())->get(['_id', 'name'])->pluck('name', 'id');
        $past = Sanction::whereIn('user_id', $cases->map(fn ($case) => $case->latest_report->comment_user_id)->filter()->unique()->values()->all())
            ->orderByDesc('created_at')->get()->groupBy('user_id');

        return $cases->each(function ($case) use ($reports, $names, $past) {
            $case->pending = $reports->where('comment_id', $case->comment_id)
                ->map(fn (Report $report) => (object) ['name' => $names[$report->reporter_id] ?? 'Người dùng đã xóa', 'why' => $report->reasonLabel(), 'said' => $report->description])->values();
            $case->past = $past[$case->latest_report->comment_user_id] ?? collect();
        });
    }

    private function appeals(): Collection
    {
        $sanctions = Sanction::pendingAppeals()->orderBy('appealed_at')->limit(self::PER_GROUP)->get();
        $users = User::whereIn('_id', $sanctions->pluck('user_id')->unique()->values()->all())->get()->keyBy('id');
        $reports = Report::whereIn('_id', $sanctions->pluck('report_id')->filter()->values()->all())->get()->keyBy('id');

        return $sanctions->each(function (Sanction $sanction) use ($users, $reports) {
            $sanction->setRelation('user', $users[$sanction->user_id] ?? null);
            $sanction->setRelation('report', $reports[$sanction->report_id] ?? null);
        });
    }

    /** Stories whose AI summary was written for their current version and waits for a person. */
    private function drafts(): Builder
    {
        return Story::whereNotNull('brief.candidate_id')->whereRaw(['$expr' => ['$eq' => ['$brief.story_version', ['$ifNull' => ['$version', 0]]]]]);
    }

    private function stories(): Collection
    {
        return $this->drafts()->latest()->limit(self::PER_GROUP)->get()->map(function (Story $story) {
            $candidate = $this->briefs->output($story, $story->brief['candidate_id'], 'candidate');
            $points = $candidate ? Briefs::cite($candidate['points'], BriefEvidence::read($story)) : null;

            return $points ? (object) ['story' => $story, 'candidate' => $candidate, 'points' => $points] : null;
        })->filter()->values();
    }

    private function broken(): Collection
    {
        return $this->sources()->filter(fn (Source $source) => isset(self::BROKEN[$source->health_status]))
            ->sortByDesc(fn (Source $source) => self::BROKEN[$source->health_status])->values();
    }

    /** @return array<string, int> entries given up on, by stream */
    private function stuck(): array
    {
        return [
            'timeline' => $this->pipeline->stream('timeline')->lengths()['dead_letters'],
            'graph' => $this->pipeline->stream('graph')->lengths()['dead_letters'],
            'moderation' => $this->audit->stream()->lengths()['dead_letters'],
        ];
    }

    /**
     * New today against the same hours of yesterday. Readers and Pro (`$pro`) only for admins who manage accounts.
     *
     * @return list<array{label: string, now: int, before: ?int}>
     */
    public function facts(?int $pro): array
    {
        $now = now();
        $day = $now->copy()->timezone('Asia/Ho_Chi_Minh')->startOfDay()->utc();
        $between = fn (callable $query, string $field) => [
            $query()->where($field, '>=', $day)->count(),
            $query()->where($field, '>=', $day->copy()->subDay())->where($field, '<', $now->copy()->subDay())->count(),
        ];
        $rows = [
            'Bài mới' => $between(fn () => Article::query(), 'created_at'),
            'Bình luận' => $between(fn () => Comment::query(), 'created_at'),
            'Lượt mở bài' => $between(fn () => ArticleUnlock::where('synthetic', '!=', true)->where('state', UnlockLedger::GRANTED), 'unlocked_at'),
        ];
        if ($pro !== null) {
            $rows['Người đọc mới'] = $between(fn () => User::where('synthetic', '!=', true), 'created_at');
        }
        $facts = [];
        foreach ($rows as $label => [$today, $before]) {
            $facts[] = ['label' => $label, 'now' => $today, 'before' => $before];
        }
        if ($pro !== null) {
            $facts[] = ['label' => 'Đang dùng Pro', 'now' => $pro, 'before' => null];
        }

        return $facts;
    }
}
