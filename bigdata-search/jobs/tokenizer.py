"""Shared Vietnamese tokenizer: the ONLY copy, used by the MapReduce jobs and by
the search service. Standard library only (shipped to Hadoop nodes with -files).

Terms = syllables + pairs of adjacent syllables ("giá", "vàng", "giá_vàng").
Steps: strip HTML, unescape entities, Unicode NFC, lower-case, split into runs of
word characters (punctuation breaks a run), drop stopword syllables and tokens
made only of digits/symbols. A pair is formed only from two syllables that were
adjacent in the original text and both kept, so pairs never bridge a removed
stopword or a punctuation mark.

Japanese/Chinese text has no spaces, so a run of kanji/katakana is cut into
overlapping character bigrams ("消費支出" -> "消費", "費支", "支出"); a run of one
character stays as that character. Hiragana (mostly particles and verb endings)
acts as a separator. CJK bigrams are plain terms, not pairs.
"""
import html
import re
import unicodedata

TAG_RE = re.compile(r"<[^>]+>")
# A "segment" is a run of tokens not interrupted by punctuation.
SEGMENT_RE = re.compile(r"[^\W_]+(?:[\s ]+[^\W_]+)*", re.UNICODE)
WORD_RE = re.compile(r"[^\W_]+", re.UNICODE)
PAIR_SEP = "_"
# Kanji (+ ext. A, compatibility), katakana incl. "ー", half-width katakana.
CJK_RUN_RE = re.compile(r"[\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff\u30a0-\u30ff\uff66-\uff9f]+")
HIRAGANA_RE = re.compile(r"[\u3040-\u309f]")

# Function-word syllables written for this project (no external list copied).
# Kept deliberately small: only pure function words. Syllables that carry meaning
# inside common compounds are NOT here ("thế" in "thế giới", "không" in "hàng
# không", "sao" in "ngôi sao", "quá" in "quá trình", "anh" = England, "nhất" in
# "thống nhất", "trong"/"ngoài" in "trong nước"/"nước ngoài"); IDF already
# down-weights frequent syllables.
STOPWORDS = frozenset("""
và với của cho các những một mỗi này đó kia ấy nọ
thì là mà nên nhưng hoặc cũng đã đang sẽ vẫn còn rồi được bị bởi vì do tại đến tới
khi lúc nếu như để rằng vậy nào gì ai đâu nhiêu
có chưa chẳng đều cùng tôi chúng rất lắm hơn ở nhé ạ à ơi
""".split())


# Unify old/new tone-mark placement ("hòa"/"hoà", "thủy"/"thuỷ") to one form,
# so the same word written both ways becomes one term.
_TONE_PAIRS = {}
for _v, _marks in (("a", "àáảãạ"), ("e", "èéẻẽẹ"), ("y", "ỳýỷỹỵ")):
    _lead = "o" if _v in "ae" else "u"
    _lead_marked = "òóỏõọ" if _lead == "o" else "ùúủũụ"
    for _lm, _vm in zip(_lead_marked, _marks):
        _TONE_PAIRS[_lm + _v] = _lead + _vm        # òa -> oà, ùy -> uỳ
_TONE_RE = re.compile("|".join(sorted(_TONE_PAIRS, key=len, reverse=True)))


def normalize(text):
    if not text:
        return ""
    text = TAG_RE.sub(" ", html.unescape(str(text)))
    text = unicodedata.normalize("NFC", text).lower()
    return _TONE_RE.sub(lambda m: _TONE_PAIRS[m.group(0)], text)


def _keep(tok):
    return tok not in STOPWORDS and not tok.isdigit() and any(ch.isalpha() for ch in tok)


def _cjk_terms(tok):
    """Bigrams of each kanji/katakana run inside a token (unigram for a run of 1)."""
    terms = []
    for run in CJK_RUN_RE.findall(tok):
        if len(run) == 1:
            terms.append(run)
        else:
            terms.extend(run[i:i + 2] for i in range(len(run) - 1))
    return terms


def tokenize(text, pairs=True):
    """Return the list of terms (syllables, then pairs) in document order."""
    terms = []
    for seg in SEGMENT_RE.findall(normalize(text)):
        prev = None
        for tok in WORD_RE.findall(seg):
            if CJK_RUN_RE.search(tok) or HIRAGANA_RE.search(tok):
                # Japanese inside the token: bigrams for the CJK runs, keep any
                # Latin/digit part ("nhk", "g7") as a plain term. Never paired.
                terms.extend(_cjk_terms(tok))
                rest = CJK_RUN_RE.sub(" ", HIRAGANA_RE.sub(" ", tok)).split()
                terms.extend(t for t in rest if _keep(t))
                prev = None
            elif _keep(tok):
                terms.append(tok)
                if pairs and prev is not None:
                    terms.append(prev + PAIR_SEP + tok)
                prev = tok
            else:
                prev = None
    return terms


def is_pair(term):
    return PAIR_SEP in term
