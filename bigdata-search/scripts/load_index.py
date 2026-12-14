#!/usr/bin/env python3
"""Load one index version from HDFS or a local directory into MongoDB, build its
unaccent lookup collection, and (optionally) switch the `current` pointer. Old
versions are kept so the pointer can be moved back. Only `search_*` collections
are written.

  .venv/bin/python scripts/load_index.py <corpus> <version> [--from-dir DIR] --corpus-jsonl data/work/<corpus>/<corpus>.jsonl [--switch]
  .venv/bin/python scripts/load_index.py <corpus> --switch-to <version>     # move pointer only (rollback)
  .venv/bin/python scripts/load_index.py <corpus> --drop <version>          # delete an old, non-current version
"""
import argparse
import datetime as dt
import glob
import json
import os
import subprocess
import sys
import time

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, "..", "service"))
from bson.binary import Binary  # noqa: E402
from build_unaccent import build_unaccent  # noqa: E402
from ranking import encode_postings  # noqa: E402
from store import CURRENT, VERSIONS, docs_coll, get_db, terms_coll, unaccent_coll  # noqa: E402

NN = os.environ.get("HADOOP_MASTER_CONTAINER", "vfsearch-namenode")
BATCH = 2000


def hdfs_lines(path):
    """Stream text lines of HDFS files through `hdfs dfs -cat` in the master container."""
    proc = subprocess.Popen(["docker", "exec", NN, "bash", "-c", f"hdfs dfs -cat {path}"],
                            stdout=subprocess.PIPE, bufsize=1 << 20)
    for raw in proc.stdout:
        yield raw.decode("utf-8").rstrip("\r\n")
    if proc.wait() != 0:
        raise RuntimeError(f"hdfs dfs -cat {path} failed")


def local_lines(path):
    """Stream text lines from a local file or sorted glob pattern."""
    paths = [path] if os.path.isfile(path) else sorted(glob.glob(path))
    if not paths:
        raise FileNotFoundError(f"no local files match {path}")
    for p in paths:
        with open(p, encoding="utf-8") as f:
            for line in f:
                yield line.rstrip("\r\n")


def flush(coll, batch):
    if batch:
        coll.insert_many(batch, ordered=False)
        batch.clear()


def switch(db, corpus, version):
    v = db[VERSIONS].find_one({"_id": f"{corpus}:{version}"})
    if not v or v.get("status") != "ready":
        sys.exit(f"version {corpus}:{version} is not loaded/ready")
    prev = db[CURRENT].find_one({"_id": corpus})
    db[CURRENT].replace_one({"_id": corpus}, {"_id": corpus, "version": version,
                                              "switched_at": dt.datetime.now(dt.timezone.utc)}, upsert=True)
    print(f"current[{corpus}]: {prev and prev.get('version')} -> {version}")


