<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Content\HomeEdition;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class CategoryController extends Controller
{
    public function __construct(private HomeEdition $edition) {}

    public function show(string $slug)
    {
        $category = Category::active()->where('slug', $slug)->firstOrFail();

        $articles = Article::where('category_id', $category->id)
            ->whereIn('source_id', array_keys($this->edition->catalog()['sources']))
            ->with(['source', 'category'])
            ->latest('published_at')
            ->paginate(12);
        ArticleCounts::attach($articles->getCollection());

        /** @var User|null $user */
        $user = Auth::user();

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->toArray()
            : [];

        $boostedIds = $user
            ? $user->boosts()->pluck('article_id')->toArray()
            : [];

        $categories = Category::active()->get();

        return view('categories.show', compact('category', 'articles', 'bookmarkedIds', 'boostedIds', 'categories'));
    }
}
