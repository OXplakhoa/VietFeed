<?php

namespace App\Providers;

use App\Authorization\Permissions;
use App\Billing\StripeClient;
use App\Billing\StripeSdkClient;
use App\Console\DestructiveCommandGuard;
use App\Content\CategoryList;
use App\Content\Edition;
use App\Content\HomeEdition;
use App\Interaction\InteractionReplaySource;
use App\Interaction\SyntheticInteractionReplaySource;
use App\Mail\MarkdownText;
use App\Models\Article;
use App\Moderation\SanctionSnapshot;
use App\Observers\ArticleObserver;
use App\Search\EmbeddingService;
use App\Search\LegacySearchEngine;
use App\Search\LikeSearchEngine;
use App\Search\RankedSearchClient;
use App\Search\RedisSearchEngine;
use App\Search\RedisSearchIndex;
use App\Search\SearchEngine;
use App\Services\TickerService;
use App\StoryLens\Brief\BriefModel;
use App\StoryLens\Brief\Models\DisabledBriefModel;
use App\StoryLens\Brief\Models\FakeBriefModel;
use App\StoryLens\Brief\Models\GeminiBriefModel;
use App\StoryLens\Brief\Models\OpenAiBriefModel;
use App\Support\ClientIp;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Gate 9.5 slice 5: the SQL runtime is gone. Laravel merges its own default `database` connections
        // (sqlite, mysql, ...), cache store and queue connection into ours, so drop them: MongoDB is the only
        // database connection and nothing can fall back to a SQL driver.
        $config = $this->app['config'];
        $config->set('database.connections', ['mongodb' => $config->get('database.connections.mongodb')]);
        $config->set('cache.stores', Arr::except($config->get('cache.stores', []), ['database']));
        $config->set('queue.connections', Arr::except($config->get('queue.connections', []), ['database']));

        $this->app->bind(StripeClient::class, StripeSdkClient::class);
        $this->app->bind(InteractionReplaySource::class, SyntheticInteractionReplaySource::class);
        $this->app->singleton(SanctionSnapshot::class);
        $this->app->bind(SearchEngine::class, function ($app): SearchEngine {
            return match (config('search.driver')) {
                'redis' => new RedisSearchEngine(
                    $app->make(RedisSearchIndex::class),
                    $app->make(EmbeddingService::class),
                ),
                'legacy' => new LegacySearchEngine($app->make(RankedSearchClient::class)),
                default => new LikeSearchEngine,
            };
        });
        $this->app->bind(BriefModel::class, function (): BriefModel {
            $timeout = (int) config('ai.timeout_seconds');
            $connectTimeout = (int) config('ai.connect_timeout_seconds');

            return match (config('ai.provider')) {
                'gemini' => new GeminiBriefModel(
                    (string) config('ai.gemini.key'),
                    (string) config('ai.gemini.model'),
                    $timeout,
                    $connectTimeout,
                    (string) config('ai.gemini.thinking_level'),
                ),
                'openai' => new OpenAiBriefModel((string) config('ai.openai.base_url'), (string) config('ai.openai.key'), (string) config('ai.openai.model'), $timeout, $connectTimeout),
                'fake' => new FakeBriefModel,
                default => new DisabledBriefModel,
            };
        });

        $this->app->afterResolving(RateLimiter::class, function (RateLimiter $limiter): void {
            $limiter->for('interaction-toggles', fn (Request $request) => Limit::perMinute(30)
                ->by((string) $request->user()->getAuthIdentifier())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => __('Bạn thao tác quá nhanh. Vui lòng thử lại sau.'),
                ], 429, $headers)));

            // Generous limits for public reads: a human reader never hits them. Keyed by user id, else real client IP.
            foreach (['public-pages' => 120, 'public-search' => 60, 'public-feed' => 60, 'public-ticker' => 120, 'word-lookup' => 120] as $name => $perMinute) {
                $limiter->for($name, fn (Request $request) => Limit::perMinute($perMinute)
                    ->by($name.':'.($request->user()?->getAuthIdentifier() ?? ClientIp::of($request)))
                    ->response(function (Request $request, array $headers) {
                        $message = __('Bạn thao tác hơi nhanh, thử lại sau ít giây nhé.');

                        return $request->expectsJson() || $request->is('api/*')
                            ? response()->json(['message' => $message], 429, $headers)
                            : response()->view('errors.429', [], 429, $headers);
                    }));
            }

            // Per-IP cap on /search so automated callers cannot exhaust embedding or search budget.
            $limiter->for('search-page', fn (Request $request) => Limit::perMinute(30)
                ->by('search-page:'.ClientIp::of($request))
                ->response(fn (Request $request, array $headers) => $request->expectsJson()
                    ? response()->json(['message' => __('Bạn thao tác hơi nhanh, thử lại sau ít giây nhé.')], 429, $headers)
                    : response()->view('errors.429', [], 429, $headers)));
        });
    }

    public function boot(): void
    {
        // Gate 9.5 slice 5 (REVIEW-1 MAJOR-1): refuse database-dropping commands outside `testing`.
        DestructiveCommandGuard::apply($this->app);
        Permissions::register();
        Article::observe(ArticleObserver::class);

        // Branded Vietnamese verification mail; the signed URL still comes from VerifyEmail::verificationUrl().
        VerifyEmail::toMailUsing(function (object $notifiable, string $url): MailMessage {
            // The name is user-controlled (registration, Google profile): escape it for Markdown (security review M1).
            $name = MarkdownText::escape((string) ($notifiable->name ?? ''));

            return (new MailMessage)
                ->subject(__('mail.verify.subject'))
                ->greeting($name !== '' ? __('mail.verify.greeting', ['name' => $name]) : __('Hello!'))
                ->line(__('mail.verify.intro'))
                ->action(__('mail.verify.action'), $url)
                ->line(__('mail.verify.outro'));
        });

        // Tailwind is the framework default; switch to Bootstrap 5 because
        // our UI is Bootstrap, and the Tailwind view would render
        // unstyled (full-size) SVG arrows.
        Paginator::useBootstrapFive();

        // Gate 9b: sanction checks read one snapshot per HTTP request (see SanctionSnapshot).
        Event::listen(Routing::class, fn () => $this->app->make(SanctionSnapshot::class)->begin());
        Event::listen(RequestHandled::class, fn () => $this->app->make(SanctionSnapshot::class)->end());

        View::composer('layouts.app', function ($view) {
            try {
                $ticker = app(TickerService::class)->snapshot();
            } catch (\Exception $e) {
                $ticker = ['usd' => null, 'sjc' => null];
            }
            $view->with('ticker', $ticker);
            // Sections follow the reader's edition: Quốc tế has no Thời sự, so it is not offered there.
            $navigation = app(CategoryList::class)->active();
            try {
                $sections = app(HomeEdition::class)->catalog()['sections'] ?? null;
                if (is_array($sections)) {
                    $navigation = $navigation->filter(fn ($c) => in_array((string) $c->getKey(), $sections, true))->values();
                }
            } catch (\Throwable) {
                // A cache or store outage keeps the full section list.
            }
            $view->with('navigationCategories', $navigation);
            $view->with('currentEdition', app(Edition::class)->current());
        });
    }
}
