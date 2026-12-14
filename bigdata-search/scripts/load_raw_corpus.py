#!/usr/bin/env python3
"""Load a normalised corpus (title + body) into MongoDB as `search_raw_<corpus>`,
so the LIKE baseline can be timed on the same data as the inverted index.
Mirrors VietFeed's article fields: title, description (= body), published_at.

  .venv/bin/python scripts/load_raw_corpus.py kaggle data/work/kaggle/kaggle.jsonl
"""
import datetime as dt
import json
import os
import sys
import time

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "service"))
from store import PREFIX, get_db  # noqa: E402

corpus, path = sys.argv[1], sys.argv[2]
db = get_db()
coll = db[f"{PREFIX}raw_{corpus.replace('-', '_')}"]
coll.drop()
t0, batch, n = time.time(), [], 0
with open(path, encoding="utf-8") as f:
    for line in f:
        r = json.loads(line)
        pa = r.get("published_at")
        batch.append({"_id": r["doc_id"], "title": r["title"], "description": r.get("body") or "",
                      "published_at": dt.datetime.fromisoformat(pa.replace("Z", "+00:00")) if pa else None})
        n += 1
        if len(batch) >= 2000:
            coll.insert_many(batch, ordered=False)
            batch = []
if batch:
    coll.insert_many(batch, ordered=False)
coll.create_index([("published_at", -1)])      # VietFeed sorts LIKE results by date
print(json.dumps({"collection": coll.name, "docs": n, "seconds": round(time.time() - t0, 2)}))
