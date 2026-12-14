"""Hand-checkable ranking tests on the 4-document fixture (worked example)."""
import math
import os
import sys
import unittest
from collections import Counter

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, "..", "service"))
sys.path.insert(0, os.path.join(HERE, "..", "jobs"))
from reference import build  # noqa: E402
import numpy as np  # noqa: E402
from ranking import bm25_idf, decode_postings, encode_postings, freshness_factor, score_bm25, score_tfidf, top_k  # noqa: E402
from tokenizer import tokenize  # noqa: E402

MINI = os.path.join(HERE, "fixtures", "mini.jsonl")


def index_view(ref):
    """Same layout the loader writes: ordinal = position in sorted doc_id order."""
    ids = sorted(ref["docs"])
    ordinal = {d: i for i, d in enumerate(ids)}
    terms = {}
    for t, (df, idf) in ref["index"].items():
        pairs = [(d, c[t]) for d, c in ref["tf"].items() if t in c]
        terms[t] = (df, idf, *decode_postings(*encode_postings(pairs, ordinal)))
    norms = np.array([ref["docs"][d][1] for d in ids])
    dls = np.array([float(ref["docs"][d][0]) for d in ids])
    return terms, norms, dls, ids


class RankingTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.ref = build(MINI)
        cls.terms, cls.norms, cls.dls, cls.ids = index_view(cls.ref)
        cls.o = {d: i for i, d in enumerate(cls.ids)}

    def test_postings_roundtrip(self):
        d, tf = decode_postings(*encode_postings([("b", 4), ("a", 12)], {"a": 0, "b": 1}))
        self.assertEqual((d.tolist(), tf.tolist()), ([1, 0], [4, 12]))

    def test_bm25_idf_positive(self):
        self.assertGreater(bm25_idf(4, 4), 0)
        self.assertAlmostEqual(bm25_idf(4, 2), math.log(1 + 2.5 / 2.5))

    def test_tfidf_cosine_by_hand(self):
        q = Counter(tokenize("vàng"))                 # single term
        s, m = score_tfidf(q, self.terms, self.norms)
        self.assertEqual({self.ids[i] for i in np.flatnonzero(m)}, {"d1", "d4"})
        s = {d: s[i] for d, i in self.o.items()}
        idf = self.ref["index"]["vàng"][1]          # ln(4/2), rounded to 6 places as Job 3 writes it
        self.assertAlmostEqual(idf, math.log(2), places=6)
        # |q| = (1 + ln 1) * idf = idf, so score = (1 + ln tf) * idf / norm_d
        self.assertAlmostEqual(s["d1"], (1 + math.log(4)) * idf / self.norms[self.o["d1"]], places=9)
        self.assertAlmostEqual(s["d4"], (1 + math.log(8)) * idf / self.norms[self.o["d4"]], places=9)

    def test_bm25_by_hand(self):
        q = Counter(tokenize("vàng"))
        s, _ = score_bm25(q, self.terms, self.dls, self.ref["avgdl"])
        s = {d: s[i] for d, i in self.o.items()}
        idf = bm25_idf(4, 2)
        avgdl = self.ref["avgdl"]
        for d, tf in (("d1", 4), ("d4", 8)):
            exp = idf * tf * 2.2 / (tf + 1.2 * (0.25 + 0.75 * self.dls[self.o[d]] / avgdl))
            self.assertAlmostEqual(s[d], exp, places=9)

    def test_phrase_pair_ranks_gold_first(self):
        q = Counter(tokenize("giá vàng"))
        for scores, m in (score_bm25(q, self.terms, self.dls, self.ref["avgdl"]),
                          score_tfidf(q, self.terms, self.norms)):
            ranked = [self.ids[i] for i, _ in top_k(scores, m, 4)]
            self.assertIn(ranked[0], {"d1", "d4"})
            self.assertNotIn("d3", ranked)          # d3 shares no query term

    def test_top_k_exclude(self):
        s = np.array([1.0, 2.0, 0.5, 9.0])
        m = np.array([True, True, True, False])          # doc 3 did not match
        self.assertEqual(top_k(s, m, 2, exclude=(1,)), [(0, 1.0), (2, 0.5)])
        self.assertEqual(top_k(s, m, 10), [(1, 2.0), (0, 1.0), (2, 0.5)])

    def test_unknown_terms(self):
        for s, m in (score_bm25(Counter(["zzz"]), self.terms, self.dls, 10.0),
                     score_tfidf(Counter(["zzz"]), self.terms, self.norms)):
            self.assertEqual(top_k(s, m, 5), [])

    def test_freshness_factor(self):
        ref = 1_700_000_000.0
        day = 86400.0
        pub = np.array([ref, ref - 7 * day, ref - 14 * day, ref - 1000 * day, np.nan, ref + day])
        f = freshness_factor(pub, ref, half_life_days=7.0, floor=0.5)
        self.assertAlmostEqual(f[0], 1.0)
        self.assertAlmostEqual(f[1], 0.75)
        self.assertAlmostEqual(f[2], 0.625)
        self.assertGreaterEqual(f[3], 0.5)
        self.assertLess(f[3], 0.501)
        self.assertAlmostEqual(f[4], 0.5)                 # NaN -> floor
        self.assertAlmostEqual(f[5], 1.0)                 # future date clamped to age 0
        mono = freshness_factor(np.array([ref - d * day for d in (0, 1, 3, 7, 30)]), ref, 7.0)
        self.assertTrue(np.all(np.diff(mono) < 0))
        custom = freshness_factor(np.array([ref, ref - 5 * day, np.nan]), ref, 5.0, floor=0.2)
        self.assertAlmostEqual(custom[0], 1.0)
        self.assertAlmostEqual(custom[1], 0.6)
        self.assertAlmostEqual(custom[2], 0.2)


if __name__ == "__main__":
    unittest.main()
