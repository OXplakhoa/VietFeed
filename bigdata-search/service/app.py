"""vietfeed-search HTTP API (FastAPI).

  GET /search?q=&ranker=tfidf|bm25&k=10&corpus=vietfeed&fresh=false&half_life=7
  GET /related/{doc_id}?k=5&corpus=vietfeed
  GET /health
  GET /stats?corpus=vietfeed

The service follows the `search_current` pointer in MongoDB. A background thread
checks it every SEARCH_POINTER_POLL seconds; when it moves, the new version's
per-document stats are loaded first and then swapped in atomically, so requests
never see a half-loaded version (no downtime while switching).

Run: .venv/bin/uvicorn service.app:app --host 127.0.0.1 --port 8090
Env: MONGO_URI or MONGO_HOST/PORT/DB/USER/PASSWORD, SEARCH_CORPORA (default
"vietfeed"), SEARCH_DEFAULT_CORPUS, SEARCH_POINTER_POLL (s, default 2).
"""
import datetime as dt
import math
import os
import sys
import threading
import time
from dataclasses import dataclass, field
from typing import Optional

from fastapi import FastAPI, HTTPException, Query

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, "..", "jobs"))
from collections import Counter  # noqa: E402

import numpy as np  # noqa: E402
from ranking import decode_postings, freshness_factor, score_bm25, score_tfidf, top_k  # noqa: E402
from store import CURRENT, VERSIONS, docs_coll, get_db, terms_coll, unaccent_coll  # noqa: E402
from tokenizer import tokenize  # noqa: E402
from unaccent import expand_query  # noqa: E402

CORPORA = [c.strip() for c in os.environ.get("SEARCH_CORPORA", "vietfeed").split(",") if c.strip()]
DEFAULT = os.environ.get("SEARCH_DEFAULT_CORPUS", CORPORA[0])
POLL = float(os.environ.get("SEARCH_POINTER_POLL", "2"))
MAX_K = 100


@dataclass
class IndexState:
    corpus: str
    version: str
    n: int
    avgdl: float
    terms: int
    terms_coll: str
    docs_coll: str
    unaccent_coll: str
    ids: list = field(repr=False)        # ordinal -> doc_id
    ordinal: dict = field(repr=False)    # doc_id -> ordinal
    dls: np.ndarray = field(repr=False)
    norms: np.ndarray = field(repr=False)
    tops: list = field(repr=False)
    pub: np.ndarray = field(repr=False)
    newest: Optional[float] = None
    loaded_at: float = 0.0


db = get_db()
_states: dict = {}
_lock = threading.Lock()


def _parse_pub(val):
    """Parse ISO-8601 published_at to UTC epoch seconds, or NaN if missing/bad."""
    if not val:
        return math.nan
    if isinstance(val, dt.datetime):
        d = val
    elif isinstance(val, str):
        s = val.strip()
        if s.endswith(("Z", "z")):
            s = s[:-1] + "+00:00"
        try:
            d = dt.datetime.fromisoformat(s)
        except ValueError:
            return math.nan
    else:
        return math.nan
    if d.tzinfo is None:
        d = d.replace(tzinfo=dt.timezone.utc)
    return d.timestamp()


def _load_state(corpus, version):
    v = db[VERSIONS].find_one({"_id": f"{corpus}:{version}"})
    if not v or v.get("status") != "ready":
        raise RuntimeError(f"version {corpus}:{version} not ready")
    ids, dls, norms, tops, pubs = [], [], [], [], []
    for d in db[docs_coll(corpus, version)].find(
        {}, {"i": 1, "dl": 1, "norm": 1, "top": 1, "published_at": 1}
    ).sort("i", 1):
        if d["i"] != len(ids):
            raise RuntimeError(f"{corpus}:{version}: document ordinals are not contiguous")
        ids.append(d["_id"]); dls.append(d["dl"]); norms.append(d["norm"]); tops.append(d.get("top", []))
        pubs.append(_parse_pub(d.get("published_at")))
    if len(ids) != v["N"]:
        raise RuntimeError(f"{corpus}:{version}: {len(ids)} docs, expected {v['N']}")
    pub = np.asarray(pubs, dtype=float)
    valid = pub[~np.isnan(pub)]
    newest = float(valid.max()) if valid.size else None
    return IndexState(corpus, version, v["N"], v["avgdl"], v["terms"], terms_coll(corpus, version),
                      docs_coll(corpus, version), unaccent_coll(corpus, version),
                      ids, {d: i for i, d in enumerate(ids)},
                      np.asarray(dls, dtype=float), np.asarray(norms, dtype=float), tops,
                      pub, newest, time.time())


def refresh(corpus):
    cur = db[CURRENT].find_one({"_id": corpus})
    if not cur:
        return
    st = _states.get(corpus)
    if st is None or st.version != cur["version"]:
        new = _load_state(corpus, cur["version"])   # load fully before swapping
        with _lock:
            _states[corpus] = new


def _poller():
    while True:
        for c in CORPORA:
            try:
                refresh(c)
            except Exception as e:  # keep serving the old version
                print(f"[pointer] {c}: {e}", file=sys.stderr)
        time.sleep(POLL)


app = FastAPI(title="vietfeed-search", version="1.0")


