<?php

namespace App\Http\Controllers;

use App\Accounts\AccountDeletionCode;
use App\Accounts\AccountDeletionCodes;
use App\Accounts\AccountLifecycle;
use App\Auth\EmailChangeCodes;
use App\Auth\UserSessionIndex;
use App\Authorization\UserAuthorization;
use App\Billing\BillingGateway;
use App\Content\CategoryList;
use App\Content\Edition;
use App\Content\PublisherPreferences;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Source;
use App\ReadingHistory\ReadingHistory;
use App\Services\ReadingPassService;
use App\Support\ClientIp;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    public const TABS = [
        'tong-quan' => 'Tổng quan',
        'ho-so' => 'Hồ sơ',
        'bao-mat' => 'Tài khoản & bảo mật',
        'hoat-dong' => 'Hoạt động',
        'goi-pro' => 'Gói Pro & thanh toán',
        'so-thich' => 'Sở thích',
        'nguy-hiem' => 'Vùng nguy hiểm',
    ];

    /**
     * Display the user's profile page.
     */
    public function edit(
        Request $request,
        ReadingPassService $readingPass,
        UserSessionIndex $sessionIndex,
        EmailChangeCodes $emailCodes,
        ReadingHistory $readingHistory,
    ): View {
        $user = $request->user();
        $userId = (string) $user->id;

        $requestedTab = $request->query('tab');
        $activeTab = is_string($requestedTab) && array_key_exists($requestedTab, self::TABS)
            ? $requestedTab
            : 'tong-quan';

        $initials = collect(preg_split('/\s+/u', trim((string) $user->name)))
            ->filter()
            ->map(fn ($w) => mb_substr($w, 0, 1))
            ->take(-2)
            ->implode('');

        $isPro = $user->isPro();
        $hasPassword = $user->hasPassword();
        $googleLinked = filled($user->google_id);

        $stats = ['bookmarks' => 0, 'boosts' => 0, 'comments' => 0];
        $topCategories = [];
        $allowance = null;
        $devices = [];
        $emailChange = [
            'stage' => null,
            'new_email' => null,
            'cooldown' => 0,
            'minutes' => $emailCodes->expireMinutes(),
        ];
        $comments = collect();
        $commentArticles = collect();
        $reports = collect();
        $reportArticles = collect();
        $paymentFailed = false;
        $cancelsAt = null;
        $categories = collect();
        $selectedCategories = [];
        $publishers = [];

        $readingHistoryEnabled = $user->readingHistoryEnabled();
        $recentReads = collect();
        $readingStreak = 0;
        $yearInReview = null;

        if ($activeTab === 'tong-quan') {
            $stats = [
                'bookmarks' => Bookmark::real()->where('user_id', $userId)->count(),
                'boosts' => Boost::real()->where('user_id', $userId)->count(),
                'comments' => Comment::where('user_id', $userId)->count(),
            ];

            $articleCounts = [];
            foreach (Bookmark::real()->where('user_id', $userId)->get(['article_id']) as $bookmark) {
                $aid = (string) $bookmark->article_id;
                if ($aid !== '') {
                    $articleCounts[$aid] = ($articleCounts[$aid] ?? 0) + 1;
                }
            }
            foreach (Boost::real()->where('user_id', $userId)->get(['article_id']) as $boost) {
                $aid = (string) $boost->article_id;
                if ($aid !== '') {
                    $articleCounts[$aid] = ($articleCounts[$aid] ?? 0) + 1;
                }
            }

            if ($articleCounts !== []) {
                $articles = Article::whereIn('_id', array_keys($articleCounts))->get(['_id', 'category_id', 'category_snapshot']);
                $categoryCounts = [];
                $snapshotNames = [];
                foreach ($articles as $article) {
                    $catId = $article->category_id ? (string) $article->category_id : null;
                    if ($catId === null || $catId === '') {
                        continue;
                    }
                    $weight = $articleCounts[(string) $article->id] ?? 1;
                    $categoryCounts[$catId] = ($categoryCounts[$catId] ?? 0) + $weight;
                    if (! isset($snapshotNames[$catId]) && is_array($article->category_snapshot) && ! empty($article->category_snapshot['name'])) {
                        $snapshotNames[$catId] = (string) $article->category_snapshot['name'];
                    }
                }

                if ($categoryCounts !== []) {
                    arsort($categoryCounts);
                    $categoryCounts = array_slice($categoryCounts, 0, 3, true);
                    $categoriesById = Category::whereIn('_id', array_keys($categoryCounts))
                        ->get()
                        ->keyBy(fn (Category $c) => (string) $c->id);
                    $maxCount = max(1, (int) reset($categoryCounts));

                    foreach ($categoryCounts as $catId => $count) {
                        $category = $categoriesById->get((string) $catId);
                        $name = $category?->name ?? ($snapshotNames[$catId] ?? 'Khác');
                        $slug = $category && $category->is_active && $category->slug ? (string) $category->slug : null;
                        $pct = max(12, min(100, (int) round(($count / $maxCount) * 100)));
                        $topCategories[] = [
                            'name' => $name,
                            'slug' => $slug,
                            'count' => (int) $count,
                            'pct' => $pct,
                        ];
                    }
                }
            }

            if ($readingHistoryEnabled) {
                $entries = $readingHistory->recentReads($userId, 12);
                $ids = $entries->pluck('article_id')->all();
                if ($ids !== []) {
                    $articlesById = Article::with('source')
                        ->whereIn('_id', $ids)
                        ->get()
                        ->keyBy(fn (Article $a) => (string) $a->id);
                    $recentReads = $entries
                        ->map(function (array $entry) use ($articlesById): ?array {
                            $article = $articlesById->get($entry['article_id']);
                            if ($article === null || ! $article->slug) {
                                return null;
                            }

                            return [
                                'article' => $article,
                                'read_at' => $entry['read_at']->setTimezone(ReadingHistory::TIMEZONE),
                            ];
                        })
                        ->filter()
                        ->take(6)
                        ->values();
                }

                $readingStreak = ReadingHistory::streakFromDays($readingHistory->daysRead($userId, 3));
            }

            $allowance = $readingPass->allowance($user);
        } elseif ($activeTab === 'bao-mat') {
            $currentSessionId = $request->session()->getId();
            try {
                if ($currentSessionId !== '') {
                    $sessionIndex->record($user, $currentSessionId, $request);
                }
                $devices = $sessionIndex->listFor($user, $currentSessionId);
            } catch (Throwable) {
                $devices = [[
                    'device' => UserSessionIndex::describeDevice($request->userAgent()),
                    'ip_prefix' => UserSessionIndex::ipPrefix(ClientIp::of($request)),
                    'last_seen' => now()->getTimestamp(),
                    'is_current' => true,
                ]];
            }

            $sentAt = (int) $request->session()->get(ProfileEmailController::SESSION_SENT_AT, 0);
            $emailChange = [
                'stage' => $request->session()->get(ProfileEmailController::SESSION_STAGE),
                'new_email' => $request->session()->get(ProfileEmailController::SESSION_NEW_EMAIL),
                'cooldown' => $sentAt > 0 ? max(0, $emailCodes->cooldownSeconds() - (now()->getTimestamp() - $sentAt)) : 0,
                'minutes' => $emailCodes->expireMinutes(),
            ];
        } elseif ($activeTab === 'hoat-dong') {
            $comments = Comment::where('user_id', $userId)
                ->orderByDesc('created_at')
                ->orderByDesc('_id')
                ->limit(20)
                ->get();
            $commentArticleIds = $comments->pluck('article_id')->filter()->unique()->values()->all();
            $commentArticles = $commentArticleIds !== []
                ? Article::whereIn('_id', $commentArticleIds)->get()->keyBy(fn (Article $a) => (string) $a->id)
                : collect();

            $reports = Report::where('reporter_id', $userId)
                ->orderByDesc('created_at')
                ->orderByDesc('_id')
                ->limit(20)
                ->get();
            $reportArticleIds = $reports->pluck('comment_article_id')->filter()->unique()->values()->all();
            $reportArticles = $reportArticleIds !== []
                ? Article::whereIn('_id', $reportArticleIds)->get()->keyBy(fn (Article $a) => (string) $a->id)
                : collect();

            $reviewYear = (int) now(ReadingHistory::TIMEZONE)->format('Y');
            $yearRows = $readingHistory->year($userId, $reviewYear);
            if ($yearRows->count() >= 10) {
                $yearInReview = $this->buildYearInReview($yearRows, $reviewYear);
            }
        } elseif ($activeTab === 'goi-pro') {
            $allowance = $readingPass->allowance($user);
            $billing = app(BillingGateway::class);
            $paymentFailed = $billing->hasUnresolvedSubscription($user);
            $cancelsAt = $billing->scheduledCancelAt($user);
        } elseif ($activeTab === 'so-thich') {
            $categories = app(CategoryList::class)->active();
            $selectedCategories = array_values(array_map('strval', (array) ($user->favorite_category_ids ?? [])));
            $publisherPrefs = PublisherPreferences::for($user);
            // Every active paper, grouped by edition, with the reader's current choice.
            $publishers = Source::active()->get(['name', 'edition'])
                ->groupBy(fn (Source $source) => in_array($source->edition, [Edition::QUOC_TE, Edition::NHAT_BAN], true) ? $source->edition : Edition::VIET_NAM)
                ->map(fn ($sources) => $sources->map(fn (Source $source) => $source->publisher)->filter()->unique()->sort()->values()
                    ->map(fn (string $name) => ['name' => $name, 'level' => $publisherPrefs->level($name)])->all())
                ->sortBy(fn ($rows, $edition) => array_search($edition, array_keys(Edition::LABELS), true))->all();
        }

        return view('profile.edit', [
            'user' => $user,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'initials' => $initials,
            'isPro' => $isPro,
            'recoveryDays' => AccountLifecycle::recoveryDays(),
            'hasPassword' => $hasPassword,
            'googleLinked' => $googleLinked,
            'stats' => $stats,
            'topCategories' => $topCategories,
            'allowance' => $allowance,
            'devices' => $devices,
            'emailChange' => $emailChange,
            'comments' => $comments,
            'commentArticles' => $commentArticles,
            'reports' => $reports,
            'reportArticles' => $reportArticles,
            'paymentFailed' => $paymentFailed,
            'cancelsAt' => $cancelsAt,
            'categories' => $categories,
            'selectedCategories' => $selectedCategories,
            'publishers' => $publishers,
            'readingHistoryEnabled' => $readingHistoryEnabled,
            'recentReads' => $recentReads,
            'readingStreak' => $readingStreak,
            'yearInReview' => $yearInReview,
        ]);
    }

    /**
     * @param  Collection<int, array{article_id: string, read_at: CarbonImmutable}>  $yearRows
     * @return array{
     *     year: int,
     *     total_reads: int,
     *     distinct_days: int,
     *     busiest_month: int,
     *     top_categories: list<array{name: string, slug: ?string, count: int, pct: int}>,
     *     top_publishers: list<array{name: string, count: int, pct: int}>,
     * }
     */
    private function buildYearInReview(Collection $yearRows, int $reviewYear): array
    {
        $days = [];
        $monthCounts = [];
        $articleReadCounts = [];

        foreach ($yearRows as $row) {
            $vnTime = $row['read_at']->setTimezone(ReadingHistory::TIMEZONE);
            $days[$vnTime->format('Y-m-d')] = true;
            $month = (int) $vnTime->format('n');
            $monthCounts[$month] = ($monthCounts[$month] ?? 0) + 1;
            $aid = $row['article_id'];
            $articleReadCounts[$aid] = ($articleReadCounts[$aid] ?? 0) + 1;
        }

        arsort($monthCounts);
        $busiestMonth = (int) (array_key_first($monthCounts) ?? 1);

        $categoryCounts = [];
        $categoryMeta = [];
        $publisherCounts = [];

        if ($articleReadCounts !== []) {
            $articles = Article::with(['source', 'category'])
                ->whereIn('_id', array_keys($articleReadCounts))
                ->get(['_id', 'category_id', 'source_id', 'category_snapshot', 'source_snapshot']);

            foreach ($articles as $article) {
                $weight = $articleReadCounts[(string) $article->id] ?? 1;

                $catId = $article->category_id ? (string) $article->category_id : null;
                $snapshotName = is_array($article->category_snapshot) && ! empty($article->category_snapshot['name'])
                    ? (string) $article->category_snapshot['name']
                    : null;
                $catKey = ($catId !== null && $catId !== '') ? $catId : ($snapshotName !== null ? 'snapshot:'.$snapshotName : null);

                if ($catKey !== null) {
                    $categoryCounts[$catKey] = ($categoryCounts[$catKey] ?? 0) + $weight;
                    if (! isset($categoryMeta[$catKey])) {
                        $cat = $article->category;
                        $categoryMeta[$catKey] = [
                            'name' => $cat?->name ?? ($snapshotName ?? 'Khác'),
                            'slug' => $cat && $cat->is_active && $cat->slug ? (string) $cat->slug : null,
                        ];
                    }
                }

                $publisher = trim((string) $article->publisher_name);
                if ($publisher !== '') {
                    $publisherCounts[$publisher] = ($publisherCounts[$publisher] ?? 0) + $weight;
                }
            }
        }

        $topCategories = [];
        if ($categoryCounts !== []) {
            arsort($categoryCounts);
            $categoryCounts = array_slice($categoryCounts, 0, 3, true);
            $maxCat = max(1, (int) reset($categoryCounts));
            foreach ($categoryCounts as $catKey => $count) {
                $meta = $categoryMeta[$catKey];
                $topCategories[] = [
                    'name' => $meta['name'],
                    'slug' => $meta['slug'],
                    'count' => (int) $count,
                    'pct' => max(12, min(100, (int) round(($count / $maxCat) * 100))),
                ];
            }
        }

        $topPublishers = [];
        if ($publisherCounts !== []) {
            arsort($publisherCounts);
            $publisherCounts = array_slice($publisherCounts, 0, 3, true);
            $maxPub = max(1, (int) reset($publisherCounts));
            foreach ($publisherCounts as $name => $count) {
                $topPublishers[] = [
                    'name' => (string) $name,
                    'count' => (int) $count,
                    'pct' => max(12, min(100, (int) round(($count / $maxPub) * 100))),
                ];
            }
        }

        return [
            'year' => $reviewYear,
            'total_reads' => $yearRows->count(),
            'distinct_days' => count($days),
            'busiest_month' => $busiestMonth,
            'top_categories' => $topCategories,
            'top_publishers' => $topPublishers,
        ];
    }

    /**
     * Update the user's display name (email changes go through ProfileEmailController).
     */
    public function update(ProfileUpdateRequest $request, UserAuthorization $authorization): RedirectResponse
    {
        $authorization->updateProfile($request->user(), ['name' => $request->validated()['name']]);
        $tab = $request->input('_tab');
        $params = is_string($tab) && array_key_exists($tab, self::TABS) ? ['tab' => $tab] : [];

        return Redirect::route('profile.edit', $params)->with('status', 'profile-updated');
    }

    public function readingPass(Request $request, ReadingPassService $readingPass): View
    {
        return view('profile.reading-pass', [
            'user' => $request->user(),
            'allowance' => $readingPass->allowance($request->user()),
            'paymentFailed' => app(BillingGateway::class)->hasUnresolvedSubscription($request->user()),
            'cancelsAt' => app(BillingGateway::class)->scheduledCancelAt($request->user()),
        ]);
    }

    public function updatePublishers(Request $request): RedirectResponse
    {
        $request->validate([
            'publishers' => 'array|max:100',
            'publishers.*' => ['nullable', Rule::in(['', ...PublisherPreferences::LEVELS])],
        ]);
        $known = Source::active()->get(['name'])->map(fn (Source $source) => $source->publisher)->filter()->unique()->all();
        $choices = array_intersect_key((array) $request->input('publishers', []), array_flip($known));
        // From an article page only that one paper changes; the profile form sends them all.
        if ($request->boolean('merge')) {
            $current = [];
            foreach ((array) ($request->user()->publisher_prefs ?? []) as $row) {
                $current[(string) ($row['publisher'] ?? '')] = $row['level'] ?? '';
            }
            $choices = array_replace($current, $choices);
        }

        $request->user()->update(['publisher_prefs' => PublisherPreferences::normalize($choices)]);

        if ($request->boolean('merge')) {
            return back()->with('status', 'publishers-updated');
        }

        return redirect()->to(route('profile.edit', ['tab' => 'so-thich'], false).'#publishers-heading')->with('status', 'publishers-updated');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $request->validate([
            'categories' => 'array',
            'categories.*' => Rule::exists('mongodb.categories', '_id')->where(fn ($query) => $query->where('is_active', true)),
        ]);

        $request->user()->update(['favorite_category_ids' => array_values($request->categories ?? [])]);

        return back()->with('status', 'preferences-updated');
    }

    /** An account without a password (Google sign-in) confirms its deletion with a code sent to its own address. */
    public function sendDeletionCode(Request $request, AccountDeletionCodes $codes): RedirectResponse
    {
        $user = $request->user();
        $back = redirect()->route('profile.edit', ['tab' => 'nguy-hiem']);
        if ($user->hasPassword()) {
            return $back;
        }

        try {
            $code = $codes->issue($user);
        } catch (Throwable $e) {
            report($e);
            $code = null;
        }
        if ($code === null) {
            return $back->withErrors(['code' => __('Vui lòng chờ một lát trước khi gửi lại mã xác nhận.')], 'userDeletion');
        }

        Notification::route('mail', $user->email)->notify(new AccountDeletionCode($code, $codes->expireMinutes()));

        return $back->with('status', 'deletion-code-sent');
    }

    private function confirmDeletionCode(Request $request, AccountDeletionCodes $codes): void
    {
        $code = preg_replace('/\D+/', '', (string) $request->input('code'));
        try {
            $confirmed = strlen($code) === 6 && $codes->consume($request->user(), $code);
        } catch (Throwable $e) {
            report($e);
            $confirmed = false;
        }
        if (! $confirmed) {
            throw ValidationException::withMessages(['code' => __('Mã xác nhận gồm 6 số không đúng hoặc đã hết hạn.')])
                ->errorBag('userDeletion')->redirectTo(route('profile.edit', ['tab' => 'nguy-hiem']));
        }
    }

    /**
     * Schedule the account for deletion (recoverable until the purge date).
     */
    public function destroy(Request $request, AccountLifecycle $lifecycle, AccountDeletionCodes $codes): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasPassword()) {
            $request->validateWithBag('userDeletion', [
                'password' => ['required', 'current_password'],
            ]);
        } else {
            $this->confirmDeletionCode($request, $codes);
        }

        $lifecycle->request($user, $user, AccountLifecycle::ORIGIN_SELF);
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/')->with('success', 'Đã lên lịch xóa tài khoản. Bạn có thể khôi phục trong '.AccountLifecycle::recoveryDays().' ngày bằng cách đăng nhập lại.')->with('flash_stays', true);
    }
}
