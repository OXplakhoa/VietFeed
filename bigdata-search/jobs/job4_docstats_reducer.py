#!/usr/bin/env python3
"""Job 4 reduce: per-document statistics.
in : doc_id \t term \t tf \t idf    (grouped by doc_id)
out: doc_id \t dl \t norm \t top_terms (space-separated, TOP_K = 8)
dl = sum of tf over indexed terms (BM25); norm = sqrt(sum(((1 + ln tf) * idf)^2))
(cosine); top_terms = the 8 terms with highest (1 + ln tf) * idf, ties by term.
Counters: DOCS, DL_SUM -> avgdl = DL_SUM / DOCS."""
import heapq
import math
import sys

TOP_K = 8
sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
docs = dl_sum = 0


def flush(doc, dl, sq, weights):
    global docs, dl_sum
    docs += 1
    dl_sum += dl
    top = heapq.nsmallest(TOP_K, weights, key=lambda x: (-x[0], x[1]))
    sys.stdout.write(f"{doc}\t{dl}\t{math.sqrt(sq):.6f}\t{' '.join(t for _, t in top)}\n")


cur, dl, sq, weights = None, 0, 0.0, []
for line in sys.stdin:
    doc, term, tf, idf = line.rstrip("\n").split("\t")
    if doc != cur:
        if cur is not None:
            flush(cur, dl, sq, weights)
        cur, dl, sq, weights = doc, 0, 0.0, []
    tf = int(tf)
    w = (1 + math.log(tf)) * float(idf)
    dl += tf
    sq += w * w
    weights.append((w, term))
if cur is not None:
    flush(cur, dl, sq, weights)
for name, val in (("DOCS", docs), ("DL_SUM", dl_sum)):
    sys.stderr.write(f"reporter:counter:vfsearch,{name},{val}\n")
