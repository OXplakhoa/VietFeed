"""Unit tests for unaccented Vietnamese query helpers and weighted ranking."""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "service"))
from unaccent import build_map, expand_query, has_accents, strip_accents  # noqa: E402

try:
    import numpy as np
    from ranking import score_bm25, score_tfidf  # noqa: E402
    HAS_NUMPY = True
except ImportError:
    HAS_NUMPY = False


class UnaccentTest(unittest.TestCase):
    def test_strip_accents_and_d(self):
        self.assertEqual(strip_accents("giá vàng"), "gia vang")
        self.assertEqual(strip_accents("Đồng bằng sông Cửu Long"), "dong bang song cuu long")
        self.assertEqual(strip_accents("ĐÀ NẴNG"), "da nang")
        self.assertEqual(strip_accents("hòa_bình"), "hoa_binh")   # NFD combining marks
        self.assertEqual(strip_accents("gia_vang"), "gia_vang")

    def test_has_accents(self):
        self.assertTrue(has_accents("giá"))
        self.assertTrue(has_accents("giá_vàng"))
        self.assertTrue(has_accents("đồng"))
        self.assertTrue(has_accents("ĐÀ"))
        self.assertFalse(has_accents("gia"))
        self.assertFalse(has_accents("gia_vang"))
        self.assertFalse(has_accents("U23"))
        self.assertFalse(has_accents(""))

    def test_build_map_ordering_limit_and_ascii_self(self):
        terms = [
            ("giá", 100),
            ("già", 50),
            ("giả", 50),     # tie with "già" -> alphabetical: "già" < "giả"
            ("gia", 30),     # ASCII term in index must be kept
            ("giã", 20),
            ("gịa", 5),      # 6th variant -> dropped with per_key=5
            ("vàng", 80),
        ]
        m = build_map(terms, per_key=5)
        self.assertEqual(
            m["gia"],
            [["giá", 100], ["già", 50], ["giả", 50], ["gia", 30], ["giã", 20]],
        )
        self.assertEqual(m["vang"], [["vàng", 80]])
        self.assertEqual(build_map([]), {})

    def test_expand_query_weights_sum_to_one(self):
        lookup_data = {
            "gia": [["giá", 75], ["gia", 25]],
            "vang": [["vàng", 90], ["vang", 10]],
        }
        calls = []

        def lookup(keys):
            calls.append(keys)
            return {k: lookup_data[k] for k in keys if k in lookup_data}

        out = expand_query({"gia": 2, "vang": 1}, lookup)
        self.assertEqual(len(calls), 1)
        self.assertAlmostEqual(out["giá"][1] + out["gia"][1], 1.0)
        self.assertAlmostEqual(out["vàng"][1] + out["vang"][1], 1.0)
        self.assertEqual(out["giá"], (2, 0.75))
        self.assertEqual(out["gia"], (2, 0.25))
        self.assertEqual(out["vàng"], (1, 0.9))
        self.assertEqual(out["vang"], (1, 0.1))

    def test_expand_query_accented_unchanged(self):
        called = False

        def lookup(keys):
            nonlocal called
            called = True
            return {}

        # Mixed accented + ASCII query must not expand
        qtf = {"giá": 1, "vang": 2}
        self.assertEqual(expand_query(qtf, lookup), {"giá": (1, 1.0), "vang": (2, 1.0)})
        self.assertFalse(called)

    def test_expand_query_unknown_term_and_collision(self):
        def lookup(keys):
            return {"a": [["á", 3], ["à", 1]], "b": [["á", 1], ["b", 3]]}

        out = expand_query({"a": 1, "b": 1, "unknown": 2}, lookup)
        self.assertEqual(out["unknown"], (2, 1.0))
        # "á" gets 0.75 from "a" and 0.25 from "b" -> keeps larger weight 0.75
        self.assertEqual(out["á"], (1, 0.75))
        self.assertEqual(out["à"], (1, 0.25))
        self.assertEqual(out["b"], (1, 0.75))
        self.assertEqual(expand_query({}, lookup), {})


@unittest.skipUnless(HAS_NUMPY, "numpy not installed")
class WeightedRankingTest(unittest.TestCase):
    def test_tuple_weight_one_matches_int_count(self):
        terms = {"giá": (1, 0.5, np.array([0], dtype="<i4"), np.array([3], dtype="<i4"))}
        norms = np.array([2.0, 1.0])
        dls = np.array([10.0, 10.0])

        s_int, m_int = score_tfidf({"giá": 2}, terms, norms)
        s_tup, m_tup = score_tfidf({"giá": (2, 1.0)}, terms, norms)
        self.assertEqual(s_int.tolist(), s_tup.tolist())
        self.assertEqual(m_int.tolist(), m_tup.tolist())

        b_int, bm_int = score_bm25({"giá": 2}, terms, dls, 10.0)
        b_tup, bm_tup = score_bm25({"giá": (2, 1.0)}, terms, dls, 10.0)
        self.assertEqual(b_int.tolist(), b_tup.tolist())
        self.assertEqual(bm_int.tolist(), bm_tup.tolist())

    def test_bm25_and_tfidf_multi_term_weights(self):
        terms = {
            "giá": (1, 1.0, np.array([0], dtype="<i4"), np.array([2], dtype="<i4")),
            "già": (1, 1.0, np.array([1], dtype="<i4"), np.array([2], dtype="<i4")),
        }
        norms = np.array([2.0, 2.0])
        dls = np.array([10.0, 10.0])

        sb, _ = score_bm25({"giá": (1, 0.8), "già": (1, 0.2)}, terms, dls, 10.0)
        self.assertAlmostEqual(sb[0] / sb[1], 4.0)

        st, _ = score_tfidf({"giá": (1, 0.8), "già": (1, 0.2)}, terms, norms)
        self.assertAlmostEqual(st[0] / st[1], 4.0)


if __name__ == "__main__":
    unittest.main()
