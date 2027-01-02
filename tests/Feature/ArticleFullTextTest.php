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
            ->assertDontSeeText('Đoạn mô tả RSS ngắn không nên lặp lại khi có toàn văn.');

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
            ->assertDontSeeText('Đoạn mô tả RSS ngắn không nên lặp lại khi có toàn văn.');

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

    public function test_job_marks_excluded_host_paths_unsupported_without_http_request(): void
    {
        $bbcVideo = $this->createArticle(
            url: 'https://www.bbc.co.uk/sport/football/videos/c38x0n7d09glo?at_medium=RSS',
            title: 'La Liga highlights',
            description: 'Video highlights.',
            sourceName: 'BBC Sport',
            edition: Edition::QUOC_TE,
        );
        $guardianLive = $this->createArticle(
            url: 'https://www.theguardian.com/sport/live/2026/dec/12/horse-racing-live',
            title: 'Horse racing live',
            description: 'Live blog.',
            sourceName: 'The Guardian',
            edition: Edition::QUOC_TE,
        );
        $dantriShort = $this->createArticle(
            url: 'https://dantri.com.vn/dt360/giai-cuu-cay-di-san-112-nam-tuoi-20261212172148712.htm',
            title: 'Giải cứu cây di sản',
            description: 'Video ngắn DT360.',
            sourceName: 'Dân trí',
            edition: Edition::VIET_NAM,
        );

        Http::fake();

        foreach ([$bbcVideo, $guardianLive, $dantriShort] as $article) {
            (new MeasureReadingTime((string) $article->getKey()))->handle();

            $articleText = ArticleText::find((string) $article->getKey());
            $this->assertNotNull($articleText);
            $this->assertSame(ArticleText::STATUS_UNSUPPORTED, $articleText->status);
            $this->assertSame([], $articleText->paragraphs);
            $this->assertSame(0, $articleText->attempts);
        }

        Http::assertNothingSent();
    }

    public function test_job_extracts_guardian_key_takeaways_list_and_skips_nested_captions_and_link_cards(): void
    {
        $article = $this->createArticle(
            url: 'https://www.theguardian.com/global/2026/dec/13/four-key-items-example',
            title: 'The four key items',
            description: 'Standfirst summary.',
            sourceName: 'The Guardian',
            edition: Edition::QUOC_TE,
        );

        $intro = 'The run-up to Christmas is always stressful, with too much to do and too little time to do it in for ministers.';
        $itemOne = 'After years of heated debate about the BBC licence fee, ministers must finally make a long-term funding decision.';
        $itemTwo = 'Ministers also face a deadline on energy policy and the zero-emission vehicles mandate after the consultation closed.';

        $html = <<<HTML
<html>
<body>
    <article>
        <div data-gu-name="body">
            <p>{$intro}</p>
            <figure data-spacefinder-type="model.dotcomrendering.pageElements.KeyTakeawaysBlockElement">
                <ol>
                    <li>
                        <h3>1. Tomorrow's world</h3>
                        <p>{$itemOne}</p>
                        <figure data-spacefinder-type="model.dotcomrendering.pageElements.ImageBlockElement">
                            <figcaption><p>An inline photo caption that must remain excluded from article text.</p></figcaption>
                        </figure>
                    </li>
                    <li>
                        <h3>2. Energy choices</h3>
                        <p>{$itemTwo}</p>
                    </li>
                </ol>
            </figure>
            <ul>
                <li><a href="/related"><p>Related headline wrapped inside an anchor must be excluded from article text</p></a></li>
            </ul>
        </div>
    </article>
</body>
</html>
HTML;

        Http::fake([
            'https://www.theguardian.com/global/2026/dec/13/four-key-items-example' => Http::response(
                $html,
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
        ]);

        (new MeasureReadingTime((string) $article->getKey()))->handle();

        $articleText = ArticleText::find((string) $article->getKey());
        $this->assertNotNull($articleText);
        $this->assertSame(ArticleText::STATUS_READY, $articleText->status);
        $this->assertSame([$intro, $itemOne, $itemTwo], $articleText->paragraphs);
    }

    public function test_job_separates_the_vnexpress_place_name_from_the_first_sentence(): void
    {
        $url = 'https://vnexpress.net/bi-phat-150-euro-1.html';
        $article = $this->createArticle($url, 'Bị phạt 150 euro', 'Tóm tắt.', 'VnExpress', Edition::VIET_NAM);
        $body = 'Người đàn ông cho biết đồng hồ reo từ sáng sớm và hàng xóm đã nhiều lần phàn nàn. '.str_repeat('Vụ việc gây chú ý. ', 10);

        Http::fake([$url => Http::response(
            '<html><body><article class="fck_detail"><p class="description"><span class="location-stamp">Áo</span>Một người đàn ông bị phạt tiền vì chuông báo thức.</p>'
            .'<p class="Normal">'.$body.'</p></article></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        )]);

        (new MeasureReadingTime((string) $article->getKey()))->handle();

        $this->assertSame(
            ['Áo - Một người đàn ông bị phạt tiền vì chuông báo thức.', trim($body)],
            ArticleText::find((string) $article->getKey())->paragraphs,
        );
    }

    public function test_job_reads_a_vnexpress_photo_caption_once_when_the_page_also_has_a_hidden_copy(): void
    {
        $url = 'https://vnexpress.net/10-ngoi-sao-1.html';
        $article = $this->createArticle($url, 'Mười ngôi sao', 'Tóm tắt.', 'VnExpress', Edition::VIET_NAM);
        $intro = 'Nhiều ngôi sao chưa đáp ứng kỳ vọng ở nửa đầu mùa giải và cần tìm lại phong độ.';
        $caption = 'Tiền đạo ký hợp đồng mới. '.trim(str_repeat('Anh chỉ ghi ba bàn sau mười bốn trận. ', 6));

        Http::fake([$url => Http::response(
            '<html><body><article class="fck_detail"><p class="Normal">'.$intro.'</p>'
            .'<div class="desc_cation" style="display: none; height: 0;"><p class="Normal">'.$caption.'</p></div>'
            .'<div class="desc_cation"><p class="Normal">'.$caption.'</p></div></article></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        )]);

        (new MeasureReadingTime((string) $article->getKey()))->handle();

        $this->assertSame([$intro, $caption], ArticleText::find((string) $article->getKey())->paragraphs);
    }

    public function test_job_accepts_short_two_paragraph_japanese_article_and_rejects_single_paragraph_flash(): void
    {
        $twoParagraphArticle = $this->createArticle(
            url: 'https://www.jiji.com/jc/article?k=2026121300255&g=spo&m=rss',
            title: 'ヘルナンデス投手を獲得',
            description: 'プロ野球・ＤｅＮＡ。',
            sourceName: '時事ドットコム',
            edition: Edition::NHAT_BAN,
        );
        $oneParagraphFlash = $this->createArticle(
            url: 'https://www.jiji.com/jc/article?k=2026121300237&g=int&m=rss',
            title: 'ロシア大統領「ネット参加も」',
            description: '速報。',
            sourceName: '時事ドットコム',
            edition: Edition::NHAT_BAN,
        );

        $p1 = 'ＤｅＮＡは１３日、ベネズエラ出身のカルロス・ヘルナンデス投手（２９）との契約が合意に至ったと発表した。背番号は４９。';
        $p2 = '２０２０年に米大リーグのロイヤルズでメジャーデビュー。今季はガーディアンズで登板し、メジャー通算１９３試合で８勝１９敗４セーブを残している。';
        $flash = '【ワシントン時事】トランプ米大統領は１２日、南部フロリダ州で開幕するＧ２０サミットにロシア大統領がオンライン参加する可能性に言及した。';

        Http::fake([
            'https://www.jiji.com/jc/article?k=2026121300255&g=spo&m=rss' => Http::response(
                "<html><body><div class=\"ArticleText\"><p>{$p1}</p><p>{$p2}</p></div></body></html>",
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
            'https://www.jiji.com/jc/article?k=2026121300237&g=int&m=rss' => Http::response(
                "<html><body><div class=\"ArticleText\"><p>{$flash}</p></div></body></html>",
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
        ]);

        (new MeasureReadingTime((string) $twoParagraphArticle->getKey()))->handle();
        (new MeasureReadingTime((string) $oneParagraphFlash->getKey()))->handle();

        $readyText = ArticleText::find((string) $twoParagraphArticle->getKey());
        $this->assertNotNull($readyText);
        $this->assertSame(ArticleText::STATUS_READY, $readyText->status);
        $this->assertSame([$p1, $p2], $readyText->paragraphs);

        $failedText = ArticleText::find((string) $oneParagraphFlash->getKey());
        $this->assertNotNull($failedText);
        $this->assertSame(ArticleText::STATUS_FAILED, $failedText->status);
        $this->assertSame([], $failedText->paragraphs);
    }

    public function test_fetch_text_command_queues_existing_ready_excluded_url_and_job_marks_it_unsupported(): void
    {
        Queue::fake();
        Http::fake();

        $bbcVideo = $this->createArticle(
            url: 'https://www.bbc.co.uk/sport/football/videos/c38x0n7d09glo?at_medium=RSS',
            title: 'La Liga highlights',
            description: 'Video highlights.',
            sourceName: 'BBC Sport',
            edition: Edition::QUOC_TE,
        );
        $normalArticle = $this->createArticle(
            url: 'https://tuoitre.vn/bai-viet-ready-binh-thuong.htm',
            title: 'Bài viết đã có toàn văn',
            description: 'Tóm tắt ngắn.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );

        ArticleText::create([
            '_id' => (string) $bbcVideo->getKey(),
            'paragraphs' => ['Existing junk paragraph one from video page.', 'Existing junk paragraph two from video page.'],
            'status' => ArticleText::STATUS_READY,
            'host' => 'bbc.co.uk',
            'chars' => 88,
            'fetched_at' => now(),
            'attempts' => 1,
        ]);
        ArticleText::create([
            '_id' => (string) $normalArticle->getKey(),
            'paragraphs' => ['Đoạn một bình thường từ bài báo Tuổi Trẻ.', 'Đoạn hai bình thường từ bài báo Tuổi Trẻ.'],
            'status' => ArticleText::STATUS_READY,
            'host' => 'tuoitre.vn',
            'chars' => 82,
            'fetched_at' => now(),
            'attempts' => 1,
        ]);

        $this->artisan('articles:fetch-text')
            ->assertSuccessful();

        Queue::assertPushed(MeasureReadingTime::class, 1);
        Queue::assertPushed(
            MeasureReadingTime::class,
            fn (MeasureReadingTime $job): bool => $job->articleId === (string) $bbcVideo->getKey(),
        );
        Queue::assertNotPushed(
            MeasureReadingTime::class,
            fn (MeasureReadingTime $job): bool => $job->articleId === (string) $normalArticle->getKey(),
        );

        (new MeasureReadingTime((string) $bbcVideo->getKey()))->handle();

        $updatedText = ArticleText::find((string) $bbcVideo->getKey());
        $this->assertNotNull($updatedText);
        $this->assertSame(ArticleText::STATUS_UNSUPPORTED, $updatedText->status);
        $this->assertSame([], $updatedText->paragraphs);
        $this->assertSame(0, $updatedText->chars);
        $this->assertSame(0, $updatedText->attempts);
        Http::assertNothingSent();
    }

    public function test_fetch_text_command_retries_a_failed_fetch_a_few_times_with_hours_between(): void
    {
        Queue::fake();
        $article = $this->createArticle(
            url: 'https://tuoitre.vn/bai-viet-bao-dang-loi.htm',
            title: 'Bài viết lúc báo đang lỗi',
            description: 'Tóm tắt ngắn.',
            sourceName: 'Tuổi Trẻ – Thời sự',
            edition: Edition::VIET_NAM,
        );
        // What the last of the three tries leaves behind when the publisher is down.
        $lastTry = fn () => (new MeasureReadingTime((string) $article->getKey()))->failed(new \RuntimeException('503'));
        $lastTry();

        $this->artisan('articles:fetch-text')->assertSuccessful();
        Queue::assertNothingPushed(); // it failed a moment ago

        foreach ([1, 2, 3, 3] as $pushed) {
            $this->travel(7)->hours();
            $this->artisan('articles:fetch-text')->assertSuccessful();
            $this->artisan('articles:fetch-text')->assertSuccessful();
            Queue::assertPushed(MeasureReadingTime::class, $pushed);
            $lastTry();
        }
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

    public function test_article_text_marks_key_phrases_in_vietnamese_and_keeps_japanese_plain(): void
    {
        $long = 'Nước ngưng từ 22h ngày 23-12 tại <b>phường Tân Hòa</b>. '.implode(' ', array_fill(0, 60, 'tin'));

        $vietnamese = $this->createArticle('https://tuoitre.vn/nuoc-1.htm', 'Lịch cúp nước', 'Tóm tắt.', 'Tuổi Trẻ', Edition::VIET_NAM);
        ArticleText::create(['_id' => (string) $vietnamese->getKey(), 'paragraphs' => [$long, 'Hết.'], 'status' => ArticleText::STATUS_READY]);
        $this->get(route('articles.show', $vietnamese->slug))->assertOk()
            ->assertSee('<span class="vf-key">22h ngày 23-12</span>', false)
            ->assertSee('&lt;b&gt;', false)
            ->assertSee('vf-article-body--cap')
            ->assertSee('data-read="font"', false)
            ->assertSee('data-read-switch="wide"', false);

        $japanese = $this->createArticle('https://www.jiji.com/jc/1', '大雨のニュース', '概要', 'Jiji', Edition::NHAT_BAN);
        ArticleText::create(['_id' => (string) $japanese->getKey(), 'paragraphs' => [str_repeat('東京で大雨が降りました。', 20)], 'status' => ArticleText::STATUS_READY]);
        $this->get(route('articles.show', $japanese->slug))->assertOk()
            ->assertDontSee('vf-key')
            ->assertDontSee('vf-article-body--cap')
            ->assertDontSee('data-read="font"', false);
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
