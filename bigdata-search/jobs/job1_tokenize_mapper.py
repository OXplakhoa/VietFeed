#!/usr/bin/env python3
"""Job 1 (map-only): clean + tokenize.
in : JSONL {doc_id, title, url, topic, published_at, body}
out: doc_id \t title_terms (space-separated) \t body_terms (space-separated)
Counters (group vfsearch): DOCS = N (non-empty docs), EMPTY_DOCS, BAD_JSON."""
import json
import os
import sys

# -files symlinks each file into the task's working dir; Python would otherwise
# only search the symlink target's directory.
sys.path.insert(0, os.getcwd())

from tokenizer import tokenize

sys.stdin.reconfigure(encoding="utf-8", errors="replace")
sys.stdout.reconfigure(encoding="utf-8")
docs = empty = bad = 0
for line in sys.stdin:
    if not line.strip():
        continue
    try:
        r = json.loads(line)
    except json.JSONDecodeError:
        bad += 1
        continue
    t, b = tokenize(r.get("title")), tokenize(r.get("body"))
    if not t and not b:
        empty += 1
        continue
    docs += 1
    print(f"{r['doc_id']}\t{' '.join(t)}\t{' '.join(b)}")
for name, val in (("DOCS", docs), ("EMPTY_DOCS", empty), ("BAD_JSON", bad)):
    sys.stderr.write(f"reporter:counter:vfsearch,{name},{val}\n")
