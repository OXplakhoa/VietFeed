#!/usr/bin/env python3
"""Job 2 combiner AND reducer: sum weights of identical (term, doc_id) keys.
in/out: term \t doc_id \t tf     (input sorted by term, doc_id)"""
import sys

sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
cur, total = None, 0
for line in sys.stdin:
    term, doc, w = line.rstrip("\n").split("\t")
    key = (term, doc)
    if key != cur:
        if cur is not None:
            sys.stdout.write(f"{cur[0]}\t{cur[1]}\t{total}\n")
        cur, total = key, 0
    total += int(w)
if cur is not None:
    sys.stdout.write(f"{cur[0]}\t{cur[1]}\t{total}\n")
