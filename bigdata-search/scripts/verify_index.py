#!/usr/bin/env python3
"""Compare a fetched index (scripts/fetch_index.sh) with the pure-Python reference.
  python3 scripts/verify_index.py <corpus.jsonl> <local_index_dir>"""
import json
import os
import sys

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "tests"))
from reference import build, verify  # noqa: E402

corpus, d = sys.argv[1], sys.argv[2]
ref = build(corpus)
errs = verify(corpus, d, ref)
meta = json.load(open(os.path.join(d, "meta.json")))
checks = {"N": (meta["N"], ref["N"]), "terms": (meta["terms"], len(ref["index"])),
          "avgdl": (round(meta["avgdl"], 6), round(ref["avgdl"], 6))}
for k, (got, exp) in checks.items():
    if got != exp:
        errs.append(f"meta {k}: got {got}, expected {exp}")
print(json.dumps({"checks": checks, "mismatches": len(errs)}, ensure_ascii=False))
for e in errs[:20]:
    print(" ", e)
sys.exit(1 if errs else 0)
