"""API tests against a throwaway MongoDB (scripts/cluster.sh devmongo, port 27019).
Loads the 4-document fixture as a fake index, then checks the endpoints and a
live version switch. Skipped when the test MongoDB is not reachable."""
import json
import math
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
os.environ.setdefault("MONGO_URI", "mongodb://127.0.0.1:27019/")
os.environ["MONGO_DB"] = "vftest_service"
os.environ["SEARCH_CORPORA"] = "mini"
os.environ["SEARCH_POINTER_POLL"] = "0.2"

try:
    from pymongo import MongoClient
    MongoClient(os.environ["MONGO_URI"], serverSelectionTimeoutMS=1500).admin.command("ping")
    MONGO_OK = True
except Exception:
    MONGO_OK = False


def load_fixture(db, version, ref):
    sys.path.insert(0, os.path.join(HERE, "..", "service"))
    sys.path.insert(0, os.path.join(HERE, "..", "scripts"))
    from store import CURRENT, VERSIONS, docs_coll, terms_coll
    from build_unaccent import build_unaccent
    tc, dc = db[terms_coll("mini", version)], db[docs_coll("mini", version)]
    tc.drop(); dc.drop()
    from ranking import encode_postings
    from bson.binary import Binary
    ids = sorted(ref["docs"])
    ordinal = {d: i for i, d in enumerate(ids)}
    rows = []
    for t, (df, idf) in ref["index"].items():
        db_, tf_ = encode_postings([(d, c[t]) for d, c in ref["tf"].items() if t in c], ordinal)
        rows.append({"_id": t, "df": df, "idf": idf, "d": Binary(db_), "tf": Binary(tf_)})
    tc.insert_many(rows)
    with open(os.path.join(HERE, "fixtures", "mini.jsonl"), encoding="utf-8") as f:
        meta = {r["doc_id"]: r for r in (json.loads(l) for l in f if l.strip())}
    dc.insert_many([
        {"_id": d, "i": ordinal[d], "dl": v[0], "norm": v[1], "top": v[2],
         "title": meta[d]["title"], "published_at": meta[d].get("published_at")}
        for d, v in ref["docs"].items()
    ])
    build_unaccent(db, "mini", version)
    db[VERSIONS].replace_one({"_id": f"mini:{version}"}, {"_id": f"mini:{version}", "corpus": "mini", "version": version,
                             "status": "ready", "N": ref["N"], "avgdl": ref["avgdl"], "terms": len(ref["index"])}, upsert=True)
    return CURRENT


