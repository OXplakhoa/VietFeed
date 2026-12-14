"""Unit tests for local index loading, run_local.sh meta, pure export mapping,
and store.get_db client caching (no MongoDB server required)."""
import datetime as dt
import glob
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
for p in (HERE, os.path.join(ROOT, "scripts"), os.path.join(ROOT, "data"), os.path.join(ROOT, "service")):
    if p not in sys.path:
        sys.path.insert(0, p)

import export_vietfeed  # noqa: E402
import load_index  # noqa: E402
import store  # noqa: E402
from reference import build  # noqa: E402

MINI = os.path.join(HERE, "fixtures", "mini.jsonl")


class _FakeCollection:
    def __init__(self, name):
        self.name = name
        self.docs = []
        self.indexes = []

    def drop(self):
        self.docs.clear()
        self.indexes.clear()

    def find_one(self, query):
        for d in self.docs:
            if all(d.get(k) == v for k, v in query.items()):
                return dict(d)
        return None

    def find(self, query=None, projection=None):
        query = query or {}
        out = []
        for d in self.docs:
            if all(d.get(k) == v for k, v in query.items()):
                out.append(dict(d))
        return out

    def replace_one(self, query, doc, upsert=False):
        for i, d in enumerate(self.docs):
            if all(d.get(k) == v for k, v in query.items()):
                self.docs[i] = dict(doc)
                return
        if upsert:
            self.docs.append(dict(doc))

    def update_one(self, query, update):
        for d in self.docs:
            if all(d.get(k) == v for k, v in query.items()):
                d.update(update.get("$set", {}))
                return

    def insert_many(self, docs, ordered=False):
        self.docs.extend(dict(d) for d in docs)

    def create_index(self, field, unique=False):
        self.indexes.append((field, unique))


class _FakeDB:
    def __init__(self):
        self.collections = {}

    def __getitem__(self, name):
        if name not in self.collections:
            self.collections[name] = _FakeCollection(name)
        return self.collections[name]


class RunLocalMetaAndLineSourceTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.out = tempfile.mkdtemp(prefix="vf_local_test_")
        subprocess.run(
            [os.path.join(ROOT, "scripts", "run_local.sh"), MINI, cls.out],
            check=True,
            capture_output=True,
        )
        cls.ref = build(MINI)

    @classmethod
    def tearDownClass(cls):
        shutil.rmtree(cls.out, ignore_errors=True)

    def test_meta_has_postings_and_seconds(self):
        with open(os.path.join(self.out, "meta.json"), encoding="utf-8") as f:
            meta = json.load(f)
        expected_postings = sum(df for df, _ in self.ref["index"].values())
        self.assertEqual(meta["N"], self.ref["N"])
        self.assertEqual(meta["terms"], len(self.ref["index"]))
        self.assertEqual(meta["postings"], expected_postings)
        self.assertIsInstance(meta["postings"], int)
        self.assertIsInstance(meta["seconds"], (int, float))
        self.assertGreaterEqual(meta["seconds"], 0.0)

        # Cross-check postings directly against job3/part-* entries
        counted = 0
        for line in load_index.local_lines(os.path.join(self.out, "job3", "part-*")):
            _, _, _, plist = line.split("\t")
            counted += len(plist.split(","))
        self.assertEqual(meta["postings"], counted)

    def test_local_lines_matches_files(self):
        for rel in ("meta.json", os.path.join("job4", "part-*"), os.path.join("job3", "part-*")):
            pattern = os.path.join(self.out, rel)
            paths = [pattern] if os.path.isfile(pattern) else sorted(glob.glob(pattern))
            expected = []
            for p in paths:
                with open(p, encoding="utf-8") as f:
                    expected.extend(line.rstrip("\r\n") for line in f)
            self.assertEqual(list(load_index.local_lines(pattern)), expected)


