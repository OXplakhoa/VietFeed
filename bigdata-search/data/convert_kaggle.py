#!/usr/bin/env python3
"""Convert Kaggle "Vietnamese Online News Dataset" (haitranquangofficial, CC0)
news_dataset.json (a JSON array) to raw JSONL in the common format.

Mapping: doc_id = "kg-<id>", title, url, body = content, source,
topic = category label lower-cased + NFC ("" / "None" -> null),
published_at = crawled_at: the dataset has NO publication date, only crawl time.
  python3 -I data/convert_kaggle.py data/raw/kaggle/news_dataset.json data/raw/kaggle/kaggle_raw.jsonl
"""
import json
import sys
import unicodedata
from collections import Counter


def norm_topic(t):
    t = unicodedata.normalize("NFC", (t or "").strip())
    return None if t in ("", "None", "null") else " ".join(t.lower().split())


def main(src, out):
    data = json.load(open(src, encoding="utf-8"))
    raw_topics, topics = Counter(), Counter()
    with open(out, "w", encoding="utf-8") as f:
        for r in data:
            raw_topics[r.get("topic")] += 1
            t = norm_topic(r.get("topic"))
            topics[t] += 1
            f.write(json.dumps({
                "doc_id": f"kg-{r.get('id')}", "title": r.get("title"), "url": r.get("url"),
                "topic": t, "published_at": r.get("crawled_at") or None,
                "body": r.get("content"), "source": r.get("source")}, ensure_ascii=False) + "\n")
    print(json.dumps({"records": len(data), "distinct_topic_raw": len(raw_topics),
                      "distinct_topic_normalised": len(topics) - (None in topics),
                      "topic_null": topics[None]}, ensure_ascii=False))


if __name__ == "__main__":
    main(*sys.argv[1:3])
