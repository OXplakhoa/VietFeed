"""Unit tests for scripts/prune_versions.py pure planning and parsing helpers."""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "scripts"))
import prune_versions as pv  # noqa: E402


class PrunePlanTest(unittest.TestCase):
    def test_keeps_newest_n_releases(self):
        versions = [
            "v202612031032",
            "v202612031034",
            "v20261203110417",
            "v20261203125838",
            "v20261207152127",
        ]
        keep_set, prune_list = pv.plan(
            versions, current=None, keep=3, protected=set(), include_scratch=False
        )
        self.assertEqual(keep_set, {"v20261203110417", "v20261203125838", "v20261207152127"})
        self.assertEqual(prune_list, ["v202612031032", "v202612031034"])

        keep_zero, prune_all = pv.plan(
            versions, current=None, keep=0, protected=set(), include_scratch=False
        )
        self.assertEqual(keep_zero, set())
        self.assertEqual(prune_all, sorted(versions))

        keep_all, prune_none = pv.plan(
            versions, current=None, keep=10, protected=set(), include_scratch=False
        )
        self.assertEqual(keep_all, set(versions))
        self.assertEqual(prune_none, [])

    def test_always_keeps_current_even_if_old(self):
        versions = [
            "v202612031032",
            "v20261203110417",
            "v20261203125838",
            "v20261207152127",
        ]
        keep_set, prune_list = pv.plan(
            versions, current="v202612031032", keep=2, protected=set(), include_scratch=False
        )
        self.assertEqual(keep_set, {"v202612031032", "v20261203125838", "v20261207152127"})
        self.assertEqual(prune_list, ["v20261203110417"])

        keep_scratch, prune_scratch = pv.plan(
            ["vtest", "v20261203125838"],
            current="vtest",
            keep=1,
            protected=set(),
            include_scratch=True,
        )
        self.assertEqual(keep_scratch, {"vtest", "v20261203125838"})
        self.assertEqual(prune_scratch, [])

    def test_never_prunes_protected(self):
        self.assertIn("v20261203114540", pv.PROTECTED["kaggle"])
        versions = [
            "v20261203114540",
            "v20261204010101",
            "v20261205010101",
            "v20261206010101",
            "bench-r1",
        ]
        keep_set, prune_list = pv.plan(
            versions,
            current="v20261206010101",
            keep=2,
            protected={"v20261203114540", "bench-r1"},
            include_scratch=True,
        )
        self.assertEqual(
            keep_set,
            {"v20261203114540", "v20261205010101", "v20261206010101", "bench-r1"},
        )
        self.assertEqual(prune_list, ["v20261204010101"])

    def test_scratch_only_with_flag(self):
        scratches = [
            "bench-r1",
            "fault-20261203123638",
            "vtest",
            "v12345",
            "v20261203103",      # 11 digits: not a release
            "v202612031145401",  # 15 digits: not a release
        ]
        versions = scratches + ["v20261203125838", "v20261207152127"]

        keep_no_flag, prune_no_flag = pv.plan(
            versions, current=None, keep=1, protected=set(), include_scratch=False
        )
        self.assertEqual(keep_no_flag, set(scratches) | {"v20261207152127"})
        self.assertEqual(prune_no_flag, ["v20261203125838"])

        keep_flag, prune_flag = pv.plan(
            versions, current="bench-r1", keep=1, protected={"vtest"}, include_scratch=True
        )
        self.assertEqual(keep_flag, {"bench-r1", "vtest", "v20261207152127"})
        self.assertEqual(
            prune_flag,
            sorted([
                "fault-20261203123638",
                "v12345",
                "v20261203103",
                "v202612031145401",
                "v20261203125838",
            ]),
        )

    def test_rejects_invalid_names(self):
        bad_names = ["", "../x", "v1;rm", "a b", "has_underscore", "a/b", "v1$"]
        for bad in bad_names:
            with self.subTest(bad=bad):
                with self.assertRaises(ValueError):
                    pv.plan([bad], current=None, keep=1, protected=set(), include_scratch=False)
                with self.assertRaises(ValueError):
                    pv.plan(["v20261207152127"], current=bad, keep=1, protected=set(), include_scratch=False)
                with self.assertRaises(ValueError):
                    pv.plan(["v20261207152127"], current=None, keep=1, protected={bad}, include_scratch=False)

        with self.assertRaises(ValueError):
            pv.plan(["v20261207152127"], current=None, keep=-1, protected=set(), include_scratch=False)
        with self.assertRaises(ValueError):
            pv.plan(["v20261207152127"], current=None, keep=True, protected=set(), include_scratch=False)

    def test_collection_matching_and_corpus_prefix_isolation(self):
        colls = [
            "articles",
            "search_versions",
            "search_current",
            "search_terms_vietfeed_v20261203125838",
            "search_docs_vietfeed_v20261203125838",
            "search_unaccent_vietfeed_v20261203125838",
            "search_terms_vietfeed_bench_r1",
            "search_terms_vietfeed_sample_vtest",
            "search_docs_vietfeed_sample_vtest",
        ]
        found = pv.extract_mongo_collection_versions(
            "vietfeed", colls, other_corpora={"vietfeed", "vietfeed-sample"}
        )
        self.assertEqual(
            found,
            {
                "v20261203125838": [
                    "search_docs_vietfeed_v20261203125838",
                    "search_terms_vietfeed_v20261203125838",
                    "search_unaccent_vietfeed_v20261203125838",
                ],
                "bench-r1": ["search_terms_vietfeed_bench_r1"],
            },
        )

    def test_parse_hdfs_ls_and_du(self):
        ls_out = (
            "Found 3 items\n"
            "drwxr-xr-x   - root supergroup          0 2026-12-03 11:45 /vf/kaggle/index/v20261203114540\n"
            "drwxr-xr-x   - root supergroup          0 2026-12-03 12:36 /vf/kaggle/index/fault-20261203123638\n"
            "-rw-r--r--   2 root supergroup         10 2026-12-03 12:40 /vf/kaggle/index/README.txt\n"
        )
        self.assertEqual(
            pv.parse_hdfs_ls(ls_out, "kaggle"),
            ["fault-20261203123638", "v20261203114540"],
        )

        du_out = (
            "1024  2048  /vf/kaggle/index/fault-20261203123638\n"
            "512   1024  /vf/kaggle/index/v20261203114540\n"
        )
        self.assertEqual(
            pv.parse_hdfs_du(du_out),
            {
                "/vf/kaggle/index/fault-20261203123638": (1024, 2048),
                "/vf/kaggle/index/v20261203114540": (512, 1024),
            },
        )


if __name__ == "__main__":
    unittest.main()
