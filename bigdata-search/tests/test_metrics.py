import math
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "eval"))
from metrics import dcg, evaluate, ndcg, precision, rr  # noqa: E402


class MetricsTest(unittest.TestCase):
    rel = {"a": 2, "b": 0, "c": 1, "d": 2}

    def test_precision(self):
        self.assertEqual(precision(["a", "b", "c", "x", "y"], self.rel, 5), 2 / 5)

    def test_rr(self):
        self.assertEqual(rr(["b", "x", "c"], self.rel, 10), 1 / 3)
        self.assertEqual(rr(["b", "x"], self.rel, 10), 0.0)

    def test_ndcg_by_hand(self):
        got = ndcg(["c", "a", "b"], self.rel, 10)
        d = (2**1 - 1) / math.log2(2) + (2**2 - 1) / math.log2(3)
        ideal = 3 / math.log2(2) + 3 / math.log2(3) + 1 / math.log2(4)
        self.assertAlmostEqual(got, d / ideal)
        self.assertAlmostEqual(ndcg(["a", "d", "c"], self.rel, 10), 1.0)
        self.assertEqual(dcg([]), 0)

    def test_evaluate(self):
        runs = {"queries": {"q1": {"type": "mot_tu", "query": "x", "like": ["b", "c"], "tfidf": ["a", "d"], "bm25": ["a", "c"]}}}
        labels = {("q1", d): l for d, l in self.rel.items()}
        r = evaluate(runs, labels)
        self.assertEqual(r["queries_evaluated"], 1)
        self.assertEqual(r["overall"]["tfidf"]["MRR"], 1.0)
        self.assertEqual(r["overall"]["like"]["MRR"], 0.5)
        self.assertEqual(r["by_type"]["mot_tu"]["n"], 1)


if __name__ == "__main__":
    unittest.main()
