<?php

namespace App\Http\Controllers;

use App\Content\CategoryList;
use App\Models\Article;
use App\Models\Source;
use App\Models\Story;
use App\Support\ShareMeta;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    public const SITEMAP_KEY = 'seo:sitemap:v1';

    /** Newest stories only: search engines revisit the file, and old news brings no readers. */
    public const SITEMAP_ARTICLES = 2000;

    private const SITEMAP_TTL = 3600;

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /search',
            'Disallow: /stories/*/sections',
            'Disallow: /stories/*/related',
            '',
            'Sitemap: '.ShareMeta::url('sitemap'),
            '',
        ];

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(CategoryList $categories): Response
    {
        $xml = Cache::remember(self::SITEMAP_KEY, self::SITEMAP_TTL, fn () => $this->buildSitemap($categories));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function buildSitemap(CategoryList $categories): string
    {
        $entries = array_map(
            fn (string $route) => [ShareMeta::url($route), null],
            ['home', 'latest', 'articles.index', 'pricing', 'terms', 'privacy'],
        );

        $active = $categories->active();
        foreach ($active as $category) {
            $entries[] = [ShareMeta::url('categories.show', $category->slug), null];
        }

        foreach (Story::where('status', 'active')->orderByDesc('updated_at')->get(['_id', 'updated_at']) as $story) {
            $entries[] = [ShareMeta::url('stories.show', (string) $story->id), $story->updated_at];
        }

        // Same visibility rule as the article page: anything else would list links that answer 404.
        $articles = Article::whereIn('category_id', $active->pluck('id'))
            ->whereIn('source_id', Source::active()->pluck('id'))
            ->latest('published_at')
            ->limit(self::SITEMAP_ARTICLES)
            ->get(['_id', 'slug', 'published_at']);
        foreach ($articles as $article) {
            $entries[] = [ShareMeta::url('articles.show', $article->slug), $article->published_at];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($entries as [$url, $modified]) {
            $xml .= '<url><loc>'.e($url).'</loc>'
                .($modified ? '<lastmod>'.$modified->toIso8601String().'</lastmod>' : '')
                ."</url>\n";
        }

        return $xml."</urlset>\n";
    }
}
