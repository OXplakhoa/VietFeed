<?php

namespace App\Http\Controllers;

use App\Accounts\AccountLifecycle;
use App\Auth\EmailChangeCodes;
use App\Auth\UserSessionIndex;
use App\Authorization\UserAuthorization;
use App\Billing\BillingGateway;
use App\Content\CategoryList;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Report;
use App\Services\ReadingPassService;
use App\Support\ClientIp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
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
        } elseif ($activeTab === 'goi-pro') {
            $allowance = $readingPass->allowance($user);
            $billing = app(BillingGateway::class);
            $paymentFailed = $billing->hasUnresolvedSubscription($user);
            $cancelsAt = $billing->scheduledCancelAt($user);
        } elseif ($activeTab === 'so-thich') {
            $categories = app(CategoryList::class)->active();
            $selectedCategories = array_values(array_map('strval', (array) ($user->favorite_category_ids ?? [])));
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
        ]);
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

    public function updatePreferences(Request $request): RedirectResponse
    {
        $request->validate([
            'categories' => 'array',
            'categories.*' => Rule::exists('mongodb.categories', '_id')->where(fn ($query) => $query->where('is_active', true)),
        ]);

        $request->user()->update(['favorite_category_ids' => array_values($request->categories ?? [])]);

        return back()->with('status', 'preferences-updated');
    }

    /**
     * Schedule the account for deletion (recoverable until the purge date).
     */
    public function destroy(Request $request, AccountLifecycle $lifecycle): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        $lifecycle->request($user, $user, AccountLifecycle::ORIGIN_SELF);
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/')->with('success', 'Đã lên lịch xóa tài khoản. Bạn có thể khôi phục trong '.AccountLifecycle::recoveryDays().' ngày bằng cách đăng nhập lại.');
    }
}
