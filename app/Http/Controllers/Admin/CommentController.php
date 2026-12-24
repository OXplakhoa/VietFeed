<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Moderation\ModerationException;
use App\Moderation\ModerationService;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    use Answers;

    /** Most comments one press can hide or show. */
    private const BULK = 50;

    public function index(Request $request)
    {
        $query = Comment::with(['user', 'article'])->latest();

        if ($request->filled('q')) {
            $q = $request->q;
            $query->where('body', 'LIKE', "%{$q}%");
        }

        $request->validate(['show' => 'nullable|in:visible,hidden']);
        if ($request->filled('show')) {
            $query->where('is_hidden', $request->input('show') === 'hidden');
        }

        $comments = $query->paginate(25)->withQueryString();

        return view('admin.comments.index', compact('comments'));
    }

    /** Hide or show comments directly, without a report or a sanction. Each one is written to the log. */
    public function visibility(Request $request, ModerationService $moderation)
    {
        $data = $request->validate([
            'ids' => 'required|array|max:'.self::BULK,
            'ids.*' => 'required|uuid|distinct',
            'hidden' => 'required|boolean',
        ]);
        $hide = (bool) $data['hidden'];
        $changed = [];
        $refused = null;
        foreach (Comment::whereIn('_id', $data['ids'])->get() as $comment) {
            try {
                $hide ? $moderation->hideComment($request->user(), $comment, null) : $moderation->restoreComment($request->user(), $comment, null);
                $changed[] = (string) $comment->id;
            } catch (ModerationException $e) {
                $refused = $e->getMessage();
            }
        }
        if ($changed === []) {
            return $this->refused($request, $refused ?? 'Bình luận này không còn tồn tại.');
        }
        $count = count($changed) === 1 ? 'bình luận' : count($changed).' bình luận';

        return $this->done($request, $hide ? "Đã ẩn $count." : "Đã hiện lại $count.",
            ['url' => route('admin.comments.visibility'), 'data' => ['ids' => $changed, 'hidden' => $hide ? 0 : 1]]);
    }

    public function destroy(Comment $comment)
    {
        $comment->delete();

        return back()->with('success', 'Đã xóa bình luận.');
    }
}
