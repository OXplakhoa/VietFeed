"""Ranking formulas: the only copy, used by the API (and through it, by evaluation).

Documents are numbered 0..N-1 (ordinal = position of doc_id in sorted order, set
by the loader). A term's postings are two int32 arrays: doc ordinals, tf.

TF-IDF cosine: w(t, d) = (1 + ln tf) * idf, w(t, q) = (1 + ln qtf) * idf,
               score = sum_t w(t,q) * w(t,d) / (|q| * norm_d)   (norm_d from Job 4)
BM25 (k1 = 1.2, b = 0.75):
               score = sum_t qtf * idf_bm25(t) * tf * (k1 + 1) / (tf + k1 * (1 - b + b * dl / avgdl))
               idf_bm25 = ln(1 + (N - df + 0.5) / (df + 0.5))    (always > 0)
idf for TF-IDF is ln(N / df) as written by Job 3.
Scores are accumulated with numpy over all N documents, so a term in 100k+
documents costs one vectorised pass instead of a Python loop.
"""
import math

import numpy as np

K1, B = 1.2, 0.75


def encode_postings(pairs, ordinal):
    """[(doc_id, tf)] -> (docs bytes, tf bytes), int32 little-endian."""
    docs = np.fromiter((ordinal[d] for d, _ in pairs), dtype="<i4", count=len(pairs))
    tfs = np.fromiter((tf for _, tf in pairs), dtype="<i4", count=len(pairs))
    return docs.tobytes(), tfs.tobytes()


def decode_postings(docs_bytes, tf_bytes):
    return np.frombuffer(docs_bytes, dtype="<i4"), np.frombuffer(tf_bytes, dtype="<i4")


def bm25_idf(n, df):
    return math.log(1.0 + (n - df + 0.5) / (df + 0.5))


def _unpack(val):
    """Accept either an int count (weight 1.0) or a (count, weight) tuple."""
    return val if isinstance(val, tuple) else (val, 1.0)


def score_tfidf(qtf, terms, norms):
    """qtf: {term: count or (count, weight)}; terms: {term: (df, idf, docs, tfs)};
    norms: float array [N]. Returns (scores array [N], matched bool array [N])."""
    n = len(norms)
    scores = np.zeros(n)
    matched = np.zeros(n, dtype=bool)
    qw = {}
    for t, val in qtf.items():
        if t in terms:
            c, w = _unpack(val)
            qw[t] = (1 + math.log(c)) * terms[t][1] * w
    qnorm = math.sqrt(sum(w * w for w in qw.values()))
    for t, wq in qw.items():
        _, idf, docs, tfs = terms[t]
        matched[docs] = True
        if wq:
            scores[docs] += wq * (1 + np.log(tfs)) * idf      # doc ordinals are unique within a term
    if qnorm == 0:
        return scores, matched
    with np.errstate(divide="ignore", invalid="ignore"):
        scores = np.where(norms > 0, scores / (qnorm * norms), 0.0)
    return scores, matched


def score_bm25(qtf, terms, dls, avgdl, k1=K1, b=B):
    """qtf: {term: count or (count, weight)}; terms: {term: (df, idf, docs, tfs)}; dls: float array [N]."""
    n = len(dls)
    scores = np.zeros(n)
    matched = np.zeros(n, dtype=bool)
    for t, val in qtf.items():
        if t not in terms:
            continue
        c, w = _unpack(val)
        df, _, docs, tfs = terms[t]
        tf = tfs.astype(float)
        scores[docs] += (c * w) * bm25_idf(n, df) * tf * (k1 + 1) / (tf + k1 * (1 - b + b * dls[docs] / avgdl))
        matched[docs] = True
    return scores, matched


def freshness_factor(pub, ref, half_life_days, floor=0.5):
    """Multiplicative freshness boost in [floor, 1.0].

    An old (or undated) but very relevant article keeps at least `floor` of its
    score, so relevance still dominates over recency.
    """
    pub = np.asarray(pub, dtype=float)
    age_days = np.maximum(0.0, (ref - pub) / 86400.0)
    decay = floor + (1.0 - floor) * np.power(0.5, age_days / half_life_days)
    return np.where(np.isnan(pub), float(floor), decay)


def top_k(scores, matched, k, exclude=()):
    """Indices of the k best matched documents, best first (ties: lower ordinal first)."""
    s = np.where(matched, scores, -np.inf)
    for i in exclude:
        s[i] = -np.inf
    cand = int(np.count_nonzero(np.isfinite(s)))
    k = min(k, cand)
    if k == 0:
        return []
    idx = np.argpartition(-s, k - 1)[:k] if k < len(s) else np.arange(len(s))
    idx = sorted(idx.tolist(), key=lambda i: (-s[i], i))[:k]
    return [(i, float(s[i])) for i in idx]
