import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "jobs"))
from tokenizer import is_pair, normalize, tokenize  # noqa: E402


class TokenizerTest(unittest.TestCase):
    def test_syllables_and_pairs(self):
        self.assertEqual(tokenize("Giá vàng"), ["giá", "vàng", "giá_vàng"])

    def test_stopword_breaks_pair(self):
        # "và" is a stopword: no pair "nhẫn_vàng" across it
        self.assertEqual(tokenize("nhẫn và vàng"), ["nhẫn", "vàng"])

    def test_punctuation_breaks_pair(self):
        self.assertEqual(tokenize("Hà Nội, Huế"), ["hà", "nội", "hà_nội", "huế"])

    def test_numbers_and_symbols_dropped(self):
        self.assertEqual(tokenize("giảm 0,5% xuống 25.000 đồng"), ["giảm", "xuống", "đồng"])

    def test_alnum_kept(self):
        self.assertIn("u23", tokenize("U23 Việt Nam"))

    def test_html_and_entities(self):
        self.assertEqual(tokenize("<p>Giá &amp; <b>vàng</b></p>"), ["giá", "vàng"])

    def test_nfc_and_tone_placement(self):
        decomposed = "hòa"            # "hòa" written with a combining grave accent
        self.assertEqual(tokenize(decomposed), tokenize("hoà"))
        self.assertEqual(tokenize("thủy"), tokenize("thuỷ"))
        self.assertEqual(normalize("HÒA"), "hoà")

    def test_meaningful_syllables_not_stopwords(self):
        self.assertIn("thế_giới", tokenize("thế giới"))
        self.assertIn("hàng_không", tokenize("hàng không"))

    def test_empty(self):
        self.assertEqual(tokenize(None), [])
        self.assertEqual(tokenize("và của"), [])

    def test_japanese_bigrams(self):
        # Kanji/katakana runs -> overlapping bigrams, hiragana splits runs, Latin kept.
        self.assertEqual(tokenize("消費支出の減少"), ["消費", "費支", "支出", "減少"])
        self.assertEqual(tokenize("NHKニュース"), ["ニュ", "ュー", "ース", "nhk"])
        self.assertEqual(tokenize("円"), ["円"])
        self.assertTrue(set(tokenize("支出")) <= set(tokenize("10月の消費支出")))

    def test_is_pair(self):
        self.assertTrue(is_pair("giá_vàng"))
        self.assertFalse(is_pair("giá"))


if __name__ == "__main__":
    unittest.main()
