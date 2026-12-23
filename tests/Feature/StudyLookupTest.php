<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyItem;
use App\Models\StudyWord;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.stripe.pro_price_id' => 'price_study_test',
            'ai.gemini.key' => 'test-gemini-key',
            'ai.gemini.model' => 'gemini-flash-lite-latest',
            'study.lookup.ai' => true,
            'study.lookup.model' => null,
            'study.lookup.daily_cap' => 200,
        ]);
        StudyItem::query()->delete();
        StudyWord::query()->delete();
        DB::connection('mongodb')->getCollection('study_lookups')->deleteMany([]);
    }

    public function test_word_lookup_returns_normalized_fields_and_caches_without_consuming_cap(): void
    {
        config(['study.lookup.daily_cap' => 2]);

        $owner = $this->proUser();
        $item = $this->createReadyItem($owner, 'ja', ['気象庁は東京で桜が開花したと発表しました。']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->geminiPayload([
                    'headword' => '開花',
                    'reading' => 'かいか',
                    'part_of_speech' => 'danh từ',
                    'meanings' => ['sự nở hoa', 'bắt đầu nở'],
                    'level' => 'N2',
                ]))
                ->push($this->geminiPayload([
                    'headword' => '発表',
                    'reading' => 'はっぴょう',
                    'part_of_speech' => 'danh từ',
                    'meanings' => ['sự công bố'],
                    'level' => 'N3',
                ])),
        ]);

        $first = $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => '  開花  ',
            'context' => '気象庁は東京で桜が開花したと発表しました。',
        ]);

        $first->assertOk()->assertExactJson([
            'mode' => 'word',
            'headword' => '開花',
            'reading' => 'かいか',
            'part_of_speech' => 'danh từ',
            'meanings' => ['sự nở hoa', 'bắt đầu nở'],
            'level' => 'N2',
        ]);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request): bool {
            $body = $request->data();

            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && ($body['generationConfig']['responseMimeType'] ?? null) === 'application/json'
                && isset($body['generationConfig']['responseJsonSchema'])
                && ! array_key_exists('thinkingConfig', $body['generationConfig'] ?? []);
        });

        // Second identical lookup hits Mongo cache: no HTTP call and no cap consumption.
        $second = $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => '開花',
            'context' => '別の文でも同じキャッシュを使う。',
        ]);

        $second->assertOk()->assertExactJson([
            'mode' => 'word',
            'headword' => '開花',
            'reading' => 'かいか',
            'part_of_speech' => 'danh từ',
            'meanings' => ['sự nở hoa', 'bắt đầu nở'],
            'level' => 'N2',
        ]);

        Http::assertSentCount(1);

        // Because the cache hit did not consume the cap of 2, a second distinct word succeeds.
        $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => '発表',
            'context' => '気象庁は東京で桜が開花したと発表しました。',
        ])->assertOk()->assertJson(['headword' => '発表']);

        Http::assertSentCount(2);
    }

    public function test_daily_cap_returns_429_on_second_distinct_word(): void
    {
        config(['study.lookup.daily_cap' => 1]);

        $owner = $this->proUser();
        $item = $this->createReadyItem($owner, 'en', ['Global markets rallied after the central bank statement.']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response($this->geminiPayload([
                'headword' => 'rally',
                'reading' => '/ˈræl.i/',
                'part_of_speech' => 'động từ',
                'meanings' => ['tăng điểm trở lại'],
                'level' => 'B2',
            ])),
        ]);

        $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => 'rallied',
            'context' => 'Global markets rallied after the central bank statement.',
        ])->assertOk();

        $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => 'markets',
            'context' => 'Global markets rallied after the central bank statement.',
        ])->assertStatus(429)
            ->assertJson(['message' => 'Hôm nay bạn đã tra khá nhiều, mai tra tiếp nhé.']);

        Http::assertSentCount(1);
    }

    public function test_provider_failure_and_invalid_json_shape_return_503_without_caching(): void
    {
        $owner = $this->proUser();
        $item = $this->createReadyItem($owner, 'en', ['Inflation slowed across major economies this quarter.']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Internal error']], 500)
                ->push($this->geminiPayload([
                    'headword' => 'inflation',
                    'reading' => '/ɪnˈfleɪ.ʃən/',
                    'part_of_speech' => 'danh từ',
                    'meanings' => ['lạm phát'],
                    'level' => 'INVALID_LEVEL',
                ])),
        ]);

        $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => 'Inflation',
        ])->assertStatus(503)
            ->assertJson(['message' => 'Chưa tra được lúc này, thử lại sau ít phút.']);

        $this->actingAs($owner)->postJson(route('study.lookup', $item), [
            'text' => 'economies',
        ])->assertStatus(503)
            ->assertJson(['message' => 'Chưa tra được lúc này, thử lại sau ít phút.']);

        $this->assertSame(
            0,
            DB::connection('mongodb')->getCollection('study_lookups')->countDocuments(),
        );
    }

    public function test_other_user_gets_404_and_non_pro_is_blocked(): void
    {
        $owner = $this->proUser();
        $otherPro = $this->proUser();
        $freeUser = User::factory()->create(['email_verified_at' => now()]);

        $ownerItem = $this->createReadyItem($owner, 'en', ['Owner study text paragraph.']);
        $freeItem = $this->createReadyItem($freeUser, 'en', ['Lapsed pro study text paragraph.']);

        $this->actingAs($otherPro)
            ->postJson(route('study.lookup', $ownerItem), ['text' => 'Owner'])
            ->assertNotFound();

        $this->actingAs($otherPro)
            ->postJson(route('study.words.store', $ownerItem), ['headword' => 'Owner'])
            ->assertNotFound();

        $this->actingAs($freeUser)
            ->postJson(route('study.lookup', $freeItem), ['text' => 'Lapsed'])
            ->assertStatus(402);

        $this->actingAs($freeUser)
            ->postJson(route('study.words.store', $freeItem), ['headword' => 'Lapsed'])
            ->assertStatus(402);
    }

    public function test_saving_same_word_twice_updates_in_place_and_article_page_shows_chip_to_owner(): void
    {
        $owner = $this->proUser();
        $otherPro = $this->proUser();
        $article = $this->createArticle(
            url: 'https://www.bbc.com/news/world-study-words',
            title: 'Tokyo Cherry Blossoms',
            description: 'RSS lead text.',
            edition: Edition::NHAT_BAN,
        );

        $item = StudyItem::create([
            'user_id' => (string) $owner->id,
            'article_id' => (string) $article->id,
            'source_url' => $article->original_url,
            'title' => $article->title,
            'lang' => 'ja',
            'paragraphs' => ['気象庁は東京で桜が開花したと発表しました。'],
            'origin' => StudyItem::ORIGIN_CAPTURE,
            'status' => StudyItem::STATUS_READY,
        ]);

        $this->actingAs($owner)->postJson(route('study.words.store', $item), [
            'headword' => '開花',
            'reading' => 'かいか',
            'meaning' => 'nở hoa',
            'sentence' => '気象庁は東京で桜が開花したと発表しました。',
        ])->assertCreated()
            ->assertJsonPath('word.headword', '開花')
            ->assertJsonPath('word.meaning', 'nở hoa');

        $this->actingAs($owner)->postJson(route('study.words.store', $item), [
            'headword' => '開花',
            'reading' => 'かいか',
            'meaning' => 'sự nở hoa anh đào',
            'sentence' => '気象庁は東京で桜が開花したと発表しました。',
        ])->assertCreated()
            ->assertJsonPath('word.headword', '開花')
            ->assertJsonPath('word.meaning', 'sự nở hoa anh đào');

        $words = StudyWord::where('user_id', (string) $owner->id)
            ->where('lang', 'ja')
            ->where('headword', '開花')
            ->get();

        $this->assertCount(1, $words);
        $this->assertSame('sự nở hoa anh đào', $words->first()->meaning);

        $articleUrl = route('articles.show', $article->slug);

        $this->actingAs($owner)
            ->get($articleUrl)
            ->assertOk()
            ->assertSee('Từ đã lưu (1)')
            ->assertSee('開花')
            ->assertSee('sự nở hoa anh đào')
            ->assertSee(route('study.lookup', $item), false)
            ->assertSee(route('study.words.store', $item), false);

        $this->actingAs($otherPro)
            ->get($articleUrl)
            ->assertOk()
            ->assertDontSee('Từ đã lưu (1)')
            ->assertDontSee('sự nở hoa anh đào');
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function geminiPayload(array $json): array
    {
        return [
            'candidates' => [
                [
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [
                            ['text' => json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $paragraphs
     */
    private function createReadyItem(User $user, string $lang, array $paragraphs): StudyItem
    {
        return StudyItem::create([
            'user_id' => (string) $user->id,
            'article_id' => null,
            'source_url' => 'https://example.com/study-'.Str::random(6),
            'title' => 'Study test item',
            'lang' => $lang,
            'paragraphs' => $paragraphs,
            'origin' => StudyItem::ORIGIN_PASTE,
            'status' => StudyItem::STATUS_READY,
        ]);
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
