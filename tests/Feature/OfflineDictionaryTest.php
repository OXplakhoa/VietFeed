<?php

namespace Tests\Feature;

use App\Models\StudyItem;
use App\Models\User;
use App\Study\OfflineDictionary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OfflineDictionaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.pro_price_id' => 'price_study_test', 'study.lookup.ai' => false, 'study.lookup.daily_cap' => 1]);
        Http::preventStrayRequests();

        $en = fn (string $word, array $senses, array $more = []): array => ['lang_code' => 'en', 'word' => $word, 'pos' => 'verb', 'senses' => $senses] + $more;
        $wiktionary = [
            $en('sentence', [['glosses' => ['Kết án, tuyên án.']]], ['sounds' => [['ipa' => '/sĕn/'], ['ipa' => 'ˈsɛn.təns']]]),
            $en('sentenced', [['glosses' => ['Quá khứ và phân từ quá khứ của sentence']]]),
            $en('come', [['glosses' => ['Đến, tới, đi đến, đi tới.']]]),
            $en('stop', [['glosses' => ['Ngừng, nghỉ, thôi.']]]),
            ['lang_code' => 'fr', 'word' => 'stop', 'pos' => 'noun', 'senses' => [['glosses' => ['Từ tiếng Pháp']]]],
            ['lang_code' => 'ja', 'word' => '高い', 'pos' => 'adj', 'senses' => [['glosses' => ['Cao.']]], 'forms' => [['form' => '高い', 'ruby' => [['高', 'たか']]]]],
            $en('us', [['glosses' => ['Chúng tôi.']]]),
            $en('US', [['glosses' => ['Hoa Kỳ.']]]),
            $en('WHO', [['glosses' => ['Tổ chức Y tế Thế giới.']]]),
            ['lang_code' => 'ja', 'word' => '來る', 'pos' => 'verb', 'senses' => [['glosses' => ['Kyūjitai'], 'form_of' => [['word' => '来る']]]]],
            ['redirect' => 'x', 'title' => 'no word here'],
        ];
        $jmdict = <<<'XML'
            <entry>
            <k_ele>
            <keb>発表</keb>
            <ke_pri>news1</ke_pri>
            </k_ele>
            <r_ele>
            <reb>はっぴょう</reb>
            </r_ele>
            <sense>
            <pos>&n;</pos>
            <pos>&vs;</pos>
            <gloss>announcement</gloss>
            <gloss>publication</gloss>
            </sense>
            </entry>
            <entry>
            <k_ele>
            <keb>来る</keb>
            </k_ele>
            <r_ele>
            <reb>くる</reb>
            </r_ele>
            <sense>
            <pos>&vk;</pos>
            <gloss>to come</gloss>
            </sense>
            </entry>
            <entry>
            <k_ele>
            <keb>高い</keb>
            </k_ele>
            <r_ele>
            <reb>たかい</reb>
            </r_ele>
            <sense>
            <pos>&adj-i;</pos>
            <gloss>high</gloss>
            </sense>
            </entry>
            <entry>
            <r_ele>
            <reb>なう</reb>
            </r_ele>
            <sense>
            <pos>&v5u;</pos>
            <gloss>to twist (rope)</gloss>
            </sense>
            </entry>
            <entry>
            <r_ele>
            <reb>なる</reb>
            </r_ele>
            <sense>
            <pos>&v5r;</pos>
            <gloss>to become</gloss>
            </sense>
            </entry>
            XML;
        $jsonl = implode("\n", array_map(fn (array $row): string => json_encode($row, JSON_UNESCAPED_UNICODE), $wiktionary));
        $files = [];
        foreach (['wiktionary' => $jsonl, 'jmdict' => $jmdict] as $name => $content) {
            $files['--'.$name] = tempnam(sys_get_temp_dir(), 'vf-dict-');
            file_put_contents($files['--'.$name], gzencode($content));
        }
        $this->artisan('dictionary:import', $files)->expectsOutputToContain('Imported 6 English and 7 Japanese words')->assertSuccessful();
        array_map(unlink(...), $files);
    }

    protected function tearDown(): void
    {
        DB::connection('mongodb')->getCollection(OfflineDictionary::COLLECTION)->drop();
        parent::tearDown();
    }

    public static function words(): array
    {
        return [
            'past tense page points to the base word' => ['en', 'sentenced', 'sentence', '/ˈsɛn.təns/', 'kết án'],
            'irregular verb' => ['en', 'came', 'come', null, 'Đến, tới, đi đến, đi tới.'],
            'regular ending and punctuation' => ['en', 'Stopped,', 'stop', null, 'Ngừng, nghỉ, thôi.'],
            'する verb, passive past, trailing particle' => ['ja', '発表されたと', '発表', 'はっぴょう', 'announcement; publication'],
            'irregular Japanese verb' => ['ja', '来なかった', '来る', 'くる', 'to come'],
            'capitals pick the abbreviation' => ['en', 'US', 'US', null, 'Hoa Kỳ.'],
            'small letters pick the plain word' => ['en', 'us', 'us', null, 'Chúng tôi.'],
            'bare stem joining two clauses' => ['ja', 'なり', 'なる', null, 'to become'],
            'everyday kana form' => ['ja', 'なった', 'なる', null, 'to become'],
            'everyday kana form inside a longer one' => ['ja', 'なっていた', 'なる', null, 'to become'],
            'old spelling points to the current one' => ['ja', '來る', '来る', 'くる', 'to come'],
            'Vietnamese meaning comes before English' => ['ja', '高かった', '高い', 'たかい', 'Cao.'],
        ];
    }

    #[DataProvider('words')]
    public function test_it_finds_the_dictionary_form(string $lang, string $text, string $headword, ?string $reading, string $meaning): void
    {
        $found = app(OfflineDictionary::class)->find($text, $lang, 'vi');

        $this->assertSame([$headword, $reading, $meaning], [$found['headword'], $found['reading'], $found['entries'][0]['meanings'][0]]);
    }

    public function test_an_abbreviation_is_not_shown_for_a_plain_word(): void
    {
        $this->assertSame([['ai', 'người mà']], array_column(app(OfflineDictionary::class)->find('who', 'en', 'vi')['entries'], 'meanings'));
        $this->assertNull(app(OfflineDictionary::class)->find('STOP', 'en', 'vi'));
    }

    public function test_a_half_downloaded_file_keeps_the_current_dictionary(): void
    {
        $gzip = gzencode(implode("\n", array_map(fn (int $i): string => json_encode(['lang_code' => 'en', 'word' => 'w'.md5((string) $i), 'pos' => 'noun', 'senses' => [['glosses' => ['x']]]]), range(1, 500))));
        $path = tempnam(sys_get_temp_dir(), 'vf-dict-');
        file_put_contents($path, substr($gzip, 0, intdiv(strlen($gzip), 2)));
        try {
            $this->artisan('dictionary:import', ['--wiktionary' => $path, '--jmdict' => $path])->run();
            $this->fail('A half-downloaded file was imported.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('is incomplete', $e->getMessage());
        } finally {
            unlink($path);
        }
        $this->assertNotNull(app(OfflineDictionary::class)->find('come', 'en', 'vi'));
    }

    public function test_lookup_uses_the_dictionary_and_leaves_sentences_to_the_browser(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        DB::connection('mongodb')->table('subscriptions')->insert([
            'user_id' => (string) $user->id, 'type' => 'pro', 'stripe_subscription_id' => 'sub_dictionary',
            'status' => 'active', 'price_id' => 'price_study_test', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $item = StudyItem::create([
            'user_id' => (string) $user->id, 'source_url' => 'https://example.com/dictionary', 'title' => 'Bài học', 'lang' => 'ja',
            'paragraphs' => ['気象庁は発表しました。'], 'origin' => StudyItem::ORIGIN_PASTE, 'status' => StudyItem::STATUS_READY,
        ]);
        $look = fn (string $text) => $this->actingAs($user->fresh())->postJson(route('study.lookup', $item), ['text' => $text])->assertOk();

        $look('発表しました')->assertJson(['mode' => 'word', 'headword' => '発表', 'sources' => ['JMdict'],
            'entries' => [['part_of_speech' => 'Danh từ', 'lang' => 'en', 'meanings' => ['announcement; publication']]]]);
        // The daily cap (1 here) protects the paid AI only, and nothing left this server.
        foreach (['発表の気象庁', '発表しましたので、東京で桜が開花したようです。', '辞書'] as $text) {
            $look($text)->assertExactJson(['mode' => 'translate', 'source' => 'ja', 'target' => 'vi']);
        }

        $item->update(['lang' => 'vi']);
        $this->postJson(route('study.lookup', $item), ['text' => 'thị trường'])->assertStatus(422)
            ->assertJson(['message' => 'Tra từ hiện chỉ có cho bài tiếng Anh và tiếng Nhật.']);
    }
}
