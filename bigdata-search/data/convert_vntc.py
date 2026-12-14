#!/usr/bin/env python3
"""Convert VNTC (github.com/duyvuleo/VNTC, 10Topics Ver1.1, MIT licence) to raw JSONL.

Each VNTC file is UTF-16 text: first non-empty line = title, the rest = body.
VNTC has no URL and no publication date, so `url` and `published_at` are null.
  python3 -I data/convert_vntc.py data/raw/vntc data/raw/vntc/vntc_raw.jsonl
"""
import json
import re
import sys
from pathlib import Path

SRC = {"VNE": "vnexpress.net", "TT": "tuoitre.vn", "TN": "thanhnien.vn", "NLD": "nld.com.vn"}
NAME_RE = re.compile(r"^([A-Z]+)_\s*([A-Z]+)_\s*(?:T_\s*)?\((\d+)\)")


def read_text(p):
    raw = p.read_bytes()
    for enc in ("utf-16", "utf-8-sig", "cp1258"):
        try:
            return raw.decode(enc)
        except UnicodeDecodeError:
            continue
    return raw.decode("utf-8", errors="replace")


def main(root, out):
    root, n, bad = Path(root), 0, 0
    with open(out, "w", encoding="utf-8") as f:
        for split in ("Train_Full", "Test_Full"):
            for p in sorted((root / split).rglob("*.txt")):
                topic = p.parent.name.strip()
                m = NAME_RE.match(p.name)
                tid, src, num = (m.group(1), m.group(2), m.group(3)) if m else ("", "", p.stem)
                lines = [l.strip() for l in read_text(p).replace("\r", "").split("\n")]
                lines = [l for l in lines if l]
                if not lines:
                    bad += 1
                title, body = lines[0] if lines else "", " ".join(lines[1:])
                rec = {"doc_id": f"vntc-{split.split('_')[0].lower()}-{tid or 'X'}-{src or 'X'}-{num}",
                       "title": title, "url": None, "topic": topic, "published_at": None,
                       "body": body, "source": SRC.get(src, src or None)}
                f.write(json.dumps(rec, ensure_ascii=False) + "\n")
                n += 1
    print(f"wrote {n} records ({bad} empty files) to {out}")


if __name__ == "__main__":
    main(*sys.argv[1:3])
