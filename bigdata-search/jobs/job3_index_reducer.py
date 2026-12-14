#!/usr/bin/env python3
"""Job 3 reduce: inverted index + IDF. Mapper is identity (cat).
in : term \t doc_id \t tf          (grouped by term)
out: term \t df \t idf \t doc:tf,doc:tf,...
idf = ln(N / df), N from env VF_N. Syllable pairs with df = 1 are dropped.
Postings of a term are spooled to a temp file once they pass 8 MB, so a very
common term never has to sit entirely in memory."""
import math
import os
import sys

import tempfile

# -files symlinks each file into the task's working dir; Python would otherwise
# only search the symlink target's directory.
sys.path.insert(0, os.getcwd())

from tokenizer import is_pair

N = int(os.environ["VF_N"])
sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
terms = dropped = postings = 0


def flush(term, df, spool):
    global terms, dropped, postings
    if term is None:
        return
    if df == 1 and is_pair(term):
        dropped += 1
        return
    terms += 1
    postings += df
    spool.seek(0)
    sys.stdout.write(f"{term}\t{df}\t{math.log(N / df):.6f}\t")
    for chunk in iter(lambda: spool.read(1 << 16), ""):
        sys.stdout.write(chunk)
    sys.stdout.write("\n")


cur, df, spool = None, 0, None
for line in sys.stdin:
    term, doc, tf = line.rstrip("\n").split("\t")
    if term != cur:
        if cur is not None:
            flush(cur, df, spool)
            spool.close()
        cur, df = term, 0
        spool = tempfile.SpooledTemporaryFile(max_size=8 << 20, mode="w+", encoding="utf-8")
    spool.write(("," if df else "") + f"{doc}:{tf}")
    df += 1
if cur is not None:
    flush(cur, df, spool)
    spool.close()
for name, val in (("TERMS", terms), ("DROPPED_PAIRS_DF1", dropped), ("POSTINGS", postings)):
    sys.stderr.write(f"reporter:counter:vfsearch,{name},{val}\n")
