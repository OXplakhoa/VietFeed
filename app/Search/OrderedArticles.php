<?php

namespace App\Search;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use Illuminate\Support\Collection;

class OrderedArticles
{
    /** Load articles by id keeping the given (ranked) order; hidden, inactive, deleted, or other-edition ones are skipped. */
    public static function load(array $ids, ?string $edition = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $sourceIds = Source::active()
            ->when($edition !== null && Edition::isValid($edition), fn ($q) => $q->ofEdition($edition))
            ->pluck('id');

        $found = Article::with(['source', 'category'])
            ->whereIn('id', $ids)
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', $sourceIds)
            ->get()
            ->keyBy('id');

        return collect($ids)->map(fn ($id) => $found->get($id))->filter()->values();
    }
}
