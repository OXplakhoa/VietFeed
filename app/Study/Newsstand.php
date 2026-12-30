<?php

namespace App\Study;

use App\Content\Edition;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Source;
use App\Support\StudyText;
use Illuminate\Support\Facades\Cache;

/** The papers on the newsstand at /hoc, each with its newest readable or link-out articles. */
final class Newsstand
{
    private const EDITIONS = ['ja' => Edition::NHAT_BAN, 'en' => Edition::QUOC_TE];

    private const ARTICLES = 5;

    /** Large enough to reach past a freshly ingested RSS batch awaiting text fetch or non-text items. */
    private const READER_CANDIDATES = self::ARTICLES * 40;

    private const LINK_OUT_DAYS = 5;

    /** Live blogs, clips and set lists have no text to study. */
    private const NOT_TEXT = '#/(?:live|videos?|iplayer|sounds|podcasts?|briefing|interactive)/|undefined/?$#i';

    private const NOT_TEXT_TITLE = '/^【(?:動画|曲目一覧|ライブ|訂正)|\bin pictures\b|[–-] live$/iu';

    /** @return list<array{key: string, name: string, lang: string, random: bool, readable: bool, articles: list<array{id: string, title: string, url: string, read: ?string, category: ?string, date: string, minutes: ?int}>}> */
    public function papers(): array
    {
        $key = 'study:newsstand:v2:'.md5((string) json_encode([
            config('study.newsstand'),
            config('study.reader_publishers', []),
            config('study.newsstand_not_random', []),
        ]));

        return Cache::remember($key, now()->addMinutes(10), $this->build(...));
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

    /**
     * Paper metadata if a source's articles may be shown in the public reader, else null.
     *
     * @return ?array{key: string, name: string, lang: string}
     */
    public function readablePaperFor(?Source $source): ?array
    {
        if ($source === null || ! $source->is_active) {
            return null;
        }

        $lang = array_search($source->edition, self::EDITIONS, true);
        if (! is_string($lang)) {
            return null;
        }

        $publisher = $source->publisher;
        $name = config('study.newsstand')[$lang][$publisher] ?? null;
        if (! is_string($name) || ! in_array($publisher, (array) config('study.reader_publishers', []), true)) {
            return null;
        }

        return [
            'key' => $this->keyFor($publisher, $lang),
            'name' => $name,
            'lang' => $lang,
        ];
    }

    /** A publisher with a paper in both languages keeps the plain key for English: global-voices, global-voices-ja. */
    private function keyFor(string $publisher, string $lang): string
    {
        $slug = str($publisher)->slug()->toString();

        return $lang === 'ja' && isset(config('study.newsstand')['en'][$publisher]) ? $slug.'-ja' : $slug;
    }

    private function build(): array
    {
        $papers = [];
        foreach (config('study.newsstand') as $lang => $names) {
            if (! isset(self::EDITIONS[$lang])) {
                continue;
            }

            $sources = Source::active()
                ->ofEdition(self::EDITIONS[$lang])
                ->get(['_id', 'name', 'edition', 'is_active'])
                ->groupBy('publisher');

            foreach ($names as $publisher => $name) {
                $group = $sources[$publisher] ?? null;
                $readable = $group !== null && $this->readablePaperFor($group->first()) !== null;
                $articles = $group !== null ? $this->articles($group->modelKeys(), $readable) : [];
                if ($articles !== []) {
                    $papers[] = [
                        'key' => $this->keyFor($publisher, $lang), 'name' => $name, 'lang' => $lang,
                        'random' => ! in_array($publisher, config('study.newsstand_not_random'), true),
                        'readable' => $readable, 'articles' => $articles,
                    ];
                }
            }
        }

        return $papers;
    }

    private function articles(array $sourceIds, bool $readable): array
    {
        $now = now();
        $query = Article::query()
            ->whereIn('source_id', array_map(strval(...), $sourceIds))
            ->where('published_at', '<=', $now);

        if (! $readable) {
            $query->where('published_at', '>=', $now->copy()->subDays(self::LINK_OUT_DAYS));
        }

        $candidates = $query
            ->orderByDesc('published_at')
            ->limit($readable ? self::READER_CANDIDATES : self::ARTICLES * 6)
            ->get(['_id', 'title', 'original_url', 'category_id', 'published_at', 'reading_minutes'])
            ->filter(fn (Article $article): bool => StudyText::normalizeUrl($article->original_url) !== null
                && ! preg_match(self::NOT_TEXT, (string) $article->original_url)
                && ! preg_match(self::NOT_TEXT_TITLE, (string) $article->title));

        if ($readable && $candidates->isNotEmpty()) {
            $readyIds = array_flip(array_map(
                strval(...),
                ArticleText::query()
                    ->whereIn('_id', array_map(strval(...), $candidates->modelKeys()))
                    ->where('status', ArticleText::STATUS_READY)
                    ->where('paragraphs.0', 'exists', true) // `!= null` lets an empty array through
                    ->get(['_id'])
                    ->modelKeys(),
            ));
            $candidates = $candidates->filter(fn (Article $article): bool => isset($readyIds[(string) $article->id]));
        }

        return $candidates
            ->unique('title')
            ->take(self::ARTICLES)
            ->load('category')
            ->map(fn (Article $article): array => [
                'id' => (string) $article->id,
                'title' => $article->title,
                'url' => $article->original_url,
                'read' => $readable ? route('study.read', (string) $article->id) : null,
                'category' => $article->category?->name,
                'date' => $article->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m'),
                'minutes' => $article->reading_minutes ?: null,
            ])
            ->values()
            ->all();
    }
}
