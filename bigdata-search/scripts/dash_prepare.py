#!/usr/bin/env python3
"""Pre-compute dashboard data for one corpus (so the dashboard never scans 578 MB):
counts per topic and per day/month, length histograms, top keywords per topic
(from Job 4 `top_terms` of an index version on HDFS).

  python3 -I scripts/dash_prepare.py <corpus> <index_version>
Writes metrics/dashboard_<corpus>.json.
"""
import json
import os
import subprocess
import sys
from collections import Counter, defaultdict

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
corpus, version = sys.argv[1], sys.argv[2]
src = os.path.join(ROOT, "data", "work", corpus, f"{corpus}.jsonl")


def nsyl(s):
    return sum(1 for t in (s or "").split() if any(c.isalpha() for c in t))


topic_of, topics, days, months = {}, Counter(), Counter(), Counter()
lens, title_lens = [], []
with open(src, encoding="utf-8") as f:
    for line in f:
        r = json.loads(line)
        t = r.get("topic") or "(không nhãn)"
        topic_of[r["doc_id"]] = t
        topics[t] += 1
        if r.get("published_at"):
            days[r["published_at"][:10]] += 1
            months[r["published_at"][:7]] += 1
        title_lens.append(nsyl(r["title"]))
        lens.append(title_lens[-1] + nsyl(r.get("body")))


def hist(values, width, cap):
    h = Counter(min(v // width, cap // width) * width for v in values)
    return [{"from": k, "to": (k + width) if k < cap else None, "count": h[k]} for k in sorted(h)]


width = 5 if max(lens) < 300 else 100
cap = 150 if width == 5 else 3000

kw = defaultdict(Counter)
proc = subprocess.Popen(["docker", "exec", "vfsearch-namenode", "bash", "-c",
                         f"hdfs dfs -cat /vf/{corpus}/index/{version}/job4/part-*"], stdout=subprocess.PIPE)
for raw in proc.stdout:
    doc, _dl, _norm, *rest = raw.decode("utf-8").rstrip("\n").split("\t")
    if rest and doc in topic_of:
        kw[topic_of[doc]].update(rest[0].split())
proc.wait()
top_topics = [t for t, _ in topics.most_common(12) if t != "(không nhãn)"][:10]
keywords = {t: [{"term": w.replace("_", " "), "docs": c} for w, c in kw[t].most_common(15)] for t in top_topics}

out = {"corpus": corpus, "index_version": version, "documents": len(lens),
       "topics": [{"topic": t, "count": c} for t, c in topics.most_common(25)],
       "topics_total": len(topics),
       "by_month": [{"month": m, "count": c} for m, c in sorted(months.items())],
       "by_day": [{"day": d, "count": c} for d, c in sorted(days.items())],
       "doc_length_hist": hist(lens, width, cap), "title_length_hist": hist(title_lens, 2, 40),
       "keywords_by_topic": keywords}
json.dump(out, open(os.path.join(ROOT, "metrics", f"dashboard_{corpus}.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print(f"{corpus}: {len(lens)} docs, {len(topics)} topics, keywords for {len(keywords)} topics")
