#!/usr/bin/env python3
"""Pure-Python reference of the 4-job chain (no MapReduce), for correctness checks.

  python3 tests/reference.py <corpus.jsonl>          -> prints summary
  verify(corpus_jsonl, job_dir) compares with job outputs:
      job_dir/job2/part-*  term \t doc \t tf
      job_dir/job3/part-*  term \t df \t idf \t postings
      job_dir/job4/part-*  doc \t dl \t norm \t top_terms
"""
import glob
import json
import math
import os
import sys
from collections import Counter, defaultdict

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "jobs"))
from tokenizer import is_pair, tokenize  # noqa: E402

TITLE_WEIGHT, TOP_K = 3, 8


def build(corpus_jsonl):
    tf = {}                                   # doc -> Counter(term -> tf)
    with open(corpus_jsonl, encoding="utf-8") as f:
        for line in f:
            if not line.strip():
                continue
            r = json.loads(line)
            t, b = tokenize(r.get("title")), tokenize(r.get("body"))
            if not t and not b:
                continue
            c = Counter()
            for term in t:
                c[term] += TITLE_WEIGHT
            for term in b:
                c[term] += 1
            tf[r["doc_id"]] = c
    n = len(tf)
    df = Counter()
    for c in tf.values():
        df.update(c.keys())
    index = {term: (d, round(math.log(n / d), 6)) for term, d in df.items() if not (d == 1 and is_pair(term))}
    docs = {}
    for doc, c in tf.items():
        dl, sq, weights = 0, 0.0, []
        for term, f in c.items():
            if term not in index:
                continue
            w = (1 + math.log(f)) * index[term][1]
            dl += f
            sq += w * w
            weights.append((w, term))
        weights.sort(key=lambda x: (-x[0], x[1]))
        docs[doc] = (dl, math.sqrt(sq), [t for _, t in weights[:TOP_K]])
    return {"N": n, "tf": tf, "index": index, "docs": docs,
            "avgdl": sum(d[0] for d in docs.values()) / n if n else 0.0}


def _lines(pattern):
    for p in sorted(glob.glob(pattern)):
        with open(p, encoding="utf-8") as f:
            for line in f:
                if line.strip():
                    yield line.rstrip("\n").split("\t")


def verify(corpus_jsonl, job_dir, ref=None):
    """Return a list of mismatch descriptions (empty list = all match)."""
    ref = ref or build(corpus_jsonl)
    errs = []
    # Job 2: tf for every (term, doc)
    got_tf = defaultdict(dict)
    n_tf = 0
    for term, doc, f in _lines(os.path.join(job_dir, "job2", "part-*")):
        got_tf[doc][term] = int(f)
        n_tf += 1
    exp_tf = sum(len(c) for c in ref["tf"].values())
    if n_tf != exp_tf:
        errs.append(f"job2: {n_tf} (term,doc) pairs, expected {exp_tf}")
    for doc, c in ref["tf"].items():
        if dict(c) != got_tf.get(doc, {}):
            errs.append(f"job2: tf mismatch for doc {doc}")
            if len(errs) > 20:
                return errs
    # Job 3: df, idf, postings
    got_idx = {}
    for term, d, idf, plist in _lines(os.path.join(job_dir, "job3", "part-*")):
        post = dict(p.rsplit(":", 1) for p in plist.split(","))
        got_idx[term] = (int(d), float(idf), {k: int(v) for k, v in post.items()})
    if set(got_idx) != set(ref["index"]):
        errs.append(f"job3: term sets differ: {len(set(got_idx) - set(ref['index']))} extra, "
                    f"{len(set(ref['index']) - set(got_idx))} missing")
    for term, (d, idf) in ref["index"].items():
        g = got_idx.get(term)
        if g is None:
            continue
        if g[0] != d or abs(g[1] - idf) > 1e-6 or len(g[2]) != d:
            errs.append(f"job3: {term}: got df={g[0]} idf={g[1]} n_post={len(g[2])}, expected df={d} idf={idf}")
        elif any(ref["tf"][doc][term] != f for doc, f in g[2].items()):
            errs.append(f"job3: {term}: posting tf mismatch")
        if len(errs) > 20:
            return errs
    # Job 4: dl, norm, top terms
    got_docs = {doc: (int(dl), float(norm), top.split()) for doc, dl, norm, *rest in _lines(os.path.join(job_dir, "job4", "part-*"))
                for top in [rest[0] if rest else ""]}
    if set(got_docs) != set(ref["docs"]):
        errs.append(f"job4: doc sets differ ({len(got_docs)} vs {len(ref['docs'])})")
    for doc, (dl, norm, top) in ref["docs"].items():
        g = got_docs.get(doc)
        if g and (g[0] != dl or abs(g[1] - norm) > 1e-4 * max(1.0, norm) or g[2] != top):
            errs.append(f"job4: {doc}: got {g}, expected {(dl, round(norm, 6), top)}")
        if len(errs) > 20:
            return errs
    return errs


if __name__ == "__main__":
    r = build(sys.argv[1])
    pairs = sum(1 for t in r["index"] if is_pair(t))
    print(json.dumps({"N": r["N"], "terms": len(r["index"]), "pair_terms": pairs,
                      "postings": sum(d for d, _ in r["index"].values()), "avgdl": round(r["avgdl"], 4)}))
