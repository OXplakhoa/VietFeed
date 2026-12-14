#!/usr/bin/env python3
"""Build the unaccented term lookup collection for one index version.

Reads `_id` and `df` from `search_terms_<corpus>_<version>`, builds the top-k
accented variant mapping per unaccented key, and writes it to
`search_unaccent_<corpus>_<version>`. Safe to re-run (drops and recreates only
that `search_*` collection).

  .venv/bin/python scripts/build_unaccent.py <corpus> <version> [--per-key 5]
"""
import argparse
import json
import os
import sys
import time

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "service"))
from store import get_db, terms_coll, unaccent_coll  # noqa: E402
from unaccent import build_map  # noqa: E402

BATCH = 2000


def build_unaccent(db, corpus, version, per_key=5):
    """Build and write `search_unaccent_<corpus>_<version>` from `search_terms_*`."""
    tc = db[terms_coll(corpus, version)]
    uc = db[unaccent_coll(corpus, version)]
    mapping = build_map(((d["_id"], d["df"]) for d in tc.find({}, {"df": 1})), per_key=per_key)
    uc.drop()
    batch = []
    for key, variants in mapping.items():
        batch.append({"_id": key, "v": variants})
        if len(batch) >= BATCH:
            uc.insert_many(batch, ordered=False)
            batch.clear()
    if batch:
        uc.insert_many(batch, ordered=False)
    return len(mapping)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("corpus")
    ap.add_argument("version")
    ap.add_argument("--per-key", type=int, default=5)
    a = ap.parse_args()
    t0 = time.time()
    db = get_db()
    n_keys = build_unaccent(db, a.corpus, a.version, per_key=a.per_key)
    print(json.dumps({
        "corpus": a.corpus,
        "version": a.version,
        "unaccent_keys": n_keys,
        "collection": unaccent_coll(a.corpus, a.version),
        "seconds": round(time.time() - t0, 2),
    }))


if __name__ == "__main__":
    main()
