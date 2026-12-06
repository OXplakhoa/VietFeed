<?php

namespace App\Search;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use Illuminate\Support\Collection;

class OrderedArticles
{
    /** Load articles by id keeping the given (ranked) order; hidden, inactive or deleted ones are skipped. */
    public static function load(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $found = Article::with(['source', 'category'])
            ->whereIn('id', $ids)
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', Source::active()->pluck('id'))
            ->get()
            ->keyBy('id');

        return collect($ids)->map(fn ($id) => $found->get($id))->filter()->values();
    }
}
