"""Unaccented Vietnamese query support: accent stripping, variant map building,
and weighted query expansion.
"""
from collections import defaultdict
import unicodedata


def strip_accents(s):
    """Strip Vietnamese diacritics (including đ/Đ), lowercase, and return NFC."""
    nfd = unicodedata.normalize("NFD", s)
    stripped = "".join(ch for ch in nfd if unicodedata.category(ch) != "Mn")
    stripped = stripped.replace("đ", "d").replace("Đ", "D").lower()
    return unicodedata.normalize("NFC", stripped)


def has_accents(s):
    """Return True if s contains any diacritics or đ/Đ."""
    return strip_accents(s) != s.lower()


def build_map(term_df_iter, per_key=5):
    """Build {unaccented_term: [[term, df], ...]} keeping top per_key by df.

    Includes ASCII terms themselves when present in the index. Ties break
    alphabetically by term.
    """
    grouped = defaultdict(dict)
    for term, df in term_df_iter:
        key = strip_accents(term)
        if not key:
            continue
        grouped[key][term] = int(df)

    out = {}
    for key, variants in grouped.items():
        ranked = sorted(variants.items(), key=lambda item: (-item[1], item[0]))[:per_key]
        if ranked:
            out[key] = [[term, df] for term, df in ranked]
    return out


def _set_max_weight(out, term, count, weight):
    prev = out.get(term)
    if prev is None or weight > prev[1]:
        out[term] = (count, weight)


def expand_query(qtf, variants_lookup):
    """Expand an all-ASCII query {term: count} into {variant: (count, weight)}.

    Queries containing any accented term are returned unchanged with weight 1.0
    so explicit diacritics are never diluted.
    """
    if not qtf:
        return {}
    if any(has_accents(t) for t in qtf):
        return {t: (c, 1.0) for t, c in qtf.items()}

    keys = list(dict.fromkeys(strip_accents(t) for t in qtf))
    found = variants_lookup(keys) or {}

    out = {}
    for term, count in qtf.items():
        variants = found.get(strip_accents(term))
        total_df = sum(df for _, df in variants) if variants else 0
        if not variants or total_df <= 0:
            _set_max_weight(out, term, count, 1.0)
            continue
        for variant, df in variants:
            _set_max_weight(out, variant, count, df / total_df)
    return out