class LocalLoadFromDirTest(unittest.TestCase):
    def _write_handcrafted_dir(self, base, meta):
        os.makedirs(os.path.join(base, "job3"), exist_ok=True)
        os.makedirs(os.path.join(base, "job4"), exist_ok=True)
        with open(os.path.join(base, "meta.json"), "w", encoding="utf-8") as f:
            json.dump(meta, f)
        with open(os.path.join(base, "job4", "part-00000"), "w", encoding="utf-8") as f:
            f.write("d1\t3\t1.500000\tvàng giá\n")
        with open(os.path.join(base, "job4", "part-00001"), "w", encoding="utf-8") as f:
            f.write("d2\t2\t1.000000\t\n")
        with open(os.path.join(base, "job3", "part-00000"), "w", encoding="utf-8") as f:
            f.write("giá\t2\t0.000000\td1:1,d2:1\n")
        with open(os.path.join(base, "job3", "part-00001"), "w", encoding="utf-8") as f:
            f.write("vàng\t1\t0.693147\td1:2\n")

    def test_local_lines_sorted_parts_and_missing(self):
        with tempfile.TemporaryDirectory() as tmp:
            self._write_handcrafted_dir(
                tmp, {"N": 2, "dl_sum": 5, "avgdl": 2.5, "terms": 2, "postings": 3, "seconds": 0.12}
            )
            self.assertEqual(
                list(load_index.local_lines(os.path.join(tmp, "job4", "part-*"))),
                ["d1\t3\t1.500000\tvàng giá", "d2\t2\t1.000000\t"],
            )
            self.assertEqual(
                list(load_index.local_lines(os.path.join(tmp, "job3", "part-*"))),
                ["giá\t2\t0.000000\td1:1,d2:1", "vàng\t1\t0.693147\td1:2"],
            )
            with self.assertRaises(FileNotFoundError):
                list(load_index.local_lines(os.path.join(tmp, "job9", "part-*")))

    def test_load_from_dir_writes_only_search_collections_and_handles_optional_meta(self):
        with tempfile.TemporaryDirectory() as tmp:
            corpus_jsonl = os.path.join(tmp, "corpus.jsonl")
            with open(corpus_jsonl, "w", encoding="utf-8") as f:
                f.write(json.dumps({"doc_id": "d1", "title": "Giá vàng", "url": "https://a/1", "topic": "kd", "published_at": "2026-12-01T00:00:00Z"}, ensure_ascii=False) + "\n")
                f.write(json.dumps({"doc_id": "d2", "title": "Giá xăng", "url": "https://a/2", "topic": "kd", "published_at": None}, ensure_ascii=False) + "\n")

            idx1 = os.path.join(tmp, "v20261208000001")
            self._write_handcrafted_dir(
                idx1, {"N": 2, "dl_sum": 5, "avgdl": 2.5, "terms": 2, "postings": 3, "seconds": 0.15}
            )
            db = _FakeDB()
            load_index.load(db, "vietfeed", "v20261208000001", corpus_jsonl, from_dir=idx1)

            self.assertTrue(all(name.startswith("search_") for name in db.collections))
            vdoc = db[store.VERSIONS].find_one({"_id": "vietfeed:v20261208000001"})
            self.assertEqual(vdoc["status"], "ready")
            self.assertEqual(vdoc["hdfs_dir"], idx1)
            self.assertEqual(vdoc["postings"], 3)
            self.assertEqual(vdoc["build_seconds"], 0.15)
            self.assertEqual(vdoc["unaccent_keys"], 2)
            self.assertEqual(len(db[store.docs_coll("vietfeed", "v20261208000001")].docs), 2)
            self.assertEqual(len(db[store.terms_coll("vietfeed", "v20261208000001")].docs), 2)

            # Optional meta keys omitted: still succeeds and computes postings
            idx2 = os.path.join(tmp, "v20261208000002")
            self._write_handcrafted_dir(idx2, {"N": 2, "avgdl": 2.5, "terms": 2})
            load_index.load(db, "vietfeed", "v20261208000002", corpus_jsonl, from_dir=idx2)
            vdoc2 = db[store.VERSIONS].find_one({"_id": "vietfeed:v20261208000002"})
            self.assertEqual(vdoc2["status"], "ready")
            self.assertEqual(vdoc2["postings"], 3)
            self.assertIsNone(vdoc2["build_seconds"])

            # Refuses to reload the currently live version
            load_index.switch(db, "vietfeed", "v20261208000001")
            with self.assertRaises(SystemExit):
                load_index.load(db, "vietfeed", "v20261208000001", corpus_jsonl, from_dir=idx1)


