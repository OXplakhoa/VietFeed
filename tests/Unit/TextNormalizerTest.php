<?php

namespace Tests\Unit;

use App\Content\Edition;
use App\Search\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    public function test_folds_vietnamese_diacritics_including_d_bar(): void
    {
        $this->assertSame('gia xang dau dong nai', TextNormalizer::foldAscii('Giá xăng dầu Đồng Nai'));
        $this->assertTrue(TextNormalizer::hasDiacritics('Giá xăng'));
        $this->assertFalse(TextNormalizer::hasDiacritics('gia xang'));
    }

    public function test_emits_latin_unigrams_and_underscore_bigrams(): void
    {
        $this->assertSame(
            ['giá', 'xăng', 'dầu', 'giá_xăng', 'xăng_dầu'],
            TextNormalizer::tokenize('Giá xăng dầu', false),
        );
        $this->assertSame(
            ['gia', 'xang', 'dau', 'gia_xang', 'xang_dau'],
            TextNormalizer::tokenize('Giá xăng dầu', true),
        );
    }

    public function test_emits_japanese_kanji_and_katakana_bigrams_and_detects_hiragana_only(): void
    {
        $this->assertSame(['自動', '動運', '運転'], TextNormalizer::tokenize('自動運転'));
        $this->assertSame(['ニュ', 'ュー', 'ース'], TextNormalizer::tokenize('ニュース'));
        $this->assertTrue(TextNormalizer::hiraganaOnly('ことし'));
        $this->assertFalse(TextNormalizer::hiraganaOnly('自動運転'));
    }

    public function test_strips_stopwords_only_when_non_stopwords_remain(): void
    {
        $this->assertSame(['giá', 'vàng'], TextNormalizer::stripStopwords(['và', 'giá', 'của', 'vàng']));
        $this->assertSame(['và', 'của'], TextNormalizer::stripStopwords(['và', 'của']));
    }

    public function test_builds_edition_scoped_queries_for_accented_and_unaccented_inputs(): void
    {
        $unaccented = TextNormalizer::buildQuery('gia xang', Edition::VIET_NAM);
        $this->assertNotNull($unaccented);
        $this->assertStringStartsWith('@edition:{viet_nam}', $unaccented['query']);
        $this->assertStringContainsString('@title_ascii|summary_ascii:((gia | xang) ~gia_xang)', $unaccented['query']);
        $this->assertStringNotContainsString('@title|summary:(', $unaccented['query']);
        $this->assertContains('gia xang', $unaccented['terms']);

        $accented = TextNormalizer::buildQuery('Giá xăng', Edition::QUOC_TE);
        $this->assertNotNull($accented);
        $this->assertStringStartsWith('@edition:{quoc_te}', $accented['query']);
        $this->assertStringContainsString('@title|summary:((giá | xăng) ~giá_xăng)', $accented['query']);
        $this->assertStringContainsString('@title_ascii|summary_ascii:((gia | xang) ~gia_xang)', $accented['query']);
    }

    public function test_builds_relaxed_or_query_stripping_vietnamese_question_stopwords_for_long_queries(): void
    {
        $built = TextNormalizer::buildQuery('vì sao giá vàng SJC tăng mạnh', Edition::VIET_NAM);
        $this->assertNotNull($built);
        $this->assertSame(
            '@edition:{viet_nam} (@title|summary:((giá | vàng | sjc | tăng | mạnh) ~giá_vàng ~vàng_sjc ~sjc_tăng ~tăng_mạnh) | @title_ascii|summary_ascii:((gia | vang | sjc | tang | manh) ~gia_vang ~vang_sjc ~sjc_tang ~tang_manh))',
            $built['query'],
        );
        $this->assertNotContains('vì', $built['terms']);
        $this->assertNotContains('sao', $built['terms']);
        $this->assertContains('giá vàng', $built['terms']);
        $this->assertContains('sjc', $built['terms']);
    }
}