def load(db, corpus, version, corpus_jsonl, from_dir=None, line_source=None):
    if from_dir is not None:
        base = from_dir.rstrip("/\\") or from_dir
        read_lines = line_source or local_lines
        join = os.path.join
    else:
        base = f"/vf/{corpus}/index/{version}"
        read_lines = line_source or hdfs_lines
        join = lambda *parts: "/".join(parts)

    meta = json.loads("\n".join(read_lines(join(base, "meta.json"))))
    tc, dc = db[terms_coll(corpus, version)], db[docs_coll(corpus, version)]
    uc_name = unaccent_coll(corpus, version)
    cur = db[CURRENT].find_one({"_id": corpus})
    if cur and cur.get("version") == version:
        sys.exit("refusing to reload the version that is currently live")
    tc.drop()
    dc.drop()
    db[uc_name].drop()
    vid = f"{corpus}:{version}"
    db[VERSIONS].replace_one({"_id": vid}, {
        "_id": vid, "corpus": corpus, "version": version,
        "status": "loading", "N": meta["N"], "avgdl": meta.get("avgdl", 0.0),
        "terms": meta["terms"], "postings": meta.get("postings"),
        "build_seconds": meta.get("seconds"), "hdfs_dir": base,
    }, upsert=True)
    t0 = time.time()
    # Documents first: ordinal = position of doc_id in sorted order.
    rows = []
    for line in read_lines(join(base, "job4", "part-*")):
        doc, dl, norm, *rest = line.split("\t")
        rows.append((doc, int(dl), float(norm), rest[0].split() if rest else []))
    rows.sort(key=lambda r: r[0])
    ordinal = {r[0]: i for i, r in enumerate(rows)}
    info = {}
    if corpus_jsonl:
        with open(corpus_jsonl, encoding="utf-8") as f:
            for line in f:
                r = json.loads(line)
                if r["doc_id"] in ordinal:
                    info[r["doc_id"]] = {k: r.get(k) for k in ("title", "url", "topic", "published_at")}
    batch, n_docs = [], 0
    for doc, dl, norm, top in rows:
        d = {"_id": doc, "i": ordinal[doc], "dl": dl, "norm": norm, "top": top}
        d.update(info.get(doc, {}))
        batch.append(d)
        n_docs += 1
        if len(batch) >= BATCH:
            flush(dc, batch)
    flush(dc, batch)
    dc.create_index("i", unique=True)
    t_docs = time.time() - t0

    # Terms: postings stored as two int32 arrays (doc ordinals, tf).
    batch, n_terms, n_postings = [], 0, 0
    for line in read_lines(join(base, "job3", "part-*")):
        term, df, idf, plist = line.split("\t")
        pairs = [(d, int(tf)) for d, _, tf in (x.rpartition(":") for x in plist.split(","))]
        docs_b, tf_b = encode_postings(pairs, ordinal)
        batch.append({"_id": term, "df": int(df), "idf": float(idf), "d": Binary(docs_b), "tf": Binary(tf_b)})
        n_terms += 1
        n_postings += len(pairs)
        if len(batch) >= BATCH:
            flush(tc, batch)
    flush(tc, batch)
    t_terms = time.time() - t0 - t_docs
    if n_terms != meta["terms"] or n_docs != meta["N"]:
        sys.exit(f"count mismatch: terms {n_terms}/{meta['terms']}, docs {n_docs}/{meta['N']}")
    n_unaccent = build_unaccent(db, corpus, version)
    secs = round(time.time() - t0, 2)
    ready_fields = {
        "status": "ready", "loaded_at": dt.datetime.now(dt.timezone.utc), "load_seconds": secs,
        "load_docs_seconds": round(t_docs, 2), "load_terms_seconds": round(t_terms, 2),
        "terms_collection": tc.name, "docs_collection": dc.name,
        "unaccent_collection": uc_name, "unaccent_keys": n_unaccent,
    }
    if meta.get("postings") is None:
        ready_fields["postings"] = n_postings
    db[VERSIONS].update_one({"_id": vid}, {"$set": ready_fields})
    print(json.dumps({"corpus": corpus, "version": version, "terms": n_terms, "docs": n_docs,
                      "unaccent_keys": n_unaccent, "load_seconds": secs,
                      "collections": [tc.name, dc.name, uc_name]}))


def drop(db, corpus, version):
    cur = db[CURRENT].find_one({"_id": corpus})
    if cur and cur.get("version") == version:
        sys.exit("refusing to drop the live version")
    db[terms_coll(corpus, version)].drop()
    db[docs_coll(corpus, version)].drop()
    db[unaccent_coll(corpus, version)].drop()
    db[VERSIONS].delete_one({"_id": f"{corpus}:{version}"})
    print(f"dropped {corpus}:{version}")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("corpus")
    ap.add_argument("version", nargs="?")
    ap.add_argument("--from-dir", metavar="DIR",
                    help="load from a local run_local.sh output directory instead of HDFS")
    ap.add_argument("--corpus-jsonl", help="normalised corpus, to store title/url/topic/date per doc")
    ap.add_argument("--switch", action="store_true", help="move the current pointer after loading")
    ap.add_argument("--switch-to", metavar="VERSION")
    ap.add_argument("--drop", metavar="VERSION")
    a = ap.parse_args()
    db = get_db()
    if a.switch_to:
        switch(db, a.corpus, a.switch_to)
    elif a.drop:
        drop(db, a.corpus, a.drop)
    else:
        if not a.version:
            ap.error("version is required to load")
        load(db, a.corpus, a.version, a.corpus_jsonl, from_dir=a.from_dir)
        if a.switch:
            switch(db, a.corpus, a.version)


if __name__ == "__main__":
    main()
