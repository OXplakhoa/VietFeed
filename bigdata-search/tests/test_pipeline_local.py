"""Runs the job chain with pipes (cat | mapper | sort | reducer) and checks it
against the pure-Python reference; also checks hand-computed values on the
4-document fixture used as the worked example in the report."""
import json
import math
import os
import subprocess
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.join(HERE, "..")
sys.path.insert(0, HERE)
from reference import build, verify  # noqa: E402

MINI = os.path.join(HERE, "fixtures", "mini.jsonl")
SAMPLE = os.path.join(ROOT, "sample", "vietfeed_sample_1000.jsonl")


def run_local(corpus):
    out = tempfile.mkdtemp(prefix="vf_local_")
    subprocess.run([os.path.join(ROOT, "scripts", "run_local.sh"), corpus, out],
                   check=True, capture_output=True)
    return out


class MiniExampleTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.out = run_local(MINI)
        cls.ref = build(MINI)

    def test_matches_reference(self):
        self.assertEqual(verify(MINI, self.out, self.ref), [])

    def test_hand_computed(self):
        r = self.ref
        self.assertEqual(r["N"], 4)
        # d1: "vàng" once in title (x3) + once in body = 4
        self.assertEqual(r["tf"]["d1"]["vàng"], 4)
        # d4: title "Vàng nhẫn và vàng miếng" -> 2 x 3, body 2 -> 8
        self.assertEqual(r["tf"]["d4"]["vàng"], 8)
        # "vàng" in d1, d4 -> df = 2, idf = ln(4/2)
        self.assertEqual(r["index"]["vàng"][0], 2)
        self.assertAlmostEqual(r["index"]["vàng"][1], math.log(2), places=6)
        # "giá" in d1, d2, d4 -> df 3; "hôm_nay" in d1, d2, d3 -> df 3
        self.assertEqual(r["index"]["giá"][0], 3)
        self.assertEqual(r["index"]["hôm_nay"][0], 3)
        # "giá_vàng" in d1 (title + body) and d4 (body) -> df 2, kept
        self.assertEqual(r["index"]["giá_vàng"][0], 2)
        # pair only in d3 with df = 1 is dropped, syllable with df = 1 is kept
        self.assertNotIn("việt_nam", r["index"])
        self.assertIn("việt", r["index"])

    def test_meta(self):
        meta = json.load(open(os.path.join(self.out, "meta.json")))
        self.assertEqual(meta["N"], 4)
        self.assertAlmostEqual(meta["avgdl"], self.ref["avgdl"])


@unittest.skipUnless(os.path.exists(SAMPLE), "sample not generated (run Stage 1)")
class SampleTest(unittest.TestCase):
    def test_sample_matches_reference(self):
        self.assertEqual(verify(SAMPLE, run_local(SAMPLE)), [])


if __name__ == "__main__":
    unittest.main()
