<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Desk;
use App\Authorization\Permissions;
use App\Billing\BillingGateway;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleUnlock;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Source;
use App\Models\User;
use App\ReadingPass\UnlockLedger;
use App\Support\MongoCounts;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    /** "Hôm nay": what is waiting, with the day's figures beside it. */
    public function index(Desk $desk)
    {
        $days = collect(range(13, 0))->map(fn ($ago) => now('Asia/Ho_Chi_Minh')->subDays($ago)->format('Y-m-d'));
        $perDay = Article::where('created_at', '>=', now('Asia/Ho_Chi_Minh')->subDays(13)->startOfDay()->utc())->pluck('created_at')
            ->map(fn ($date) => $date->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d'))->countBy();

        return view('admin.today', [
            'queue' => $desk->queue(),
            'counts' => $desk->counts(),
            'facts' => $desk->facts(Gate::allows(Permissions::USERS) ? $this->proCount() : null),
            'articlesPerDay' => $days->mapWithKeys(fn ($day) => [$day => (int) $perDay->get($day, 0)]),
            'sources' => Desk::showsSources() ? $desk->sources() : null,
            'duty' => Desk::duty(),
            // With no area at all the page says whom to ask for one.
            'askWhom' => Gate::any(Permissions::ALL) ? null : User::where('role', Permissions::SUPER_ADMIN)->orderBy('name')->limit(3)->pluck('name'),
        ]);
    }

    private function proCount(): int
    {
        return User::whereIn('_id', app(BillingGateway::class)->proUserIds())->count();
    }

    /** Totals, 30-day charts and the most saved or boosted articles. A figure the admin may not see is null. */
    public function figures()
    {
        $seesUsers = Gate::allows(Permissions::USERS);
        $seesSources = Desk::showsSources();
        $bookmarkCounts = MongoCounts::group(Bookmark::class, 'article_id');
        $boostCounts = MongoCounts::group(Boost::class, 'article_id');

        $stats = [
            'articles' => Article::count(),
            'users' => $seesUsers ? User::where('synthetic', '!=', true)->count() : null,
            'comments' => Comment::count(),
            'sources' => $seesSources ? Source::where('is_active', true)->count() : null,
            'bookmarks' => $bookmarkCounts->sum(),
            'boosts' => $boostCounts->sum(),
            'unlocks_today' => ArticleUnlock::where('synthetic', '!=', true)->where('state', UnlockLedger::GRANTED)->where('unlocked_at', '>=', now('Asia/Ho_Chi_Minh')->startOfDay())->count(),
            'unlocks_5h' => ArticleUnlock::where('synthetic', '!=', true)->where('state', UnlockLedger::GRANTED)->where('unlocked_at', '>=', now()->subHours(5))->count(),
            'pro_users' => $seesUsers ? $this->proCount() : null,
        ];

        // Articles per day — last 30 days (Gate 3 spillover: DATE() is SQL-only;
        // range query on Mongo + bucket in PHP yields identical numbers).
        $dayStart = now()->subDays(29)->startOfDay();
        $articlesPerDayRaw = Article::where('created_at', '>=', $dayStart)->pluck('created_at')
            ->map(fn ($date) => $date->format('Y-m-d'))->countBy();

        // Users per day — last 30 days (same spillover).
        $usersPerDayRaw = $seesUsers ? User::where('synthetic', '!=', true)->where('created_at', '>=', $dayStart)->pluck('created_at')
            ->map(fn ($date) => $date->format('Y-m-d'))->countBy() : null;

        $chartDates = [];
        $chartArticles = [];
        $chartUsers = $seesUsers ? [] : null;

        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $chartDates[] = now()->subDays($i)->format('d/m');
            $chartArticles[] = (int) ($articlesPerDayRaw->get($date, 0));
            if ($seesUsers) {
                $chartUsers[] = (int) ($usersPerDayRaw->get($date, 0));
            }
        }

        // Gate 3: articles live on Mongo — cross-store withCount can't join, so count
        // on each store natively and stitch. Same view attributes, identical numbers.
        $articlesByCategory = MongoCounts::byField('category_id');
        $perCategory = Category::get()->each(fn ($category) => $category->articles_count = (int) ($articlesByCategory[$category->id] ?? 0));
        $perSource = null;
        if ($seesSources) {
            $articlesBySource = MongoCounts::byField('source_id');
            $perSource = Source::get()
                ->each(fn ($source) => $source->articles_count = (int) ($articlesBySource[$source->id] ?? 0))
                ->sortByDesc('articles_count')->take(10)->values();
        }
        $bookmarksByArticle = $bookmarkCounts->sortDesc()->take(10);
        $mostBookmarked = Article::whereIn('_id', $bookmarksByArticle->keys())->get()
            ->each(fn ($article) => $article->bookmarks_count = (int) $bookmarksByArticle[$article->getKey()])
            ->sortByDesc('bookmarks_count')->values();
        // pluck('id'): the package maps storage _id to the id attribute on read.
        $recentIds = Article::where('published_at', '>=', now()->subHours(72))->pluck('id');
        $boostsByArticle = $boostCounts->only($recentIds->all())->sortDesc()->take(10);
        $mostBoosted = Article::whereIn('_id', $boostsByArticle->keys())->get()
            ->each(fn ($article) => $article->boosts_count = (int) $boostsByArticle[$article->getKey()])
            ->sortBy([['boosts_count', 'desc'], ['published_at', 'desc']])->values();

        return view('admin.figures', compact('stats', 'chartDates', 'chartArticles', 'chartUsers', 'perCategory', 'perSource', 'mostBookmarked', 'mostBoosted'));
    }
}
