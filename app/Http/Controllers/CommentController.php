<?php

namespace App\Http\Controllers;

use App\Authorization\Permissions;
use App\Models\Article;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    public function store(Request $request, Article $article)
    {
        /** @var User $user */
        $user = Auth::user();

        if (! $user->canComment()) {
            $sanction = $user->blockingCommentSanction();
            $msg = 'Bạn không thể bình luận.';
            if ($sanction) {
                $msg = match ($sanction->type) {
                    'mute' => 'Bạn đang bị cấm bình luận. Hết hạn: '.$sanction->expires_at?->format('d/m/Y H:i').'.',
                    'temporary_ban' => 'Tài khoản bị hạn chế. Hết hạn: '.$sanction->expires_at?->format('d/m/Y H:i').'.',
                    'permanent_ban' => 'Tài khoản đã bị cấm vĩnh viễn.',
                    default => 'Bạn không thể bình luận.',
                };
            }

            return back()->with('error', $msg);
        }

        $request->validate([
            'body' => 'required|string|max:2000',
            // The page shows one level of replies: any other parent would store a comment nobody can see.
            'parent_id' => ['nullable', 'string', Rule::exists('mongodb.comments', '_id')->where(fn ($query) => $query
                ->where('article_id', (string) $article->id)->whereNull('parent_id')->where('is_hidden', '!=', true))],
        ]);

        $article->comments()->create([
            'user_id' => (string) Auth::id(),
            'parent_id' => $request->parent_id,
            'body' => $request->body,
        ]);

        return back()->withFragment('binh-luan')->with('success', 'Bình luận đã được đăng.');
    }

    public function update(Request $request, Comment $comment)
    {
        abort_if($comment->user_id !== (string) Auth::id(), 403);

        if (! Auth::user()->canComment()) {
            return back()->with('error', 'Tài khoản đang bị hạn chế nên bạn không thể chỉnh sửa bình luận.');
        }
        if ($comment->is_hidden) {
            return back()->with('error', 'Bình luận đã bị ẩn nên không thể chỉnh sửa.');
        }

        $request->validate(['body' => 'required|string|max:2000']);

        $comment->update(['body' => $request->body]);

        return back()->withFragment('binh-luan')->with('success', 'Bình luận đã được cập nhật.');
    }

    public function destroy(Comment $comment)
    {
        /** @var User $user */
        $user = Auth::user();

        abort_if($comment->user_id !== (string) Auth::id() && ! $user->hasPermission(Permissions::COMMENTS), 403);

        $comment->delete();

        return back()->withFragment('binh-luan')->with('success', 'Bình luận đã được xóa.');
    }
}
