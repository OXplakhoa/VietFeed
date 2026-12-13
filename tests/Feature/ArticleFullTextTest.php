<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Jobs\FetchStudyText;
use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArticleFullTextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.pro_price_id' => 'price_fulltext_test']);
        ArticleText::query()->delete();
        StudyItem::query()->delete();
    }

    public function test_job_stores_reading_minutes_and_ready_article_text_for_tuoitre(): void
    {
        $article = $this->createArticle(
            url: 'https://tuoitre.vn/bai-viet-toan-van-123.htm',
            title: 'Bài viết toàn văn từ Tuổi Trẻ',
            description: 'Tóm tắt ngắn từ RSS.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );

        $paragraphOne = 'Đoạn văn thứ nhất trình bày diễn biến chính của sự kiện trong ngày '.implode(' ', array_fill(0, 100, 'thông'));
        $paragraphTwo = 'Đoạn văn thứ hai phân tích thêm tác động đối với đời sống người dân '.implode(' ', array_fill(0, 100, 'tin'));

        $html = <<<HTML
<html>
<body>
    <div class="detail-content">
        <figure>
            <p>Chú thích ảnh nằm trong figure không được đưa vào nội dung.</p>
            <figcaption><p>Ảnh minh họa từ tòa soạn cũng phải bị loại bỏ.</p></figcaption>
        </figure>
        <p>Quá ngắn</p>
        <p>{$paragraphOne}</p>
        <p>{$paragraphTwo}</p>
        <footer><p>Thông tin cuối trang trong footer phải bị loại bỏ hoàn toàn.</p></footer>
    </div>
</body>
</html>
HTML;

        Http::fake([
            'https://tuoitre.vn/bai-viet-toan-van-123.htm' => Http::response(
                $html,
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
        ]);

        (new MeasureReadingTime((string) $article->getKey()))->handle();

        $freshArticle = $article->fresh();
        $this->assertSame(1, $freshArticle->reading_minutes);

        $articleText = ArticleText::find((string) $article->getKey());
        $this->assertNotNull($articleText);
        $this->assertSame(ArticleText::STATUS_READY, $articleText->status);
        $this->assertSame('tuoitre.vn', $articleText->host);
        $this->assertSame(1, $articleText->attempts);
        $this->assertNotNull($articleText->fetched_at);
        $this->assertSame([$paragraphOne, $paragraphTwo], $articleText->paragraphs);
        $this->assertSame(mb_strlen($paragraphOne.$paragraphTwo, 'UTF-8'), $articleText->chars);

        // Running again once ready is a no-op with no extra HTTP request.
        (new MeasureReadingTime((string) $article->getKey()))->handle();
        Http::assertSentCount(1);
    }

    public function test_job_marks_too_few_paragraphs_failed_and_unsupported_host_without_http_request(): void
    {
        $shortArticle = $this->createArticle(
            url: 'https://tuoitre.vn/chi-mot-doan.htm',
            title: 'Bài chỉ có một đoạn văn',
            description: 'Tóm tắt ngắn.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );
        $unsupportedArticle = $this->createArticle(
            url: 'https://www.asahi.com/articles/AST202612130001.html',
            title: '朝日新聞の記事',
            description: '要約のみ。',
            sourceName: 'Asahi Shimbun',
            edition: Edition::NHAT_BAN,
        );

        Http::fake([
            'https://tuoitre.vn/chi-mot-doan.htm' => Http::response(
                '<html><body><div class="detail-content"><p>Chỉ có một đoạn văn duy nhất dài hơn hai mươi ký tự nhưng vẫn chưa đủ hai đoạn.</p></div></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
        ]);

        (new MeasureReadingTime((string) $shortArticle->getKey()))->handle();
        (new MeasureReadingTime((string) $unsupportedArticle->getKey()))->handle();

        $failedText = ArticleText::find((string) $shortArticle->getKey());
        $this->assertNotNull($failedText);
        $this->assertSame(ArticleText::STATUS_FAILED, $failedText->status);
        $this->assertSame('tuoitre.vn', $failedText->host);
        $this->assertSame([], $failedText->paragraphs);
        $this->assertSame(1, $failedText->attempts);

        $unsupportedText = ArticleText::find((string) $unsupportedArticle->getKey());
        $this->assertNotNull($unsupportedText);
        $this->assertSame(ArticleText::STATUS_UNSUPPORTED, $unsupportedText->status);
        $this->assertSame('asahi.com', $unsupportedText->host);
        $this->assertSame([], $unsupportedText->paragraphs);
        $this->assertSame(0, $unsupportedText->attempts);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'asahi.com'));
    }

    public function test_article_page_shows_full_text_and_credit_and_avoids_duplication_with_ready_study_item(): void
    {
        $proUser = $this->proUser();
        $article = $this->createArticle(
            url: 'https://tuoitre.vn/bai-bao-hien-thi-toan-van.htm',
            title: 'Bài báo hiển thị toàn văn trên VietFeed',
            description: 'Đoạn mô tả RSS ngắn không nên lặp lại khi có toàn văn.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );

        $paragraphOne = 'Đoạn toàn văn thứ nhất rất đầy đủ để người đọc theo dõi trọn vẹn nội dung bài báo trên VietFeed mà không cần mở nhiều trang.';
        $paragraphTwo = 'Đoạn toàn văn thứ hai bổ sung thông tin bối cảnh và các số liệu quan trọng được phóng viên ghi nhận trực tiếp tại hiện trường.';

        ArticleText::create([
            '_id' => (string) $article->getKey(),
            'paragraphs' => [$paragraphOne, $paragraphTwo],
            'status' => ArticleText::STATUS_READY,
            'host' => 'tuoitre.vn',
            'chars' => mb_strlen($paragraphOne.$paragraphTwo, 'UTF-8'),
            'fetched_at' => now(),
            'attempts' => 1,
        ]);

        $articleUrl = route('articles.show', $article->slug);

        $this->get($articleUrl)
            ->assertOk()
            ->assertSee($paragraphOne)
            ->assertSee($paragraphTwo)
            ->assertSee('Nguồn: Tuổi Trẻ')
            ->assertSee($article->original_url, false)
            ->assertSee('lang="vi"', false)
            ->assertDontSee('Đoạn mô tả RSS ngắn không nên lặp lại khi có toàn văn.');

        StudyItem::create([
            'user_id' => (string) $proUser->id,
            'article_id' => (string) $article->getKey(),
            'source_url' => $article->original_url,
            'title' => $article->title,
            'lang' => 'vi',
            'paragraphs' => [$paragraphOne, $paragraphTwo],
            'origin' => StudyItem::ORIGIN_FETCH,
            'status' => StudyItem::STATUS_READY,
        ]);

        $proResponse = $this->actingAs($proUser)
            ->get($articleUrl)
            ->assertOk()
            ->assertSee('Toàn văn để học')
            ->assertDontSee('Đoạn mô tả RSS ngắn không nên lặp lại khi có toàn văn.');

        $html = $proResponse->getContent();
        $this->assertSame(1, substr_count($html, $paragraphOne));
        $this->assertSame(1, substr_count($html, $paragraphTwo));
    }

    public function test_from_article_uses_ready_article_text_without_dispatching_fetch_study_text(): void
    {
        Queue::fake();

        $proUser = $this->proUser();
        $article = $this->createArticle(
            url: 'https://www.bbc.com/news/world-ready-text-123',
            title: 'BBC Ready Text Story',
            description: 'Short RSS summary.',
            sourceName: 'BBC News',
            edition: Edition::QUOC_TE,
        );

        $paragraphs = [
            'First stored BBC paragraph with enough detail for study mode right away without re-fetching.',
            'Second stored BBC paragraph explaining the international reaction in clear and natural English.',
        ];

        ArticleText::create([
            '_id' => (string) $article->getKey(),
            'paragraphs' => $paragraphs,
            'status' => ArticleText::STATUS_READY,
            'host' => 'bbc.com',
            'chars' => mb_strlen(implode('', $paragraphs), 'UTF-8'),
            'fetched_at' => now(),
            'attempts' => 1,
        ]);

        $this->actingAs($proUser)
            ->post(route('study.fromArticle', $article))
            ->assertRedirect(route('articles.show', $article->slug).'#hoc');

        Queue::assertNotPushed(FetchStudyText::class);

        $item = StudyItem::where('user_id', (string) $proUser->id)
            ->where('article_id', (string) $article->getKey())
            ->firstOrFail();

        $this->assertSame(StudyItem::ORIGIN_FETCH, $item->origin);
        $this->assertSame(StudyItem::STATUS_READY, $item->status);
        $this->assertSame('en', $item->lang);
        $this->assertSame($paragraphs, $item->paragraphs);
    }

    public function test_opening_article_without_article_text_dispatches_measure_reading_time(): void
    {
        Queue::fake();

        $article = $this->createArticle(
            url: 'https://tuoitre.vn/bai-chua-co-toan-van.htm',
            title: 'Bài chưa có toàn văn',
            description: 'Tóm tắt ban đầu từ RSS.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );

        $this->get(route('articles.show', $article->slug))
            ->assertOk()
            ->assertSee('Tóm tắt ban đầu từ RSS.');

        Queue::assertPushed(MeasureReadingTime::class, 1);
        Queue::assertPushed(
            MeasureReadingTime::class,
            fn (MeasureReadingTime $job): bool => $job->articleId === (string) $article->getKey(),
        );
    }

    private function proUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        DB::connection('mongodb')->table('subscriptions')->insert([
            'user_id' => (string) $user->id,
            'type' => 'pro',
            'stripe_subscription_id' => 'sub_fulltext_'.Str::random(8),
            'status' => 'active',
            'price_id' => 'price_fulltext_test',
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function createArticle(
        string $url,
        string $title,
        string $description,
        string $sourceName,
        string $edition,
    ): Article {
        $suffix = Str::lower(Str::random(6));
        $category = Category::create([
            'name' => 'Thời sự '.$suffix,
            'slug' => 'thoi-su-'.$suffix,
        ]);

        $source = Source::create([
            'name' => $sourceName,
            'url' => 'https://example.com',
            'feed_url' => 'https://example.com/rss-'.$suffix,
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
            'edition' => $edition,
        ]);

        return Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => $title,
            'slug' => 'fulltext-article-'.$suffix,
            'description' => $description,
            'original_url' => $url,
            'published_at' => now(),
            'reading_minutes' => null,
        ]);
    }
}
