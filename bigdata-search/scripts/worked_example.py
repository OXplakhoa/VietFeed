#!/usr/bin/env python3
"""Generate the hand-worked example (map -> shuffle -> reduce, inverted index,
TF-IDF, BM25) on the 4-document fixture, as Markdown for the phase-1 report.
Every number comes from the same tokenizer/reference/ranking code as the system.
  .venv/bin/python scripts/worked_example.py > report/vi_du_tinh_tay.md
"""
import json
import math
import os
import sys
from collections import Counter, defaultdict

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
for p in ("jobs", "tests", "service"):
    sys.path.insert(0, os.path.join(ROOT, p))
from reference import build  # noqa: E402
from ranking import bm25_idf  # noqa: E402
from tokenizer import tokenize  # noqa: E402

MINI = os.path.join(ROOT, "tests", "fixtures", "mini.jsonl")
docs = [json.loads(l) for l in open(MINI, encoding="utf-8")]
ref = build(MINI)
N, avgdl = ref["N"], ref["avgdl"]
P = print

P("# Ví dụ tính tay: 4 tài liệu\n")
P("Sinh tự động bằng `scripts/worked_example.py` từ `tests/fixtures/mini.jsonl`, dùng đúng tokenizer, bản tham chiếu và công thức xếp hạng của hệ thống (đã kiểm chứng khớp với kết quả chạy trên cụm).\n")
P("## 1. Dữ liệu\n")
P("| doc | Tiêu đề | Mô tả |\n|---|---|---|")
for d in docs:
    P(f"| {d['doc_id']} | {d['title']} | {d['body']} |")

P("\n## 2. Job 1 — làm sạch và tách term (map-only)\n")
P("Chữ thường, Unicode NFC, bỏ stopword hư từ (`và`, `của`, `là`…; giữ `trong` vì có cụm như «trong nước») và số; sinh âm tiết và cặp âm tiết liền nhau.\n")
P("| doc | Term tiêu đề | Term mô tả |\n|---|---|---|")
for d in docs:
    P(f"| {d['doc_id']} | {' '.join(tokenize(d['title']))} | {' '.join(tokenize(d['body']))} |")

P("\n## 3. Job 2 — tần suất (map → combiner → shuffle → reduce)\n")
P("Map phát `((term, doc), w)` cho mỗi lần xuất hiện, `w = 3` nếu ở tiêu đề, `1` nếu ở mô tả. Ví dụ map của d1 với term `vàng`:\n")
t1 = tokenize(docs[0]["title"]).count("vàng")
b1 = tokenize(docs[0]["body"]).count("vàng")
P(f"- tiêu đề d1 có `vàng` {t1} lần → phát {t1} × `((vàng, d1), 3)`; mô tả có {b1} lần → phát {b1} × `((vàng, d1), 1)`")
P(f"- combiner/reducer cộng lại: `tf(vàng, d1) = {t1}×3 + {b1}×1 = {ref['tf']['d1']['vàng']}`\n")
P("Bảng tf của một số term (đầu ra Job 2):\n")
show = ["giá", "vàng", "giá_vàng", "tăng", "hôm_nay", "xăng", "việt"]
P("| term | " + " | ".join(d["doc_id"] for d in docs) + " |\n|---|" + "---|" * len(docs))
for t in show:
    P(f"| `{t}` | " + " | ".join(str(ref["tf"][d["doc_id"]].get(t, "")) for d in docs) + " |")

P("\n## 4. Job 3 — chỉ mục đảo + IDF\n")
P(f"Shuffle gom theo term; reducer đếm `df` và tính `idf = ln(N/df)` với N = {N}. Cặp âm tiết có df = 1 bị bỏ.\n")
P("| term | df | idf = ln(N/df) | posting (doc:tf) |\n|---|---|---|---|")
for t in show:
    if t in ref["index"]:
        df, idf = ref["index"][t]
        post = ",".join(f"{d}:{c[t]}" for d, c in ref["tf"].items() if t in c)
        P(f"| `{t}` | {df} | ln({N}/{df}) = {idf:.4f} | {post} |")
