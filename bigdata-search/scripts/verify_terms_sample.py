#!/usr/bin/env python3
"""Spot-check an index built on a corpus too large for tests/reference.py:
for a random sample of terms, recompute df and every posting's tf straight from the
normalised corpus (streaming, low memory) and compare with Job 3 on HDFS.
Also checks that Job 2 never emits the same (term, doc) twice for those terms.

  python3 -I scripts/verify_terms_sample.py <corpus> <version> [--terms 2000] [--seed 7]
"""
import argparse
import json
import os
import random
import subprocess
import sys
from collections import Counter, defaultdict

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
sys.path.insert(0, os.path.join(ROOT, "jobs"))
from tokenizer import tokenize  # noqa: E402


def hdfs_lines(path):
    p = subprocess.Popen(["docker", "exec", "vfsearch-namenode", "bash", "-c", f"hdfs dfs -cat {path}"], stdout=subprocess.PIPE)
    for raw in p.stdout:
        yield raw.decode("utf-8").rstrip("\n")
    p.wait()


ap = argparse.ArgumentParser()
ap.add_argument("corpus")
ap.add_argument("version")
ap.add_argument("--terms", type=int, default=2000)
ap.add_argument("--seed", type=int, default=7)
a = ap.parse_args()
base = f"/vf/{a.corpus}/index/{a.version}"

# Reservoir-sample terms from Job 3, keep their df + postings.
rng = random.Random(a.seed)
sample, seen = [], 0
for line in hdfs_lines(f"{base}/job3/part-*"):
    seen += 1
    if len(sample) < a.terms:
        sample.append(line)
    elif rng.random() < a.terms / seen:
        sample[rng.randrange(a.terms)] = line
got = {}
for line in sample:
    t, df, _idf, plist = line.split("\t")
    got[t] = (int(df), {d: int(tf) for d, _, tf in (x.rpartition(":") for x in plist.split(","))})
terms = set(got)

# Recompute from the corpus.
exp = defaultdict(dict)
with open(os.path.join(ROOT, "data", "work", a.corpus, f"{a.corpus}.jsonl"), encoding="utf-8") as f:
    for line in f:
        r = json.loads(line)
        c = Counter()
        for t in tokenize(r.get("title")):
            if t in terms:
                c[t] += 3
        for t in tokenize(r.get("body")):
            if t in terms:
                c[t] += 1
        for t, tf in c.items():
            exp[t][r["doc_id"]] = tf

# Duplicate (term, doc) lines in Job 2 for the sampled terms.
dups, pairs = 0, Counter()
for line in hdfs_lines(f"{base}/job2/part-*"):
    t, d, _ = line.split("\t")
    if t in terms:
        pairs[(t, d)] += 1
dups = sum(1 for v in pairs.values() if v > 1)

bad = [t for t in terms if got[t][0] != len(exp[t]) or got[t][1] != exp[t]]
res = {"corpus": a.corpus, "version": a.version, "terms_in_index": seen, "terms_checked": len(terms),
       "postings_checked": sum(len(exp[t]) for t in terms), "terms_mismatched": len(bad),
       "job2_duplicate_pairs": dups, "examples": [(t, got[t][0], len(exp[t])) for t in bad[:5]]}
print(json.dumps(res, ensure_ascii=False))
sys.exit(1 if bad or dups else 0)
