<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Jobs\FetchStudyText;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.pro_price_id' => 'price_study_test']);
        StudyItem::query()->delete();
    }

    public function test_the_page_is_open_to_everyone_and_free_accounts_see_what_they_keep(): void
    {
        $this->get(route('study.index'))->assertOk()->assertDontSee('id="hoc-kept"', false);
        $this->get(route('study.paste'))->assertRedirect(route('login'));

        $reader = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($reader)->get(route('study.index'))->assertOk()->assertSee('id="hoc-kept"', false);
        $this->get(route('study.paste'))->assertOk();
    }

    public function test_paste_creates_cleaned_item_and_enforces_caps(): void
    {
        $proUser = $this->proUser();

        $response = $this->actingAs($proUser)->post(route('study.paste.store'), [
            'title' => "  <b>Breaking</b>   News \n",
            'source_url' => 'https://example.com/story-1',
            'text' => "<p>First   paragraph\twith <strong>HTML</strong>.</p>\n\n<script>alert(1)</script>\n\nCopyright 2026 Example\n\nSecond paragraph here.",
        ]);

        $item = StudyItem::where('user_id', (string) $proUser->id)
            ->where('source_url', 'https://example.com/story-1')
            ->firstOrFail();

        $response->assertRedirect(route('study.show', $item));
        $this->assertSame('Breaking News', $item->title);
        $this->assertSame(StudyItem::ORIGIN_PASTE, $item->origin);
        $this->assertSame(StudyItem::STATUS_READY, $item->status);
        $this->assertSame('en', $item->lang);
        $this->assertSame([
            'First paragraph with HTML.',
            'Second paragraph here.',
        ], $item->paragraphs);

        $overCapText = implode("\n\n", array_map(
            fn (int $i) => "Paragraph {$i}: ".str_repeat('a', 220),
            range(1, 250),
        ));

        $capResponse = $this->actingAs($proUser)->post(route('study.paste.store'), [
            'title' => str_repeat('T', 350),
            'text' => $overCapText,
        ]);

        $capped = StudyItem::where('user_id', (string) $proUser->id)
            ->whereNull('source_url')
            ->firstOrFail();

        $capResponse->assertRedirect(route('study.show', $capped));
        $this->assertLessThanOrEqual(300, mb_strlen($capped->title, 'UTF-8'));
        $this->assertLessThanOrEqual(200, count($capped->paragraphs));
        $this->assertLessThanOrEqual(40000, mb_strlen(implode('', $capped->paragraphs), 'UTF-8'));
    }

    public function test_another_users_item_returns_404(): void
    {
        $owner = $this->proUser();
        $other = $this->proUser();

        $item = StudyItem::create([
            'user_id' => (string) $owner->id,
            'article_id' => null,
            'source_url' => 'https://example.com/private-item',
            'title' => 'Private study note',
            'lang' => 'en',
            'paragraphs' => ['Only the owner should ever see this paragraph.'],
            'origin' => StudyItem::ORIGIN_PASTE,
            'status' => StudyItem::STATUS_READY,
        ]);

        $this->actingAs($other)
            ->get(route('study.show', $item))
            ->assertNotFound();

        $this->actingAs($other)
            ->delete(route('study.destroy', $item))
            ->assertNotFound();

        $this->assertNotNull($item->fresh());
    }

    public function test_from_article_bbc_dispatches_fetch_job_and_blocks_disallowed_redirects(): void
    {
        Queue::fake();

        $proUser = $this->proUser();
        $article = $this->createArticle(
            url: 'https://www.bbc.com/news/world-12345',
            title: 'BBC World Report',
            description: 'Short lead from RSS.',
            edition: Edition::QUOC_TE,
        );

        $response = $this->actingAs($proUser)
            ->post(route('study.fromArticle', $article));

        $item = StudyItem::where('user_id', (string) $proUser->id)
            ->where('source_url', $article->original_url)
            ->firstOrFail();

        $response->assertRedirect(route('articles.show', $article->slug).'#hoc');
        $this->assertSame(StudyItem::STATUS_FETCHING, $item->status);
        Queue::assertPushedOn('images', FetchStudyText::class, fn (FetchStudyText $job) => $job->studyItemId === (string) $item->id);

        $this->actingAs($proUser)
            ->getJson(route('study.show', $item))
            ->assertOk()
            ->assertJson(['status' => StudyItem::STATUS_FETCHING]);

        $redirectItem = StudyItem::create([
            'user_id' => (string) $proUser->id,
            'article_id' => (string) $article->id,
            'source_url' => 'https://www.bbc.com/news/redirect-out',
            'title' => 'Redirect test',
            'lang' => 'en',
            'paragraphs' => [],
            'origin' => StudyItem::ORIGIN_FETCH,
            'status' => StudyItem::STATUS_FETCHING,
        ]);

        Http::fake([
            'https://www.bbc.com/news/world-12345' => Http::response(
                '<html><body><nav><p>Navigation paragraph that should be ignored completely.</p></nav>'
                .'<article><p>Too short</p>'
                .'<p>First real BBC News paragraph with plenty of words to study carefully.</p>'
                .'<p>Second real BBC News paragraph discussing global events in clear English.</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
            'https://www.bbc.com/news/redirect-out' => Http::response(
                '',
                302,
                ['Location' => 'https://evil.example/secret-article'],
            ),
            'https://evil.example/*' => Http::response(
                '<article><p>Secret content from a disallowed host that must never be stored.</p></article>',
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
        ]);

        (new FetchStudyText((string) $item->id))->handle();
        $item->refresh();

        $this->assertSame(StudyItem::STATUS_READY, $item->status);
        $this->assertSame(StudyItem::ORIGIN_FETCH, $item->origin);
        $this->assertSame([
            'First real BBC News paragraph with plenty of words to study carefully.',
            'Second real BBC News paragraph discussing global events in clear English.',
        ], $item->paragraphs);

        (new FetchStudyText((string) $redirectItem->id))->handle();
        $redirectItem->refresh();

        $this->assertSame(StudyItem::STATUS_FAILED, $redirectItem->status);
        $this->assertSame([], $redirectItem->paragraphs);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
    }

    public function test_from_article_nhk_creates_summary_without_job_and_capture_replaces_it(): void
    {
        Queue::fake();

        $proUser = $this->proUser();
        $article = $this->createArticle(
            url: 'https://news.web.nhk/news/html/20261210/k100123456.html',
            title: '東京で桜が開花',
            description: '気象庁は東京で桜が開花したと発表しました。',
            edition: Edition::NHAT_BAN,
        );

        $response = $this->actingAs($proUser)
            ->post(route('study.fromArticle', $article));

        Queue::assertNotPushed(FetchStudyText::class);

        $item = StudyItem::where('user_id', (string) $proUser->id)
            ->where('source_url', $article->original_url)
            ->firstOrFail();

        $response->assertRedirect(route('articles.show', $article->slug).'#hoc');
        $this->assertSame(StudyItem::ORIGIN_EXCERPT, $item->origin);
        $this->assertTrue($item->needsCaptureFromSource());
        $this->assertSame(StudyItem::STATUS_READY, $item->status);
        $this->assertSame('ja', $item->lang);
        $this->assertSame(['気象庁は東京で桜が開花したと発表しました。'], $item->paragraphs);

        $captureResponse = $this->actingAs($proUser)
            ->postJson(route('study.capture.store'), [
                'title' => '東京で桜が開花',
                'url' => $article->original_url,
                'paragraphs' => [
                    '気象庁は東京で桜が開花したと発表しました。',
                    '平年より3日早い開花となり、多くの人が公園を訪れています。',
                ],
            ]);

        $captureResponse
            ->assertOk()
            ->assertJson(['url' => route('articles.show', $article->slug).'#hoc']);

        $this->assertSame(
            1,
            StudyItem::where('user_id', (string) $proUser->id)
                ->where('source_url', $article->original_url)
                ->count(),
        );

        $item->refresh();
        $this->assertSame(StudyItem::ORIGIN_CAPTURE, $item->origin);
        $this->assertSame('ja', $item->lang);
        $this->assertSame([
            '気象庁は東京で桜が開花したと発表しました。',
            '平年より3日早い開花となり、多くの人が公園を訪れています。',
        ], $item->paragraphs);
    }

    public function test_article_page_shows_full_text_to_owner_only_and_links_back_from_study_routes(): void
    {
        $owner = $this->proUser();
        $otherPro = $this->proUser();
        $article = $this->createArticle(
            url: 'https://www.bbc.com/news/world-owner-only',
            title: 'BBC Owner Study Article',
            description: 'Short lead from RSS.',
            edition: Edition::QUOC_TE,
        );

        $item = StudyItem::create([
            'user_id' => (string) $owner->id,
            'article_id' => (string) $article->id,
            'source_url' => $article->original_url,
            'title' => $article->title,
            'lang' => 'en',
            'paragraphs' => [
                'Owner full study paragraph one.',
                'Owner full study paragraph two.',
            ],
            'origin' => StudyItem::ORIGIN_FETCH,
            'status' => StudyItem::STATUS_READY,
        ]);

        $articleUrl = route('articles.show', $article->slug);

        $this->actingAs($owner)
            ->get($articleUrl)
            ->assertOk()
            ->assertSee('Toàn văn để học')
            ->assertSee('Owner full study paragraph one.')
            ->assertSee('Owner full study paragraph two.')
            ->assertSee('Đang học')
            ->assertDontSeeText('Short lead from RSS.');

        $this->actingAs($otherPro)
            ->get($articleUrl)
            ->assertOk()
            ->assertSeeText('Short lead from RSS.')
            ->assertSee('Học bài này')
            ->assertDontSee('Owner full study paragraph one.')
            ->assertDontSee('Toàn văn để học');

        $this->get($articleUrl)
            ->assertOk()
            ->assertSeeText('Short lead from RSS.')
            ->assertDontSee('Owner full study paragraph one.');

        $this->actingAs($owner)
            ->get(route('study.show', $item))
            ->assertRedirect($articleUrl.'#hoc');

        $this->actingAs($owner)
            ->get(route('study.index'))
            ->assertOk()
            ->assertSee($articleUrl.'#hoc', false);

        $this->actingAs($owner)
            ->delete(route('study.destroy', $item))
            ->assertRedirect($articleUrl);

        $this->assertNull($item->fresh());
    }

    public function test_capture_attaches_to_existing_nhk_article_and_article_page_shows_text(): void
    {
        $owner = $this->proUser();
        $otherPro = $this->proUser();
        $article = $this->createArticle(
            url: 'https://news.web.nhk/news/html/20261210/k100999888.html',
            title: '東京で新駅が開業',
            description: 'NHK summary lead.',
            edition: Edition::NHAT_BAN,
        );

        $articleUrl = route('articles.show', $article->slug);

        $captureResponse = $this->actingAs($owner)
            ->postJson(route('study.capture.store'), [
                'title' => '東京で新駅が開業',
                'url' => $article->original_url,
                'paragraphs' => [
                    '東京都心で新しい駅が今朝開業しました。',
                    '多くの利用者が記念の列車に乗車しました。',
                ],
            ]);

        $captureResponse
            ->assertOk()
            ->assertJson(['url' => $articleUrl.'#hoc']);

        $item = StudyItem::where('user_id', (string) $owner->id)
            ->where('article_id', (string) $article->id)
            ->firstOrFail();

        $this->assertSame('ja', $item->lang);
        $this->assertSame(StudyItem::ORIGIN_CAPTURE, $item->origin);
        $this->assertSame(StudyItem::STATUS_READY, $item->status);

        $this->actingAs($owner)
            ->get($articleUrl)
            ->assertOk()
            ->assertSee('Toàn văn để học')
            ->assertSee('東京都心で新しい駅が今朝開業しました。')
            ->assertSee('多くの利用者が記念の列車に乗車しました。')
            ->assertSee('Noto+Sans+JP', false)
            ->assertDontSeeText('NHK summary lead.');

        $this->actingAs($otherPro)
            ->get($articleUrl)
            ->assertOk()
            ->assertSeeText('NHK summary lead.')
            ->assertDontSee('東京都心で新しい駅が今朝開業しました。');
    }

    public function test_a_readers_paste_is_shown_and_never_replaced_while_an_old_excerpt_still_is(): void
    {
        Queue::fake();
        $reader = $this->proUser();
        $article = $this->createArticle(
            url: 'https://news.web.nhk/news/html/20261210/k100777666.html',
            title: '新しい図書館が開館',
            description: 'NHK summary lead.',
            edition: Edition::NHAT_BAN,
        );
        $this->actingAs($reader)->post(route('study.fromArticle', $article));

        // Rows from before ORIGIN_EXCERPT existed hold the description under `paste`.
        $item = StudyItem::where('user_id', (string) $reader->id)->firstOrFail();
        $item->update(['origin' => StudyItem::ORIGIN_PASTE]);
        $this->assertTrue($item->fresh()->needsCaptureFromSource());

        $this->post(route('study.paste.store'), [
            'title' => $article->title,
            'source_url' => $article->original_url,
            'text' => "図書館は今朝開館しました。\n\n多くの人が訪れました。",
        ]);
        $this->get(route('articles.show', $article->slug))->assertOk()->assertSee('多くの人が訪れました。');

        // The button pressed again in a tab opened before the paste.
        $this->post(route('study.fromArticle', $article));
        $this->assertSame(['図書館は今朝開館しました。', '多くの人が訪れました。'], $item->fresh()->paragraphs);

        // The same on a publisher whose page can be fetched.
        $bbc = $this->createArticle('https://www.bbc.com/news/world-pasted', 'BBC pasted', 'Short lead.', Edition::QUOC_TE);
        $this->post(route('study.paste.store'), [
            'title' => $bbc->title, 'source_url' => $bbc->original_url, 'text' => 'The full text the reader pasted.',
        ]);
        $this->post(route('study.fromArticle', $bbc));
        $pasted = StudyItem::where('source_url', $bbc->original_url)->firstOrFail();
        $this->assertSame([StudyItem::STATUS_READY, (string) $bbc->id], [$pasted->status, $pasted->article_id]);
        Queue::assertNotPushed(FetchStudyText::class);
    }

    public function test_a_paste_that_lands_during_the_fetch_wins_over_its_result(): void
    {
        $reader = $this->proUser();
        $pages = [
            'https://www.bbc.com/news/fetch-ok' => Http::response('<article><p>A fetched paragraph with plenty of words to study carefully.</p></article>', 200, ['Content-Type' => 'text/html']),
            'https://www.bbc.com/news/fetch-gone' => Http::response('', 404),
        ];
        Http::fake(function ($request) use ($pages) {
            StudyItem::where('source_url', $request->url())->firstOrFail()->update([
                'paragraphs' => ['Pasted by the reader.'], 'origin' => StudyItem::ORIGIN_PASTE, 'status' => StudyItem::STATUS_READY,
            ]);

            return $pages[$request->url()];
        });

        foreach (array_keys($pages) as $url) {
            $item = StudyItem::create([
                'user_id' => (string) $reader->id, 'source_url' => $url, 'title' => 'Race', 'lang' => 'en',
                'origin' => StudyItem::ORIGIN_FETCH, 'status' => StudyItem::STATUS_FETCHING,
            ]);
            (new FetchStudyText((string) $item->id))->handle();
            (new FetchStudyText((string) $item->id))->handle(); // a late duplicate finds nothing to do

            $item->refresh();
            $this->assertSame([StudyItem::STATUS_READY, StudyItem::ORIGIN_PASTE, ['Pasted by the reader.']], [$item->status, $item->origin, $item->paragraphs]);
        }
        Http::assertSentCount(2);
    }

    private function proUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        DB::connection('mongodb')->table('subscriptions')->insert([
            'user_id' => (string) $user->id,
            'type' => 'pro',
            'stripe_subscription_id' => 'sub_study_'.Str::random(8),
            'status' => 'active',
            'price_id' => 'price_study_test',
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function createArticle(string $url, string $title, string $description, string $edition): Article
    {
        $suffix = Str::lower(Str::random(6));
        $category = Category::create([
            'name' => 'Thế giới '.$suffix,
            'slug' => 'the-gioi-'.$suffix,
        ]);

        $source = Source::create([
            'name' => 'Study Source '.$suffix,
            'url' => 'https://example.com',
            'feed_url' => 'https://example.com/rss-'.$suffix,
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 3,
            'edition' => $edition,
        ]);

        return Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => $title,
            'slug' => 'study-article-'.$suffix,
            'description' => $description,
            'original_url' => $url,
            'published_at' => now(),
        ]);
    }
}