class ExportBuildRowsTest(unittest.TestCase):
    def test_filters_active_and_maps_fields(self):
        sources = [
            {"_id": "s1", "name": "VnExpress", "slug": "vnexpress", "is_active": True},
            {"_id": "s2", "name": "Tuoi Tre", "slug": "", "is_active": True},
            {"_id": "s3", "name": "Inactive", "slug": "inactive", "is_active": False},
            {"_id": "s4", "name": "MissingFlag", "slug": "missing"},
        ]
        categories = [
            {"_id": "c1", "name": "Kinh doanh", "slug": "kinh-doanh", "is_active": True},
            {"_id": "c2", "name": "Thể thao", "is_active": True},
            {"_id": "c3", "name": "Ẩn", "slug": "an", "is_active": False},
        ]
        tz_vn = dt.timezone(dt.timedelta(hours=7))
        articles = [
            {
                "_id": "a1",
                "source_id": "s1",
                "category_id": "c1",
                "title": "Giá vàng tăng",
                "original_url": "https://vnexpress.net/a1",
                "description": "Mô tả 1",
                "published_at": dt.datetime(2026, 12, 8, 10, 0, 0),
                "created_at": dt.datetime(2026, 12, 8, 17, 5, 0, tzinfo=tz_vn),
            },
            {
                "_id": 202,
                "source_id": "s2",
                "category_id": "c2",
                "title": "Bóng đá",
                "original_url": None,
                "published_at": "2026-12-08T09:00:00Z",
                "created_at": None,
            },
            # Excluded: inactive source
            {"_id": "a3", "source_id": "s3", "category_id": "c1", "title": "Drop 1"},
            # Excluded: source missing is_active
            {"_id": "a4", "source_id": "s4", "category_id": "c1", "title": "Drop 2"},
            # Excluded: inactive category
            {"_id": "a5", "source_id": "s1", "category_id": "c3", "title": "Drop 3"},
            # Excluded: missing ids
            {"_id": "a6", "source_id": None, "category_id": "c1", "title": "Drop 4"},
        ]

        rows = export_vietfeed.build_rows(sources, categories, articles)
        self.assertEqual(
            rows,
            [
                {
                    "doc_id": "a1",
                    "title": "Giá vàng tăng",
                    "url": "https://vnexpress.net/a1",
                    "topic": "kinh-doanh",
                    "source": "vnexpress",
                    "published_at": "2026-12-08T10:00:00.000Z",
                    "created_at": "2026-12-08T10:05:00.000Z",
                    "body": "Mô tả 1",
                },
                {
                    "doc_id": "202",
                    "title": "Bóng đá",
                    "url": None,
                    "topic": "Thể thao",
                    "source": "Tuoi Tre",
                    "published_at": "2026-12-08T09:00:00Z",
                    "created_at": None,
                    "body": None,
                },
            ],
        )


class StoreGetDbCacheTest(unittest.TestCase):
    def test_get_db_reuses_client_and_selects_name(self):
        orig_client, orig_uri = store._client, store._client_uri
        try:
            store._client, store._client_uri = None, None
            fake_client = mock.MagicMock()
            with mock.patch.dict(os.environ, {"MONGO_URI": "mongodb://127.0.0.1:27018/", "MONGO_DB": "search_db"}, clear=False):
                with mock.patch.object(store, "MongoClient", return_value=fake_client) as mc:
                    db_default = store.get_db()
                    db_empty = store.get_db("")
                    db_export = store.get_db("prod_db")
                    self.assertEqual(mc.call_count, 1)
                    fake_client.__getitem__.assert_any_call("search_db")
                    fake_client.__getitem__.assert_any_call("prod_db")
                    self.assertIs(db_default, fake_client["search_db"])
                    self.assertIs(db_empty, fake_client["search_db"])
                    self.assertIs(db_export, fake_client["prod_db"])
        finally:
            store._client, store._client_uri = orig_client, orig_uri


if __name__ == "__main__":
    unittest.main()