@app.on_event("startup")
def _startup():
    for c in CORPORA:
        try:
            refresh(c)
        except Exception as e:
            print(f"[startup] {c}: {e}", file=sys.stderr)
    threading.Thread(target=_poller, daemon=True).start()


def _state(corpus):
    if corpus not in CORPORA:
        raise HTTPException(404, f"unknown corpus {corpus!r}; available: {CORPORA}")
    st = _states.get(corpus)
    if st is None:
        raise HTTPException(503, f"no index loaded for {corpus!r}")
    return st


def _fetch_terms(st, qtf):
    out = {}
    for t in db[st.terms_coll].find({"_id": {"$in": list(qtf)}}):
        out[t["_id"]] = (t["df"], t["idf"], *decode_postings(t["d"], t["tf"]))
    return out


def _rank(st, qtf, ranker, k, exclude=(), boost=None):
    terms = _fetch_terms(st, qtf)
    if ranker == "tfidf":
        scores, matched = score_tfidf(qtf, terms, st.norms)
    else:
        scores, matched = score_bm25(qtf, terms, st.dls, st.avgdl)
    if boost is not None:
        scores = scores * boost
    ranked = [(st.ids[i], s) for i, s in top_k(scores, matched, k, exclude)]
    return ranked, int(matched.sum()), sorted(terms)


def _lookup_unaccent(st, keys):
    if not keys:
        return {}
    return {d["_id"]: d.get("v", []) for d in db[st.unaccent_coll].find({"_id": {"$in": keys}}, {"v": 1})}


def _with_meta(st, ranked):
    ids = [d for d, _ in ranked]
    meta = {d["_id"]: d for d in db[st.docs_coll].find({"_id": {"$in": ids}},
                                                       {"title": 1, "url": 1, "topic": 1, "published_at": 1})}
    return [{"doc_id": d, "score": round(s, 6), **{k: meta.get(d, {}).get(k) for k in ("title", "url", "topic", "published_at")}}
            for d, s in ranked]


@app.get("/search")
def search(q: str = Query(..., min_length=1, max_length=500),
           ranker: str = Query("bm25", pattern="^(tfidf|bm25)$"),
           k: int = Query(10, ge=1, le=MAX_K), corpus: str = DEFAULT,
           fresh: bool = False,
           half_life: float = Query(7.0, gt=0, le=3650)):
    t0 = time.perf_counter()
    st = _state(corpus)
    qtf = Counter(tokenize(q))
    if qtf:
        wqtf = expand_query(qtf, lambda keys: _lookup_unaccent(st, keys))
        expanded = wqtf != {t: (c, 1.0) for t, c in qtf.items()}
        expanded_terms = {t: round(w, 3) for t, (_, w) in wqtf.items()} if expanded else {}
        # Reference time is the newest article in the index (not wall-clock now)
        # so rankings stay deterministic for a given index version.
        boost = freshness_factor(st.pub, st.newest, half_life) if (fresh and st.newest is not None) else None
        ranked, matched, used = _rank(st, wqtf, ranker, k, boost=boost)
    else:
        expanded_terms = {}
        ranked, matched, used = [], 0, []
    results = _with_meta(st, ranked)
    return {"query": q, "ranker": ranker, "corpus": corpus, "version": st.version,
            "fresh": fresh, "half_life": half_life if fresh else None,
            "query_terms": list(qtf), "matched_terms": used, "expanded_terms": expanded_terms,
            "total_matches": matched, "results": results,
            "took_ms": round((time.perf_counter() - t0) * 1000, 2)}


@app.get("/related/{doc_id}")
def related(doc_id: str, k: int = Query(5, ge=1, le=MAX_K), corpus: str = DEFAULT):
    t0 = time.perf_counter()
    st = _state(corpus)
    i = st.ordinal.get(doc_id)
    if i is None:
        raise HTTPException(404, f"doc {doc_id!r} not in index {st.version}")
    qtf = Counter(st.tops[i])
    ranked, matched, _ = _rank(st, qtf, "bm25", k, exclude=(i,))
    return {"doc_id": doc_id, "corpus": corpus, "version": st.version, "query_terms": list(qtf),
            "results": _with_meta(st, ranked), "took_ms": round((time.perf_counter() - t0) * 1000, 2)}


@app.get("/health")
def health():
    try:
        db.command("ping")
        mongo = "ok"
    except Exception as e:
        mongo = f"error: {type(e).__name__}"
    loaded = {c: (_states[c].version if c in _states else None) for c in CORPORA}
    ok = mongo == "ok" and all(loaded.values())
    return {"status": "ok" if ok else "degraded", "mongo": mongo, "versions": loaded}


@app.get("/stats")
def stats(corpus: str = DEFAULT):
    st = _state(corpus)
    v = db[VERSIONS].find_one({"_id": f"{corpus}:{st.version}"}, {"_id": 0}) or {}
    versions = [x["version"] for x in db[VERSIONS].find({"corpus": corpus, "status": "ready"}, {"version": 1})]
    return {"corpus": corpus, "version": st.version, "N": st.n, "avgdl": st.avgdl, "terms": st.terms,
            "postings": v.get("postings"), "build_seconds": v.get("build_seconds"),
            "load_seconds": v.get("load_seconds"), "available_versions": sorted(versions)}
