<?php

namespace App\Study;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Source;
use App\Support\StudyText;
use Illuminate\Support\Facades\Cache;

/** The papers on the newsstand at /hoc, each with its newest articles. Articles open on the publisher's own site. */
final class Newsstand
{
    private const EDITIONS = ['ja' => Edition::NHAT_BAN, 'en' => Edition::QUOC_TE];

    private const ARTICLES = 5;

    /** Live blogs, clips and set lists have no text to study. */
    private const NOT_TEXT = '#/(?:live|videos?|iplayer|sounds|podcasts?|briefing|interactive)/|undefined/?$#i';

    private const NOT_TEXT_TITLE = '/^【(?:動画|曲目一覧|ライブ|訂正)|\bin pictures\b|[–-] live$/iu';

    /** @return list<array{key: string, name: string, lang: string, random: bool, articles: list<array{id: string, title: string, url: string, category: ?string, date: string, minutes: ?int}>}> */
    public function papers(): array
    {
        return Cache::remember('study:newsstand:v1', now()->addMinutes(10), $this->build(...));
    }

    /** The name a paper prints on its front page. */
    public function nameOf(string $publisher): string
    {
        foreach (config('study.newsstand') as $names) {
            if (isset($names[$publisher])) {
                return $names[$publisher];
            }
        }

        return $publisher;
    }

    private function build(): array
    {
        $papers = [];
        foreach (config('study.newsstand') as $lang => $names) {
            $sources = Source::active()->ofEdition(self::EDITIONS[$lang])->get(['_id', 'name'])->groupBy('publisher');
            foreach ($names as $publisher => $name) {
                $articles = isset($sources[$publisher]) ? $this->articles($sources[$publisher]->modelKeys()) : [];
                if ($articles !== []) {
                    $papers[] = [
                        'key' => str($publisher)->slug()->toString(), 'name' => $name, 'lang' => $lang,
                        'random' => ! in_array($publisher, config('study.newsstand_not_random'), true), 'articles' => $articles,
                    ];
                }
            }
        }

        return $papers;
    }

    private function articles(array $sourceIds): array
    {
        return Article::with('category')
            ->whereIn('source_id', array_map(strval(...), $sourceIds))
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->limit(self::ARTICLES * 6)
            ->get(['_id', 'title', 'original_url', 'category_id', 'published_at', 'reading_minutes'])
            ->filter(fn (Article $article): bool => StudyText::normalizeUrl($article->original_url) !== null
                && ! preg_match(self::NOT_TEXT, (string) $article->original_url)
                && ! preg_match(self::NOT_TEXT_TITLE, (string) $article->title))
            ->unique('title')
            ->take(self::ARTICLES)
            ->map(fn (Article $article): array => [
                'id' => (string) $article->id,
                'title' => $article->title,
                'url' => $article->original_url,
                'category' => $article->category?->name,
                'date' => $article->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m'),
                'minutes' => $article->reading_minutes ?: null,
            ])
            ->values()
            ->all();
    }
}
