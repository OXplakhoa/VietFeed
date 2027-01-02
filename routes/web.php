<?php

use App\Authorization\AdminRoutes;
use App\Http\Controllers\AccountRecoveryController;
use App\Http\Controllers\Admin\ArticleController as AdminArticle;
use App\Http\Controllers\Admin\AuthorizationAuditController;
use App\Http\Controllers\Admin\CategoryController as AdminCategory;
use App\Http\Controllers\Admin\CommentController as AdminComment;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\DataController as AdminData;
use App\Http\Controllers\Admin\FindController as AdminFind;
use App\Http\Controllers\Admin\ProcessingController;
use App\Http\Controllers\Admin\ReportController as AdminReport;
use App\Http\Controllers\Admin\SanctionController as AdminSanction;
use App\Http\Controllers\Admin\SeasonController as AdminSeason;
use App\Http\Controllers\Admin\SourceController as AdminSource;
use App\Http\Controllers\Admin\StoryBriefController;
use App\Http\Controllers\Admin\UserController as AdminUser;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\BoostController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\EditionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDevicesController;
use App\Http\Controllers\ProfileEmailController;
use App\Http\Controllers\ReadingHistoryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SanctionAppealController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\StudyClippingController;
use App\Http\Controllers\StudyController;
use App\Http\Controllers\TickerController;
use App\Http\Controllers\WordLookupController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Signed Stripe delivery has no session/auth/SQL/Redis middleware.
Route::post('/stripe/webhook', [BillingController::class, 'webhook'])
    ->withoutMiddleware('web')->name('stripe.webhook');

