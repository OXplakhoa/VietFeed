#!/usr/bin/env python3
"""Normalise a raw corpus to the common JSONL format and report data quality.

Common format (one JSON object per line):
    doc_id, title, url, topic, published_at, body

Input: JSONL with at least those keys (extra keys such as `created_at` are used
for consistency checks, then dropped). Standard library only.

Quality checks, reported as numbers (the four types the course names):
  * missing      - per-field empty/null counts; records without a title are dropped
  * duplicate    - by normalised URL, then by normalised title; first occurrence kept
  * outlier      - length (syllables of title+body) outside Tukey fences; records with
                   fewer than MIN_SYLLABLES syllables in total are dropped as "empty"
  * inconsistent - unparsable dates, dates in the future or before 1990, published_at
                   later than created_at; such dates are set to null, record kept

Usage:
  python3 data/normalize.py --corpus vietfeed --input data/raw/vietfeed/vietfeed_export.jsonl \
      --out-dir data/work/vietfeed [--sample-out sample/vietfeed_sample_1000.jsonl]
"""
import argparse
import datetime as dt
import html
import json
import random
import re
import statistics
import sys
import unicodedata
from collections import Counter
from pathlib import Path
from urllib.parse import urlsplit, urlunsplit

FIELDS = ["doc_id", "title", "url", "topic", "published_at", "body"]
MIN_SYLLABLES = 5
MIN_YEAR = 1990
TAG_RE = re.compile(r"<[^>]+>")
WS_RE = re.compile(r"\s+")
PUNCT_RE = re.compile(r"[^\w\s]", re.UNICODE)


def clean_text(s):
    if s is None:
        return ""
    s = str(s)
    s = TAG_RE.sub(" ", html.unescape(html.unescape(s)))
    s = unicodedata.normalize("NFC", s)
    return WS_RE.sub(" ", s).strip()


CJK_CHAR_RE = re.compile(r"[\u3040-\u30ff\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff\uff66-\uff9f]")


def syllables(s):
    """Whitespace tokens that contain at least one letter; Japanese/Chinese text has
    no spaces, so each kana/kanji character counts as one unit instead."""
    out = []
    for t in s.split():
        cjk = CJK_CHAR_RE.findall(t)
        if cjk:
            out.extend(cjk)
            rest = CJK_CHAR_RE.sub("", t)
            if any(ch.isalpha() for ch in rest):
                out.append(rest)
        elif any(ch.isalpha() for ch in t):
            out.append(t)
    return out


def norm_url(u):
    if not u:
        return ""
    p = urlsplit(u.strip())
    path = p.path.rstrip("/")
    return urlunsplit((p.scheme.lower(), p.netloc.lower().removeprefix("www."), path, "", ""))


def norm_title(t):
    t = unicodedata.normalize("NFC", t).lower()
    return WS_RE.sub(" ", PUNCT_RE.sub(" ", t)).strip()


def parse_date(v):
    if v in (None, ""):
        return None, "missing"
    s = str(v).strip()
    try:
        d = dt.datetime.fromisoformat(s.replace("Z", "+00:00"))
    except ValueError:
        for fmt in ("%Y-%m-%d %H:%M:%S", "%d/%m/%Y %H:%M", "%d/%m/%Y", "%Y-%m-%d"):
            try:
                d = dt.datetime.strptime(s, fmt)
                break
            except ValueError:
                continue
        else:
            return None, "unparsable"
    if d.tzinfo is None:
        d = d.replace(tzinfo=dt.timezone.utc)
    return d.astimezone(dt.timezone.utc), "ok"


