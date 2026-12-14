#!/usr/bin/env python3
"""Job 2 map: one record per term occurrence; title terms weigh TITLE_WEIGHT (3).
in : doc_id \t title_terms \t body_terms
out: term \t doc_id \t weight      (key = term, doc_id: stream.num.map.output.key.fields=2)"""
import os
import sys

TITLE_WEIGHT = int(os.environ.get("VF_TITLE_WEIGHT", "3"))
sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
out = sys.stdout.write
for line in sys.stdin:
    parts = line.rstrip("\n").split("\t")
    if len(parts) != 3:
        continue
    doc, title, body = parts
    for t in title.split():
        out(f"{t}\t{doc}\t{TITLE_WEIGHT}\n")
    for t in body.split():
        out(f"{t}\t{doc}\t1\n")