// Crawler files: no session or cookies, so a visiting bot never creates one.
Route::get('/robots.txt', [SeoController::class, 'robots'])->withoutMiddleware('web')->name('robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->withoutMiddleware('web')->name('sitemap');

// ── Public routes ──────────────────────────────────────────────
Route::get('/', [HomeController::class, 'index'])->middleware('throttle:public-pages')->name('home');
Route::view('/offline', 'offline')->name('offline');
Route::get('/moi-nhat', [HomeController::class, 'latest'])->middleware('throttle:public-feed')->name('latest');
Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/{slug}', [ArticleController::class, 'show'])->name('articles.show');
Route::get('/categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');
Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:search-page')->name('search');
Route::get('/tra-tu', [WordLookupController::class, 'show'])->middleware('throttle:word-lookup')->name('lookup.show');
Route::get('/hoc', [StudyController::class, 'index'])->middleware('throttle:public-pages')->name('study.index');
Route::get('/hoc/doc/{article}', [StudyController::class, 'read'])->whereUuid('article')->middleware('throttle:public-pages')->name('study.read');
Route::get('/pricing', [BillingController::class, 'pricing'])->name('pricing');
Route::get('/stories/{story}', [StoryController::class, 'show'])->whereUuid('story')->name('stories.show');
Route::get('/stories/{story}/sections', [StoryController::class, 'sections'])->whereUuid('story')->name('stories.sections');
Route::get('/stories/{story}/related', [StoryController::class, 'related'])->whereUuid('story')->name('stories.related');
Route::view('/dieu-khoan', 'legal.terms')->middleware('throttle:public-pages')->name('terms');
Route::view('/quyen-rieng-tu', 'legal.privacy')->middleware('throttle:public-pages')->name('privacy');
Route::post('/an-ban', [EditionController::class, 'update'])->middleware('throttle:public-pages')->name('edition.switch');

// Banned page
Route::get('/banned', function () {
    $sanction = auth()->user()?->banningSanction();

    return view('sanctions.banned', compact('sanction'));
})->middleware('auth')->name('sanctions.banned');

// ── AJAX API routes (no auth required for search) ──────────────
Route::get('/api/live-search', [SearchController::class, 'liveSearch'])->middleware('throttle:public-search')->name('search.live');
Route::get('/api/articles', [HomeController::class, 'loadMore'])->middleware('throttle:public-feed')->name('api.articles.load');
Route::get('/api/ticker', [TickerController::class, 'index'])->middleware('throttle:public-ticker')->name('api.ticker');

// ── Auth-only (controller handles its own verified check for friendlier UX) ──
Route::middleware('auth')->group(function () {
    Route::post('/bookmarks/toggle', [BookmarkController::class, 'toggle'])->middleware('throttle:interaction-toggles')->name('bookmarks.toggle');
    Route::post('/boosts/toggle', [BoostController::class, 'toggle'])->middleware('throttle:interaction-toggles')->name('boosts.toggle');
    // Reports: auth only, so unverified users get an explanatory message instead of a redirect.
    Route::post('/comments/{comment}/report', [ReportController::class, 'store'])->name('reports.store');

    // Sanction appeals stay reachable for banned users (a verified-only group would block them).
    Route::post('/sanctions/{sanction}/appeal', [SanctionAppealController::class, 'store'])->name('sanctions.appeal');

    // Recovery page for a pending self-deletion (reachable by a recovery session only; see EnforceAccountDeletion).
    Route::get('/account/recover', [AccountRecoveryController::class, 'show'])->name('account.recover');
    Route::post('/account/recover', [AccountRecoveryController::class, 'store'])->name('account.recover.store');

    Route::get('/profile/reading-pass', [ProfileController::class, 'readingPass'])->name('profile.reading-pass');

    // Profile must stay available to unverified users so they can resend verification.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:10,1,profile-destroy')->name('profile.destroy');
    Route::post('/profile/deletion-code', [ProfileController::class, 'sendDeletionCode'])->middleware('throttle:6,1,profile-deletion-code')->name('profile.deletion-code');
    Route::post('/profile/email/old-code', [ProfileEmailController::class, 'requestOldCode'])->middleware('throttle:6,1,profile-email-old')->name('profile.email.old-code');
    Route::post('/profile/email/request', [ProfileEmailController::class, 'requestChange'])->middleware('throttle:6,1,profile-email-request')->name('profile.email.request');
    Route::post('/profile/email/confirm', [ProfileEmailController::class, 'confirmChange'])->middleware('throttle:10,1,profile-email-confirm')->name('profile.email.confirm');
    Route::post('/profile/email/cancel', [ProfileEmailController::class, 'cancelChange'])->name('profile.email.cancel');
    Route::post('/profile/devices/logout-others', [ProfileDevicesController::class, 'destroyOthers'])->middleware('throttle:6,1,profile-devices')->name('profile.devices.logout-others');
});

Route::get('/dashboard', function () {
    $user = Auth::user();

    if ($user?->isAdmin()) {
        return redirect()->route('admin.dashboard');
    }

    return redirect()->route('home');
})->middleware('auth')->name('dashboard');

// ── Auth-required routes ───────────────────────────────────────
Route::middleware(['auth', 'verified'])->group(function () {
    // Billing
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::get('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    Route::get('/billing/success', [BillingController::class, 'success'])->name('billing.success');

    // Bookmarks
    Route::get('/bookmarks', [BookmarkController::class, 'index'])->name('bookmarks.index');

    // Comments (note: {article:slug} for route-model binding by slug)
    Route::post('/articles/{article:slug}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    // Onboarding
    Route::get('/onboarding/interests', [OnboardingController::class, 'showInterests'])->name('onboarding.interests');
    Route::post('/onboarding/interests', [OnboardingController::class, 'saveInterests'])->name('onboarding.interests.save');

    // Profile preferences require verified email because they shape the personalised feed.
    Route::put('/profile/preferences', [ProfileController::class, 'updatePreferences'])->name('profile.preferences');
    Route::put('/profile/publishers', [ProfileController::class, 'updatePublishers'])->name('profile.publishers');

    // Reading history toggle & erase
    Route::patch('/ho-so/lich-su-doc', [ReadingHistoryController::class, 'update'])->name('profile.reading-history.update');
    Route::delete('/ho-so/lich-su-doc', [ReadingHistoryController::class, 'destroy'])->name('profile.reading-history.destroy');

    // Saved words; looking a word up needs no account, see lookup.show
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/tra-tu/luu', [WordLookupController::class, 'store'])->name('lookup.words.store');
        Route::delete('/tra-tu/luu', [WordLookupController::class, 'destroy'])->name('lookup.words.destroy');
    });

    // Study mode; the page itself (study.index) is public
    Route::prefix('hoc')->name('study.')->group(function () {
        Route::post('/bai/{article}', [StudyController::class, 'fromArticle'])->middleware('throttle:20,1')->name('fromArticle');
        Route::post('/mau', [StudyClippingController::class, 'store'])->middleware('throttle:60,1')->name('clippings.store');
        Route::patch('/mau/{clipping}', [StudyClippingController::class, 'update'])->whereUuid('clipping')->middleware('throttle:120,1')->name('clippings.update');
        Route::delete('/mau/{clipping}', [StudyClippingController::class, 'destroy'])->whereUuid('clipping')->name('clippings.destroy');
        Route::get('/dan', [StudyController::class, 'paste'])->name('paste');
        Route::post('/dan', [StudyController::class, 'storePaste'])->middleware('throttle:20,1')->name('paste.store');
        Route::get('/nhan', [StudyController::class, 'capture'])->name('capture');
        Route::post('/nhan', [StudyController::class, 'storeCapture'])->middleware('throttle:20,1')->name('capture.store');
        Route::get('/{item}', [StudyController::class, 'show'])->whereUuid('item')->name('show');
        Route::post('/{item}/tra', [StudyController::class, 'lookup'])->whereUuid('item')->middleware('throttle:60,1')->name('lookup');
        Route::post('/{item}/tu', [StudyController::class, 'saveWord'])->whereUuid('item')->middleware('throttle:60,1')->name('words.store');
        Route::delete('/{item}', [StudyController::class, 'destroy'])->whereUuid('item')->name('destroy');
    });
});

// ── Admin routes ───────────────────────────────────────────────
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->middleware(AdminRoutes::middleware('dashboard'))->name('dashboard');
    Route::get('/figures', [AdminDashboard::class, 'figures'])->middleware(AdminRoutes::middleware('figures'))->name('figures');
    Route::get('/find', AdminFind::class)->middleware(AdminRoutes::middleware('find'))->name('find');
    Route::get('/processing', [ProcessingController::class, 'index'])->middleware(AdminRoutes::middleware('processing.index'))->name('processing.index');
    Route::post('/processing/retry', [ProcessingController::class, 'retry'])->middleware(AdminRoutes::middleware('processing.retry'))->name('processing.retry');

    Route::prefix('stories')->name('stories.')->group(function () {
        Route::get('/', [StoryBriefController::class, 'index'])->middleware(AdminRoutes::middleware('stories.index'))->name('index');
        Route::get('/{story}', [StoryBriefController::class, 'show'])->whereUuid('story')->middleware(AdminRoutes::middleware('stories.show'))->name('show');
        Route::post('/{story}/accept', [StoryBriefController::class, 'accept'])->whereUuid('story')->middleware(AdminRoutes::middleware('stories.accept'))->name('accept');
        Route::post('/{story}/reject', [StoryBriefController::class, 'reject'])->whereUuid('story')->middleware(AdminRoutes::middleware('stories.reject'))->name('reject');
        Route::post('/{story}/retry', [StoryBriefController::class, 'retry'])->whereUuid('story')->middleware(AdminRoutes::middleware('stories.retry'))->name('retry');
    });

    // Register static routes before dynamic resource bindings.
    Route::post('articles/bulk-destroy', [AdminArticle::class, 'bulkDestroy'])->middleware(AdminRoutes::middleware('articles.bulk-destroy'))->name('articles.bulk-destroy');
    Route::get('sources/health', [AdminSource::class, 'health'])->middleware(AdminRoutes::middleware('sources.health'))->name('sources.health');
    Route::post('sources/{source}/test', [AdminSource::class, 'test'])->middleware(AdminRoutes::middleware('sources.test'))->name('sources.test');
    Route::post('sources/{source}/retry', [AdminSource::class, 'retry'])->middleware(AdminRoutes::middleware('sources.retry'))->name('sources.retry');
    Route::patch('sources/{source}/toggle-active', [AdminSource::class, 'toggleActive'])->middleware(AdminRoutes::middleware('sources.toggle-active'))->name('sources.toggle-active');
    Route::patch('categories/{category}/toggle-active', [AdminCategory::class, 'toggleActive'])->middleware(AdminRoutes::middleware('categories.toggle-active'))->name('categories.toggle-active');

    AdminRoutes::resource('sources', AdminSource::class, ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    AdminRoutes::resource('categories', AdminCategory::class, ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    AdminRoutes::resource('articles', AdminArticle::class, ['index', 'show', 'edit', 'update', 'destroy']);
    Route::post('comments/visibility', [AdminComment::class, 'visibility'])->middleware(AdminRoutes::middleware('comments.visibility'))->name('comments.visibility');
    AdminRoutes::resource('comments', AdminComment::class, ['index', 'destroy']);
    AdminRoutes::resource('users', AdminUser::class, ['index', 'edit', 'update', 'destroy']);
    Route::post('users/{user}/recover', [AdminUser::class, 'recover'])->middleware(AdminRoutes::middleware('users.recover'))->name('users.recover');

    // Cases are dismissed and sanctions revoked.
    Route::post('reports/{report}/undo', [AdminReport::class, 'undo'])->middleware(AdminRoutes::middleware('reports.undo'))->name('reports.undo');
    AdminRoutes::resource('reports', AdminReport::class, ['index', 'show', 'update']);
    Route::post('sanctions/{sanction}/revoke', [AdminSanction::class, 'revoke'])->middleware(AdminRoutes::middleware('sanctions.revoke'))->name('sanctions.revoke');
    AdminRoutes::resource('sanctions', AdminSanction::class, ['index', 'store', 'show', 'update']);

    Route::get('authorization/audit', AuthorizationAuditController::class)->middleware(AdminRoutes::middleware('authorization.audit'))->name('authorization.audit');

    Route::get('season', [AdminSeason::class, 'index'])->middleware(AdminRoutes::middleware('season.index'))->name('season.index');
    Route::put('season', [AdminSeason::class, 'update'])->middleware(AdminRoutes::middleware('season.update'))->name('season.update');

    Route::prefix('data')->name('data.')->group(function () {
        Route::get('/', [AdminData::class, 'index'])->middleware(AdminRoutes::middleware('data.index'))->name('index');
        Route::get('/export', [AdminData::class, 'export'])->middleware(AdminRoutes::middleware('data.export'))->name('export');
        Route::get('/backups', [AdminData::class, 'backups'])->middleware(AdminRoutes::middleware('data.backups.index'))->name('backups.index');
        Route::post('/backups', [AdminData::class, 'storeBackup'])->middleware(AdminRoutes::middleware('data.backups.store'))->name('backups.store');
        Route::get('/backups/{backup}/download', [AdminData::class, 'downloadBackup'])
            ->where('backup', '[0-9]{8}-[0-9]{6}(?:-[0-9a-z]{1,8})?')
            ->middleware(AdminRoutes::middleware('data.backups.download'))
            ->name('backups.download');
        Route::delete('/backups/{backup}', [AdminData::class, 'destroyBackup'])
            ->where('backup', '[0-9]{8}-[0-9]{6}(?:-[0-9a-z]{1,8})?')
            ->middleware(AdminRoutes::middleware('data.backups.destroy'))
            ->name('backups.destroy');
    });
});

require __DIR__.'/auth.php';