def describe(values):
    if not values:
        return {}
    v = sorted(values)
    q = statistics.quantiles(v, n=100, method="inclusive")
    return {"n": len(v), "min": v[0], "p5": q[4], "p25": q[24], "median": statistics.median(v),
            "mean": round(statistics.fmean(v), 2), "p75": q[74], "p95": q[94], "max": v[-1],
            "stdev": round(statistics.pstdev(v), 2)}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--corpus", required=True)
    ap.add_argument("--input", required=True)
    ap.add_argument("--out-dir", required=True)
    ap.add_argument("--sample-out")
    ap.add_argument("--sample-size", type=int, default=1000)
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--now", help="reference time for 'future date' check (ISO); default: now")
    a = ap.parse_args()

    now = parse_date(a.now)[0] if a.now else dt.datetime.now(dt.timezone.utc)
    out_dir = Path(a.out_dir)
    out_dir.mkdir(parents=True, exist_ok=True)

    q = {"input_records": 0, "bad_json": 0,
         "missing": Counter(), "dropped_no_title": 0,
         "dup_url": 0, "dup_title": 0,
         "date_missing": 0, "date_unparsable": 0, "date_future": 0, "date_before_min": 0,
         "date_after_created": 0, "dropped_too_short": 0}
    seen_url, seen_title = set(), set()
    kept = []

    with open(a.input, encoding="utf-8") as f:
        for line in f:
            if not line.strip():
                continue
            q["input_records"] += 1
            try:
                r = json.loads(line)
            except json.JSONDecodeError:
                q["bad_json"] += 1
                continue
            rec = {k: r.get(k) for k in FIELDS}
            rec["title"] = clean_text(rec["title"])
            rec["body"] = clean_text(rec["body"])
            rec["topic"] = clean_text(rec["topic"]) or None
            rec["url"] = (rec["url"] or "").strip() or None
            for k in FIELDS:
                if rec[k] in (None, ""):
                    q["missing"][k] += 1
            if not rec["title"]:
                q["dropped_no_title"] += 1
                continue

            nu = norm_url(rec["url"])
            if nu and nu in seen_url:
                q["dup_url"] += 1
                continue
            nt = norm_title(rec["title"])
            if nt in seen_title:
                q["dup_title"] += 1
                continue

            d, status = parse_date(rec["published_at"])
            if status == "missing":
                q["date_missing"] += 1
            elif status == "unparsable":
                q["date_unparsable"] += 1
            elif d > now:
                q["date_future"] += 1
                d = None
            elif d.year < MIN_YEAR:
                q["date_before_min"] += 1
                d = None
            if d is not None and r.get("created_at"):
                c, cs = parse_date(r["created_at"])
                if cs == "ok" and d > c + dt.timedelta(days=1):
                    q["date_after_created"] += 1
            rec["published_at"] = d.strftime("%Y-%m-%dT%H:%M:%SZ") if d else None

            n_syl = len(syllables(rec["title"])) + len(syllables(rec["body"]))
            if n_syl < MIN_SYLLABLES:
                q["dropped_too_short"] += 1
                continue
            if nu:
                seen_url.add(nu)
            seen_title.add(nt)
            rec["doc_id"] = str(rec["doc_id"]) if rec["doc_id"] not in (None, "") else f"{a.corpus}-{q['input_records']}"
            kept.append(rec)

    # Length outliers (Tukey fences on syllables of title+body), flagged not dropped.
    lens = [len(syllables(r["title"])) + len(syllables(r["body"])) for r in kept]
    q1, _, q3 = statistics.quantiles(lens, n=4, method="inclusive")
    lo, hi = q1 - 1.5 * (q3 - q1), q3 + 1.5 * (q3 - q1)
    q["outlier_fences_syllables"] = [round(lo, 2), round(hi, 2)]
    q["outlier_short"] = sum(1 for x in lens if x < lo)
    q["outlier_long"] = sum(1 for x in lens if x > hi)
    q["output_records"] = len(kept)
    q["missing"] = dict(q["missing"])

    clean_path = out_dir / f"{a.corpus}.jsonl"
    with open(clean_path, "w", encoding="utf-8") as f:
        for r in kept:
            f.write(json.dumps(r, ensure_ascii=False) + "\n")

    # Descriptive statistics on the cleaned corpus.
    vocab = Counter()
    for r in kept:
        vocab.update(t.lower() for t in syllables(r["title"] + " " + r["body"]))
    dates = [r["published_at"] for r in kept if r["published_at"]]
    stats = {
        "corpus": a.corpus, "documents": len(kept),
        "topics": dict(Counter(r["topic"] or "(none)" for r in kept).most_common()),
        "by_month": dict(sorted(Counter(d[:7] for d in dates).items())),
        "date_min": min(dates) if dates else None, "date_max": max(dates) if dates else None,
        "title_syllables": describe([len(syllables(r["title"])) for r in kept]),
        "body_syllables": describe([len(syllables(r["body"])) for r in kept]),
        "doc_syllables": describe(lens),
        "body_chars": describe([len(r["body"]) for r in kept]),
        "total_syllable_tokens": sum(vocab.values()),
        "vocabulary_syllables": len(vocab),
        "top_syllables": vocab.most_common(30),
        "bytes_clean_jsonl": clean_path.stat().st_size,
    }
    report = {"quality": q, "stats": stats, "generated_at": now.isoformat()}
    (out_dir / f"{a.corpus}.report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")

    if a.sample_out:
        rng = random.Random(a.seed)
        sample = rng.sample(kept, min(a.sample_size, len(kept)))
        Path(a.sample_out).parent.mkdir(parents=True, exist_ok=True)
        with open(a.sample_out, "w", encoding="utf-8") as f:
            for r in sample:
                f.write(json.dumps(r, ensure_ascii=False) + "\n")

    json.dump({"quality": q, "documents": len(kept)}, sys.stdout, ensure_ascii=False, indent=1)
    print()


if __name__ == "__main__":
    main()
