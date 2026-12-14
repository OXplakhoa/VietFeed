#!/usr/bin/env python3
"""Read-only export of VietFeed articles from MongoDB to JSONL (no docker/mongosh).

Applies the same filter and output schema as data/export_vietfeed.js:
  - active sources (`is_active: true`) and active categories (`is_active: true`)
  - fields: doc_id, title, url, topic, source, published_at, created_at, body

Reads the database named by EXPORT_DB (or MONGO_DB when EXPORT_DB is unset),
projects only the fields it needs, and never writes to MongoDB.

Usage:
  python3 -I data/export_vietfeed.py [out.jsonl]
Default output: data/raw/vietfeed/vietfeed_export.jsonl
"""
import datetime as dt
import json
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DEFAULT_OUT = os.path.join(ROOT, "data", "raw", "vietfeed", "vietfeed_export.jsonl")


def _format_iso(val):
    if val is None:
        return None
    if isinstance(val, dt.datetime):
        if val.tzinfo is None:
            val = val.replace(tzinfo=dt.timezone.utc)
        else:
            val = val.astimezone(dt.timezone.utc)
        return val.isoformat(timespec="milliseconds").replace("+00:00", "Z")
    if isinstance(val, dt.date):
        d = dt.datetime(val.year, val.month, val.day, tzinfo=dt.timezone.utc)
        return d.isoformat(timespec="milliseconds").replace("+00:00", "Z")
    return val


def _active_map(docs):
    return {
        str(d["_id"]): (d.get("slug") or d.get("name"))
        for d in docs
        if d.get("is_active") is True
    }


def _iter_rows(srcs, cats, articles):
    for a in articles:
        sid = a.get("source_id")
        cid = a.get("category_id")
        if sid is None or cid is None:
            continue
        sid_key = str(sid)
        cid_key = str(cid)
        if sid_key not in srcs or cid_key not in cats:
            continue
        yield {
            "doc_id": str(a["_id"]),
            "title": a.get("title"),
            "url": a.get("original_url"),
            "topic": cats[cid_key],
            "source": srcs[sid_key],
            "published_at": _format_iso(a.get("published_at")),
            "created_at": _format_iso(a.get("created_at")),
            "body": a.get("description"),
        }


def build_rows(sources, categories, articles):
    """Pure filter + field mapping matching data/export_vietfeed.js."""
    srcs = _active_map(sources)
    cats = _active_map(categories)
    return list(_iter_rows(srcs, cats, articles))


def meta_path_for(out_path):
    if out_path.endswith(".jsonl"):
        return out_path[:-len(".jsonl")] + ".meta.txt"
    return out_path + ".meta.txt"


def _get_export_db():
    service_dir = os.path.join(ROOT, "service")
    if service_dir not in sys.path:
        sys.path.insert(0, service_dir)
    from store import get_db

    return get_db(os.environ.get("EXPORT_DB") or None)


def export_vietfeed(out_path=DEFAULT_OUT):
    db = _get_export_db()
    srcs = _active_map(db.sources.find({"is_active": True}, {"name": 1, "slug": 1, "is_active": 1}))
    cats = _active_map(db.categories.find({"is_active": True}, {"name": 1, "slug": 1, "is_active": 1}))
    total = db.articles.count_documents({})

    parent = os.path.dirname(os.path.abspath(out_path))
    os.makedirs(parent, exist_ok=True)
    tmp_path = out_path + ".tmp"
    meta_path = meta_path_for(out_path)
    meta_tmp = meta_path + ".tmp"

    n = 0
    try:
        with open(tmp_path, "w", encoding="utf-8") as f:
            if srcs and cats:
                cursor = db.articles.find(
                    {"source_id": {"$in": list(srcs)}, "category_id": {"$in": list(cats)}},
                    {
                        "original_url": 1,
                        "source_id": 1,
                        "category_id": 1,
                        "title": 1,
                        "description": 1,
                        "published_at": 1,
                        "created_at": 1,
                    },
                )
                for row in _iter_rows(srcs, cats, cursor):
                    f.write(json.dumps(row, ensure_ascii=False) + "\n")
                    n += 1
        os.replace(tmp_path, out_path)
    except BaseException:
        if os.path.exists(tmp_path):
            try:
                os.unlink(tmp_path)
            except OSError:
                pass
        raise

    meta = {
        "_export_meta": {
            "total_articles": total,
            "exported_active": n,
            "active_sources": len(srcs),
            "active_categories": len(cats),
        }
    }
    meta_line = json.dumps(meta, ensure_ascii=False)
    try:
        with open(meta_tmp, "w", encoding="utf-8") as f:
            f.write(meta_line + "\n")
        os.replace(meta_tmp, meta_path)
    except BaseException:
        if os.path.exists(meta_tmp):
            try:
                os.unlink(meta_tmp)
            except OSError:
                pass
        raise

    print(f"wrote {n} lines to {out_path}")
    print(meta_line)
    return meta["_export_meta"]


def main(argv=None):
    args = sys.argv[1:] if argv is None else argv
    if len(args) > 1 or (args and args[0] in ("-h", "--help")):
        print("usage: python3 -I data/export_vietfeed.py [out.jsonl]", file=sys.stderr)
        sys.exit(0 if args and args[0] in ("-h", "--help") else 2)
    out_path = args[0] if args else DEFAULT_OUT
    export_vietfeed(out_path)


if __name__ == "__main__":
    main()
