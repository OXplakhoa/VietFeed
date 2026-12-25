<?php

namespace App\Http\Controllers\Admin;

use App\Authorization\Permissions;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Source;
use App\Models\User;
use App\Support\AnyAccent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Quick find (Ctrl K): people, sources and articles by name with or without accents, limited to what the admin may open. */
final class FindController extends Controller
{
    private const EACH = 6;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) ($request->validate(['q' => 'required|string|min:2|max:100'])['q'] ?? ''));
        $like = AnyAccent::regex($q);
        $found = [];
        if (Gate::allows(Permissions::USERS)) {
            foreach (User::where('synthetic', '!=', true)->where(fn ($w) => $w->where('name', 'regex', $like)->orWhere('email', 'regex', $like))->limit(self::EACH)->get() as $user) {
                $found[] = ['name' => $user->name, 'kind' => 'Tài khoản', 'url' => route('admin.users.index', ['q' => $user->email])];
            }
        }
        if (Gate::allows(Permissions::CONTENT)) {
            foreach (Source::where('name', 'regex', $like)->limit(self::EACH)->get() as $source) {
                $found[] = ['name' => $source->name, 'kind' => 'Nguồn tin', 'url' => route('admin.sources.show', $source)];
            }
            foreach (Article::where('title', 'regex', $like)->latest('published_at')->limit(self::EACH)->get(['_id', 'title']) as $article) {
                $found[] = ['name' => $article->title, 'kind' => 'Bài viết', 'url' => route('admin.articles.show', $article)];
            }
        }

        return response()->json($found);
    }
}
