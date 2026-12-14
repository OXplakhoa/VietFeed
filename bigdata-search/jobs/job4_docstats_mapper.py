#!/usr/bin/env python3
"""Job 4 map: invert the index back to documents.
in : term \t df \t idf \t doc:tf,...
out: doc_id \t term \t tf \t idf"""
import sys

sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
out = sys.stdout.write
for line in sys.stdin:
    term, _df, idf, plist = line.rstrip("\n").split("\t")
    for p in plist.split(","):
        doc, tf = p.rsplit(":", 1)
        out(f"{doc}\t{term}\t{tf}\t{idf}\n")
