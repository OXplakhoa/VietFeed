<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyWord;
use App\Models\User;
use App\Study\OfflineDictionary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class WordLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.pro_price_id' => 'price_study_test']);
        Http::preventStrayRequests();
        StudyWord::query()->delete();

        $verb = fn (string $word, string ...$glosses): string => json_encode(['lang_code' => 'en', 'word' => $word, 'pos' => 'verb', 'senses' => array_map(fn (string $gloss): array => ['glosses' => [$gloss]], $glosses)]);
        $jmdict = fn (string $kanji, string $kana, string $pos, string $gloss): string => "<entry>\n<k_ele>\n<keb>{$kanji}</keb>\n</k_ele>\n<r_ele>\n<reb>{$kana}</reb>\n</r_ele>\n<sense>\n<pos>&{$pos};</pos>\n<gloss>{$gloss}</gloss>\n</sense>\n</entry>\n";
        $name = fn (string $kanji, string $kana, string $type, string $latin): string => "<entry>\n<k_ele>\n<keb>{$kanji}</keb>\n</k_ele>\n<r_ele>\n<reb>{$kana}</reb>\n</r_ele>\n<trans>\n<name_type>&{$type};</name_type>\n<trans_det>{$latin}</trans_det>\n</trans>\n</entry>\n";

        $files = [];
        $file = function (string $option, string $content) use (&$files): void {
            file_put_contents($files['--'.$option] = tempnam(sys_get_temp_dir(), 'vf-dict-'), $content);
        };
        $file('wiktionary', gzencode($verb('stay', 'Néo cột buồm bằng dây.')."\n".$verb('give', 'Cho.')."\n".$verb('price', 'Đặt giá.')));
        $file('jmdict', gzencode($jmdict('開花', 'かいか', 'n', 'flowering').$jmdict('気象', 'きしょう', 'n', 'weather').$jmdict('気象庁', 'きしょうちょう', 'n', 'Meteorological Agency')
            .$jmdict('市', 'いち', 'n', 'market').$jmdict('命', 'いのち', 'n', 'life').$jmdict('命に別状はない', 'いのちにべつじょうはない', 'exp', 'not in danger').$jmdict('新', 'しん', 'pref', 'new').$jmdict('大統領', 'だいとうりょう', 'n', 'president')));
        $file('bunchaway', "開花,\"1. Sự nở hoa\n2. Sự nở rộ\"\n気象庁,Cơ quan Khí tượng Nhật Bản\n市,\"Phiên chợ, hội chợ\"\n");
        $file('jmnedict', gzencode($name('大谷', 'おおがい', 'surname', 'Oogai').$name('大谷', 'おおたに', 'surname', 'Ootani')
            .$name('大谷翔平', 'おおたにしょうへい', 'person', 'Shohei Ohtani (baseball player)').$name('新大', 'しんだい', 'surname', 'Shindai')));
        $file('skypedia', '');
        $db = new PDO('sqlite:'.$files['--skypedia']);
        $db->exec("CREATE TABLE words (id INTEGER PRIMARY KEY, word TEXT); CREATE TABLE definitions (id INTEGER PRIMARY KEY, pos TEXT, definition TEXT);
            CREATE TABLE word_definitions (id INTEGER PRIMARY KEY, word_id INT, definition_id INT); CREATE TABLE pronunciations (id INTEGER PRIMARY KEY, word_id INT, ipa TEXT);
            INSERT INTO words VALUES (1, 'price'), (2, 'give up'), (3, 'prices');
            INSERT INTO definitions VALUES (1, 'N', 'Giá.'), (2, 'V', 'Bỏ cuộc, đầu hàng.'), (3, 'N', 'Vải chéo.');
            INSERT INTO word_definitions VALUES (1, 1, 1), (2, 2, 2), (3, 3, 3); INSERT INTO pronunciations VALUES (1, 1, '/praɪs/');");
        $this->artisan('dictionary:import', $files)->assertSuccessful();
        array_map(unlink(...), $files);
    }

    protected function tearDown(): void
    {
        DB::connection('mongodb')->getCollection(OfflineDictionary::COLLECTION)->drop();
        parent::tearDown();
    }

    public function test_a_japanese_selection_is_split_into_words_with_every_usual_reading(): void
    {
        $words = $this->look('ja', '気象庁は市で開花したと')->assertJsonPath('target', 'vi')->json('words');

        $this->assertSame([['気象庁', 'きしょうちょう'], ['市', 'し'], ['開花', 'かいか']], array_map(fn (array $word): array => [$word['headword'], $word['reading']], $words));
        $this->assertSame(['Sự nở hoa', 'Sự nở rộ'], $words[2]['entries'][0]['meanings']);
        // The free list knows 市 only as "market"; the hand-written list adds "city".
        $this->assertSame([[null, 'thành phố'], ['いち', 'phiên chợ, hội chợ']], array_map(fn (array $row): array => [$row['reading'], $row['meanings'][0]], $words[1]['entries']));
    }

    public function test_a_tap_grows_to_the_whole_name_and_the_usual_reading_comes_first(): void
    {
        $this->look('ja', '翔平', ['before' => '日の大谷', 'after' => 'は東京'])->assertJson([
            'text' => '大谷翔平', 'before' => 2, 'after' => 0,
            'words' => [['reading' => 'おおたにしょうへい', 'entries' => [['part_of_speech' => 'Tên riêng', 'meanings' => ['Shohei Ohtani (tên người)']]]]],
        ]);
        $rows = $this->look('ja', '大谷')->json('words.0');
        $this->assertSame(['おおたに', 'おおがい'], [$rows['reading'], $rows['entries'][1]['reading']]);
        // 新大 is also a surname, but not here.
        $this->assertSame(['新', '大統領'], array_column($this->look('ja', '新大統領')->json('words'), 'headword'));
    }

    public function test_a_tap_never_grows_to_a_whole_expression(): void
    {
        $this->look('ja', '命', ['before' => 'たが、', 'after' => 'に別状はないという'])->assertJson(['text' => '命', 'after' => 0, 'words' => [['headword' => '命']]]);
        $this->look('ja', '命に別状はない')->assertJsonPath('words.0.headword', '命に別状はない');
    }

    public function test_english_finds_phrases_and_puts_the_everyday_meaning_first(): void
    {
        $words = $this->look('en', 'They gave up as prices stayed')->json('words');

        $this->assertSame(['give up', 'price', 'stay'], array_column($words, 'headword'));
        $this->assertSame('/praɪs/', $words[1]['reading']);
        $this->assertStringStartsWith('ở lại', $words[2]['entries'][0]['meanings'][0]);
    }

    public function test_only_pro_readers_can_keep_words(): void
    {
        $article = $this->article(Edition::NHAT_BAN);
        $word = ['article_id' => (string) $article->id, 'lang' => 'ja', 'headword' => '開花', 'reading' => 'かいか', 'meaning' => 'Sự nở hoa', 'sentence' => '桜が開花した。'];
        $this->postJson(route('lookup.words.store'), $word)->assertUnauthorized();

        $reader = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($reader)->postJson(route('lookup.words.store'), $word)->assertStatus(402);
        $this->assertSame(0, StudyWord::count());

        DB::connection('mongodb')->table('subscriptions')->insert([
            'user_id' => (string) $reader->id, 'type' => 'pro', 'stripe_subscription_id' => 'sub_lookup',
            'status' => 'active', 'price_id' => 'price_study_test', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($reader->fresh());
        $this->postJson(route('lookup.words.store'), $word)->assertCreated();
        $this->postJson(route('lookup.words.store'), $word)->assertCreated();
        $this->assertSame(1, StudyWord::count());
        $this->look('ja', '開花')->assertJsonPath('words.0.saved', true);
        $this->get(route('study.index'))->assertOk()->assertSee('桜が開花した。')->assertSee(route('articles.show', $article->slug));

        $this->deleteJson(route('lookup.words.destroy'), ['lang' => 'ja', 'headword' => '開花'])->assertNoContent();
        $this->assertSame(0, StudyWord::count());
    }

    public function test_the_marker_is_offered_on_foreign_articles_only(): void
    {
        $this->get(route('articles.show', $this->article(Edition::QUOC_TE)->slug))->assertOk()->assertSee('data-look-lang="en"', false);
        $this->get(route('articles.show', $this->article(Edition::VIET_NAM)->slug))->assertOk()->assertDontSee('data-look-lang', false);
    }

    private function look(string $lang, string $text, array $more = [])
    {
        return $this->getJson(route('lookup.show', ['lang' => $lang, 'text' => $text] + $more))->assertOk();
    }

    private function article(string $edition): Article
    {
        $suffix = Str::lower(Str::random(6));
        $category = Category::create(['name' => 'Thế giới '.$suffix, 'slug' => 'the-gioi-'.$suffix]);
        $source = Source::create(['name' => 'Source '.$suffix, 'url' => 'https://example.com', 'feed_url' => 'https://example.com/'.$suffix, 'category_id' => $category->id, 'is_active' => true, 'prestige' => 3, 'edition' => $edition]);

        return Article::create(['source_id' => $source->id, 'category_id' => $category->id, 'title' => 'Title '.$suffix, 'slug' => 'look-'.$suffix, 'description' => 'Text', 'original_url' => 'https://example.com/a/'.$suffix, 'published_at' => now()]);
    }
}
