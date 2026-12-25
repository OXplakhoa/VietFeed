<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\User;
use App\Moderation\ModerationException;
use App\Moderation\ModerationQueries;
use App\Moderation\ModerationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ReportController extends Controller
{
    use Answers;

    private const SANCTIONS = ['warning', 'mute', 'temporary_ban', 'permanent_ban'];

    public function index(Request $request, ModerationQueries $queries)
    {
        $request->validate([
            'status' => 'nullable|in:'.implode(',', Report::STATUSES),
            'reason' => 'nullable|in:'.implode(',', Report::REASONS),
            'q' => 'nullable|string|max:200',
            'view' => 'nullable|in:queue',
        ]);

        $queueSource = null;
        if ($request->input('view') === 'queue') {
            // Gate 9b: pending cases by priority from the Redis review queue (MongoDB fallback).
            ['cases' => $cases, 'source' => $queueSource] = $queries->priorityQueue();
            $cases->withQueryString();
        } else {
            $cases = $queries->inbox($request->input('status'), $request->input('reason'), $request->input('q'))->withQueryString();
        }
        $pendingCount = $queries->pendingCaseCount();

        return view('admin.reports.index', compact('cases', 'pendingCount', 'queueSource'));
    }

    public function show(string $report, ModerationQueries $queries)
    {
        $found = $queries->findReport($report);
        abort_if($found === null, 404);

        return view('admin.reports.show', $queries->caseFor($found));
    }

    /** Decide a pending case: no violation, a false report, only hide the comment, or sanction its author. */
    public function update(Request $request, string $report, ModerationService $moderation, ModerationQueries $queries)
    {
        $found = $queries->findReport($report);
        abort_if($found === null, 404);
        $data = $request->validate([
            'status' => 'required|in:dismissed,false_report,hide,'.implode(',', self::SANCTIONS),
            'reason' => 'nullable|required_if:status,'.implode(',', self::SANCTIONS).'|string|max:2000',
            'duration_days' => 'nullable|integer|min:1|max:365',
            'hide_comment' => 'nullable|boolean',
            'note' => 'nullable|string|max:2000',
        ], ['reason.required_if' => 'Hãy ghi lý do gửi cho người viết.']);
        $status = $data['status'];
        $note = $data['note'] ?? null;

        try {
            if (in_array($status, self::SANCTIONS, true)) {
                $target = User::find($found->comment_user_id) ?? throw new ModerationException('Tài khoản của người viết không còn tồn tại.');
                $moderation->issueSanction($request->user(), $target, $status, $data['reason'],
                    isset($data['duration_days']) ? (int) $data['duration_days'] : null, (string) $found->id, (bool) ($data['hide_comment'] ?? false), $note);
            } elseif ($status === 'hide') {
                $moderation->hideReported($request->user(), $found, $note);
            } else {
                $moderation->resolveCase($request->user(), $found, $status, $note);
            }
        } catch (ModerationException $e) {
            return $this->refused($request, $e->getMessage());
        } catch (\Throwable $error) {
            Log::warning('Report decision failed', ['exception_type' => $error::class]);

            return $this->refused($request, 'Chưa lưu được quyết định. Vui lòng thử lại.');
        }

        $message = [
            'dismissed' => 'Đã bỏ qua báo cáo.', 'false_report' => 'Đã đánh dấu báo cáo sai.', 'hide' => 'Đã ẩn bình luận.',
            'warning' => 'Đã cảnh cáo người viết.', 'mute' => 'Đã cấm người viết bình luận.',
            'temporary_ban' => 'Đã cấm tạm thời người viết.', 'permanent_ban' => 'Đã cấm vĩnh viễn người viết.',
        ][$status];

        $opId = $moderation->ownDecision($request->user(), $found);

        return $this->done($request, $message, $opId ? ['url' => route('admin.reports.undo', $found), 'data' => ['decision' => $opId]] : null);
    }

    /** Take the named decision back, if it is still the latest one: the reports are waiting again. Recorded as its own entry in the log. */
    public function undo(Request $request, string $report, ModerationService $moderation, ModerationQueries $queries)
    {
        $found = $queries->findReport($report);
        abort_if($found === null, 404);
        $data = $request->validate(['decision' => 'required|uuid']);

        try {
            $moderation->undoDecision($request->user(), $found, $data['decision'], null);
        } catch (ModerationException $e) {
            return $this->refused($request, $e->getMessage());
        }

        return $this->done($request, 'Đã hoàn tác, báo cáo đang chờ xử lý lại.');
    }
}