dropped = sorted({t for c in ref["tf"].values() for t in c} - set(ref["index"]))
P(f"\nCặp âm tiết bị bỏ vì df = 1: {', '.join(f'`{t}`' for t in dropped[:12])}{' …' if len(dropped) > 12 else ''} ({len(dropped)} cặp).")

P("\n## 5. Job 4 — thống kê tài liệu\n")
P("`dl` = tổng tf (cho BM25); `norm` = √Σ((1+ln tf)·idf)² (cho cosine); 8 term TF-IDF cao nhất (cho bài liên quan).\n")
P("| doc | dl | norm | top_terms |\n|---|---|---|---|")
for d in docs:
    dl, norm, top = ref["docs"][d["doc_id"]]
    P(f"| {d['doc_id']} | {dl} | {norm:.4f} | {' '.join(top)} |")
P(f"\navgdl = {sum(v[0] for v in ref['docs'].values())} / {N} = {avgdl:.4f}")

q = "giá vàng"
qt = Counter(tokenize(q))
P(f"\n## 6. Xếp hạng truy vấn \"{q}\"\n")
P(f"Term truy vấn: {', '.join(f'`{t}`' for t in qt)}.\n")
P("### 6.1 TF-IDF cosine\n")
qw = {t: (1 + math.log(c)) * ref["index"][t][1] for t, c in qt.items() if t in ref["index"]}
qn = math.sqrt(sum(w * w for w in qw.values()))
P("w(t,q) = (1 + ln qtf)·idf: " + ", ".join(f"`{t}` = {w:.4f}" for t, w in qw.items()) + f"; |q| = {qn:.4f}\n")
P("| doc | Σ w(t,q)·w(t,d) | norm_d | cosine |\n|---|---|---|---|")
cos = {}
for d in docs:
    did = d["doc_id"]
    parts, s = [], 0.0
    for t, wq in qw.items():
        tf = ref["tf"][did].get(t)
        if tf:
            wd = (1 + math.log(tf)) * ref["index"][t][1]
            s += wq * wd
            parts.append(f"{wq:.3f}×{wd:.3f}")
    norm = ref["docs"][did][1]
    cos[did] = s / (qn * norm) if s else 0.0
    P(f"| {did} | {' + '.join(parts) or '0'} = {s:.4f} | {norm:.4f} | {cos[did]:.4f} |")
P("\n### 6.2 BM25 (k1 = 1,2; b = 0,75)\n")
P("idf_BM25 = ln(1 + (N − df + 0,5)/(df + 0,5)): " + ", ".join(f"`{t}` = {bm25_idf(N, ref['index'][t][0]):.4f}" for t in qt if t in ref["index"]) + "\n")
P("| doc | dl | đóng góp từng term | BM25 |\n|---|---|---|---|")
bm = {}
for d in docs:
    did = d["doc_id"]
    dl = ref["docs"][did][0]
    parts, s = [], 0.0
    for t, c in qt.items():
        tf = ref["tf"][did].get(t)
        if tf and t in ref["index"]:
            v = c * bm25_idf(N, ref["index"][t][0]) * tf * 2.2 / (tf + 1.2 * (0.25 + 0.75 * dl / avgdl))
            s += v
            parts.append(f"`{t}`: {v:.4f}")
    bm[did] = s
    P(f"| {did} | {dl} | {', '.join(parts) or '—'} | {s:.4f} |")
P("\nThứ hạng: TF-IDF " + " > ".join(d for d, s in sorted(cos.items(), key=lambda x: -x[1]) if s > 0)
  + "; BM25 " + " > ".join(d for d, s in sorted(bm.items(), key=lambda x: -x[1]) if s > 0)
  + ". LIKE \"%giá vàng%\" (theo ngày mới nhất) chỉ khớp chuỗi liền nhau: "
  + ", ".join(d["doc_id"] for d in sorted(docs, key=lambda d: d["published_at"], reverse=True)
              if "giá vàng" in (d["title"] + " " + d["body"]).lower()) + ".")