@unittest.skipUnless(MONGO_OK, "test MongoDB on 127.0.0.1:27019 not running (scripts/cluster.sh devmongo)")
class ServiceTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        from reference import build
        cls.ref = build(os.path.join(HERE, "fixtures", "mini.jsonl"))
        cls.db = MongoClient(os.environ["MONGO_URI"])[os.environ["MONGO_DB"]]
        current = load_fixture(cls.db, "v1", cls.ref)
        cls.db[current].replace_one({"_id": "mini"}, {"_id": "mini", "version": "v1"}, upsert=True)
        from fastapi.testclient import TestClient
        from service.app import app
        cls.client = TestClient(app)
        cls.client.__enter__()

    @classmethod
    def tearDownClass(cls):
        cls.client.__exit__(None, None, None)
        cls.db.client.drop_database(os.environ["MONGO_DB"])

    def test_health_and_stats(self):
        self.assertEqual(self.client.get("/health").json()["status"], "ok")
        s = self.client.get("/stats").json()
        self.assertEqual((s["N"], s["version"]), (4, "v1"))

    def test_search_both_rankers(self):
        for r in ("bm25", "tfidf"):
            d = self.client.get("/search", params={"q": "giá vàng", "ranker": r, "k": 3}).json()
            ids = [x["doc_id"] for x in d["results"]]
            self.assertIn(ids[0], {"d1", "d4"})
            self.assertNotIn("d3", ids)
            self.assertIn("took_ms", d)
            self.assertTrue(all(x["title"] for x in d["results"]))

    def test_unaccented_search(self):
        from unaccent import strip_accents
        for r in ("bm25", "tfidf"):
            acc = self.client.get("/search", params={"q": "giá vàng", "ranker": r, "k": 3}).json()
            unacc = self.client.get("/search", params={"q": strip_accents("giá vàng"), "ranker": r, "k": 3}).json()
            self.assertEqual(acc["expanded_terms"], {})
            self.assertTrue(unacc["expanded_terms"])
            self.assertEqual(unacc["results"][0]["doc_id"], acc["results"][0]["doc_id"])
            self.assertIn("giá", unacc["expanded_terms"])
            self.assertIn("vàng", unacc["expanded_terms"])

    def test_tfidf_score_value(self):
        d = self.client.get("/search", params={"q": "vàng", "ranker": "tfidf"}).json()
        s = {x["doc_id"]: x["score"] for x in d["results"]}
        exp = (1 + math.log(4)) * math.log(2) / self.ref["docs"]["d1"][1]
        self.assertAlmostEqual(s["d1"], exp, places=5)

    def test_related_excludes_itself(self):
        d = self.client.get("/related/d1").json()
        self.assertNotIn("d1", [x["doc_id"] for x in d["results"]])
        self.assertEqual(d["results"][0]["doc_id"], "d4")    # shares "vàng", "giá_vàng", "tăng"

    def test_errors(self):
        self.assertEqual(self.client.get("/search", params={"q": "x", "ranker": "nope"}).status_code, 422)
        self.assertEqual(self.client.get("/related/missing").status_code, 404)
        self.assertEqual(self.client.get("/search", params={"q": "vàng", "corpus": "other"}).status_code, 404)
        self.assertEqual(self.client.get("/search", params={"q": "của và"}).json()["results"], [])

    def test_freshness_boost(self):
        for r in ("bm25", "tfidf"):
            base = self.client.get("/search", params={"q": "giá vàng", "ranker": r, "k": 3}).json()
            off = self.client.get("/search", params={"q": "giá vàng", "ranker": r, "k": 3, "fresh": "false"}).json()
            self.assertIs(base["fresh"], False)
            self.assertIsNone(base["half_life"])
            self.assertIs(off["fresh"], False)
            self.assertIsNone(off["half_life"])
            self.assertEqual(off["results"], base["results"])
            self.assertEqual(base["results"][0]["doc_id"], "d1")

            on = self.client.get("/search", params={
                "q": "giá vàng", "ranker": r, "k": 3, "fresh": "true", "half_life": 0.5,
            }).json()
            self.assertIs(on["fresh"], True)
            self.assertEqual(on["half_life"], 0.5)
            # d4 (2026-11-04) is newest in mini.jsonl; tiny half_life flips it ahead of d1 (2026-11-01).
            self.assertEqual(on["results"][0]["doc_id"], "d4")
            base_scores = {x["doc_id"]: x["score"] for x in base["results"]}
            on_scores = {x["doc_id"]: x["score"] for x in on["results"]}
            self.assertEqual(on_scores["d4"], base_scores["d4"])
            self.assertLess(on_scores["d1"], base_scores["d1"])
        self.assertEqual(self.client.get("/search", params={"q": "vàng", "half_life": 0}).status_code, 422)
        self.assertEqual(self.client.get("/search", params={"q": "vàng", "half_life": 5000}).status_code, 422)

    def test_version_switch_without_downtime(self):
        import time
        from service.store import CURRENT
        load_fixture(self.db, "v2", self.ref)
        self.db[CURRENT].replace_one({"_id": "mini"}, {"_id": "mini", "version": "v2"})
        seen = set()
        for _ in range(30):                      # keep querying while the pointer moves
            r = self.client.get("/search", params={"q": "vàng"})
            self.assertEqual(r.status_code, 200)
            seen.add(r.json()["version"])
            if "v2" in seen:
                break
            time.sleep(0.1)
        self.assertIn("v2", seen)
        self.db[CURRENT].replace_one({"_id": "mini"}, {"_id": "mini", "version": "v1"})


if __name__ == "__main__":
    unittest.main()
