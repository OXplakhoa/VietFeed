#!/usr/bin/env python3
"""Query latency: search service (inverted index) vs LIKE-style regex on MongoDB.

  .venv/bin/python scripts/bench_latency.py --corpus vietfeed --rounds 5 \
      [--like-collection articles --like-fields title,description --like-sort published_at] \
      [--out metrics/latency_vietfeed.json]
Service latency is measured client-side (HTTP round trip) and server-side (took_ms).
LIKE mirrors VietFeed's SearchController: case-insensitive regex on the fields,
sorted by date, limit 12. Reports mean and p95 in milliseconds.
"""
import argparse
import json
import os
import re
import statistics
import sys
import time
import urllib.parse
import urllib.request

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "service"))


def pct(v, p):
    v = sorted(v)
    return v[min(len(v) - 1, int(round(p / 100 * (len(v) - 1))))]


def summary(v):
    return {"n": len(v), "mean_ms": round(statistics.fmean(v), 2), "p50_ms": round(pct(v, 50), 2),
            "p95_ms": round(pct(v, 95), 2), "max_ms": round(max(v), 2)}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--corpus", default="vietfeed")
    ap.add_argument("--service", default=os.environ.get("SEARCH_URL", "http://127.0.0.1:8090"))
    ap.add_argument("--queries", default=os.path.join(os.path.dirname(__file__), "..", "eval", "bench_queries.txt"))
    ap.add_argument("--rounds", type=int, default=5)
    ap.add_argument("--k", type=int, default=10)
    ap.add_argument("--like-collection")
    ap.add_argument("--like-fields", default="title,description")
    ap.add_argument("--like-sort", default="published_at")
    ap.add_argument("--out")
    a = ap.parse_args()
    queries = [l.strip() for l in open(a.queries, encoding="utf-8") if l.strip() and not l.startswith("#")]

    res = {"corpus": a.corpus, "queries": len(queries), "rounds": a.rounds, "k": a.k}
    for ranker in ("tfidf", "bm25"):
        client, server = [], []
        for q in queries:                                  # warm-up round (not timed)
            urllib.request.urlopen(f"{a.service}/search?" + urllib.parse.urlencode({"q": q, "ranker": ranker, "k": a.k, "corpus": a.corpus})).read()
        for _ in range(a.rounds):
            for q in queries:
                url = f"{a.service}/search?" + urllib.parse.urlencode({"q": q, "ranker": ranker, "k": a.k, "corpus": a.corpus})
                t0 = time.perf_counter()
                d = json.loads(urllib.request.urlopen(url).read())
                client.append((time.perf_counter() - t0) * 1000)
                server.append(d["took_ms"])
        res[ranker] = {"client": summary(client), "server": summary(server)}

    if a.like_collection:
        from store import get_db
        db = get_db()
        coll = db[a.like_collection]
        fields = a.like_fields.split(",")
        times = []
        for r in range(a.rounds + 1):
            for q in queries:
                rx = {"$regex": re.escape(q), "$options": "i"}
                t0 = time.perf_counter()
                list(coll.find({"$or": [{f: rx} for f in fields]}, {"_id": 1}).sort(a.like_sort, -1).limit(12))
                if r:                                      # round 0 = warm-up
                    times.append((time.perf_counter() - t0) * 1000)
        res["like"] = {"collection": a.like_collection, "fields": fields, "client": summary(times)}

    print(json.dumps(res, ensure_ascii=False, indent=2))
    if a.out:
        json.dump(res, open(a.out, "w", encoding="utf-8"), ensure_ascii=False, indent=2)


if __name__ == "__main__":
    main()
