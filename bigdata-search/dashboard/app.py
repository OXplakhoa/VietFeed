"""vietfeed-search dashboard (Streamlit).

  .venv/bin/streamlit run dashboard/app.py --server.address 127.0.0.1 --server.port 8501

Reads only pre-computed files in metrics/ (scripts/dash_prepare.py, run_pipeline.sh,
bench_build.sh, bench_latency.py, eval/metrics.py), plus the search service for the
live demo tab and eval/pool.csv for the labelling tab. Every number shown comes from a
real run; missing files are reported as "chưa chạy".
"""
import csv
import glob
import json
import os
import urllib.parse
import urllib.request

import altair as alt
import pandas as pd
import streamlit as st

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
METRICS = os.path.join(ROOT, "metrics")
EVAL = os.path.join(ROOT, "eval")
SERVICE = os.environ.get("SEARCH_URL", "http://127.0.0.1:8090")
CORPORA = {"vietfeed": "Kho B — VietFeed", "kaggle": "Kho A — Kaggle (công khai)"}
METHODS = {"like": "LIKE (cũ)", "tfidf": "TF-IDF", "bm25": "BM25"}

st.set_page_config(page_title="vietfeed-search", page_icon="🔎", layout="wide")


def load(name):
    p = os.path.join(METRICS, name)
    return json.load(open(p, encoding="utf-8")) if os.path.exists(p) else None


def not_run(what):
    st.info(f"Chưa chạy: {what}")


def pipeline_runs():
    rows = []
    for p in sorted(glob.glob(os.path.join(METRICS, "*_*.json"))):
        name = os.path.basename(p)
        if name.startswith(("dashboard_", "latency_", "build_bench", "ranking_eval", "fault_")):
            continue
        m = json.load(open(p, encoding="utf-8"))
        if "seconds" in m and "corpus" in m:
            rows.append(m)
    return rows


st.title("🔎 vietfeed-search")
st.caption("Tìm kiếm và xếp hạng tin tức bằng Hadoop MapReduce, chỉ mục đảo, TF-IDF và BM25")
tabs = st.tabs(["Kho dữ liệu", "Từ khóa nổi bật", "Chỉ mục & MapReduce", "Hiệu năng", "Độ đo xếp hạng", "Tìm kiếm thử", "Gán nhãn"])

# ── 1. Corpora ────────────────────────────────────────────────────────────────
with tabs[0]:
    cols = st.columns(2)
    for col, (key, label) in zip(cols, CORPORA.items()):
        with col:
            st.subheader(label)
            d = load(f"dashboard_{key}.json")
            rep = None
            rp = os.path.join(ROOT, "data", "work", key, f"{key}.report.json")
            if os.path.exists(rp):
                rep = json.load(open(rp, encoding="utf-8"))
            if not d:
                not_run(f"scripts/dash_prepare.py {key}")
                continue
            q = rep["quality"] if rep else {}
            c1, c2, c3 = st.columns(3)
            c1.metric("Số bài (sau làm sạch)", f"{d['documents']:,}".replace(",", "."))
            c2.metric("Bài gốc", f"{q.get('input_records', 0):,}".replace(",", ".") if q else "—")
            c3.metric("Số chuyên mục", d["topics_total"])
            if q:
                st.markdown("**Làm sạch dữ liệu**")
                st.dataframe(pd.DataFrame([
                    {"Loại": "Thiếu tiêu đề (bỏ)", "Số bài": q["dropped_no_title"]},
                    {"Loại": "Thiếu nội dung/mô tả", "Số bài": q["missing"].get("body", 0)},
                    {"Loại": "Trùng URL (bỏ)", "Số bài": q["dup_url"]},
                    {"Loại": "Trùng tiêu đề (bỏ)", "Số bài": q["dup_title"]},
                    {"Loại": "Quá ngắn < 5 âm tiết (bỏ)", "Số bài": q["dropped_too_short"]},
                    {"Loại": "Dài bất thường (đánh dấu)", "Số bài": q["outlier_long"]},
                    {"Loại": "Ngắn bất thường (đánh dấu)", "Số bài": q["outlier_short"]},
                    {"Loại": "Ngày sai/không nhất quán", "Số bài": q["date_unparsable"] + q["date_future"] + q["date_before_min"]},
                ]), hide_index=True, use_container_width=True)
            st.markdown("**Số bài theo chuyên mục** (top 15)")
            t = pd.DataFrame(d["topics"][:15])
            st.altair_chart(alt.Chart(t).mark_bar().encode(x=alt.X("count:Q", title="Số bài"),
                            y=alt.Y("topic:N", sort="-x", title=None), tooltip=["topic", "count"]), use_container_width=True)
            st.markdown("**Số bài theo ngày** " + ("(ngày thu thập — bộ dữ liệu không có ngày đăng)" if key == "kaggle" else "(ngày đăng)"))
            dd = pd.DataFrame(d["by_day"])
            if not dd.empty:
                dd["day"] = pd.to_datetime(dd["day"])
                st.altair_chart(alt.Chart(dd).mark_area(opacity=.7).encode(x=alt.X("day:T", title=None), y=alt.Y("count:Q", title="Số bài"),
                                tooltip=["day:T", "count"]), use_container_width=True)
            st.markdown("**Phân bố độ dài bài** (số âm tiết tiêu đề + nội dung)")
            h = pd.DataFrame(d["doc_length_hist"])
            h["khoảng"] = h.apply(lambda r: f"{r['from']}–{r['to']}" if r["to"] else f"≥{r['from']}", axis=1)
            st.altair_chart(alt.Chart(h).mark_bar().encode(x=alt.X("khoảng:N", sort=None, title="Âm tiết"), y=alt.Y("count:Q", title="Số bài"),
                            tooltip=["khoảng", "count"]), use_container_width=True)

# ── 2. Keywords ───────────────────────────────────────────────────────────────
with tabs[1]:
    st.caption("Đếm số bài có term nằm trong 8 term TF-IDF cao nhất của bài (đầu ra Job 4), theo chuyên mục.")
    key = st.radio("Kho", list(CORPORA), format_func=CORPORA.get, horizontal=True, key="kw_corpus")
    d = load(f"dashboard_{key}.json")
    if not d:
        not_run(f"scripts/dash_prepare.py {key}")
    else:
        topics = list(d["keywords_by_topic"])
        grid = st.columns(2)
        for i, t in enumerate(topics):
            with grid[i % 2]:
                st.markdown(f"**{t}**")
                k = pd.DataFrame(d["keywords_by_topic"][t][:10])
                st.altair_chart(alt.Chart(k).mark_bar().encode(x=alt.X("docs:Q", title="Số bài"), y=alt.Y("term:N", sort="-x", title=None, axis=alt.Axis(labelOverlap=False, labelLimit=160)),
                                tooltip=["term", "docs"]).properties(height=260), use_container_width=True)

# ── 3. Index & jobs ───────────────────────────────────────────────────────────
with tabs[2]:
    runs = [r for r in pipeline_runs() if not r["version"].startswith("bench") and "-p" not in r["corpus"]]
    if not runs:
        not_run("scripts/run_pipeline.sh")
    else:
        latest = {}
        for r in runs:
            latest[r["corpus"]] = r if r["version"] >= latest.get(r["corpus"], {"version": ""})["version"] else latest[r["corpus"]]
        table = []
        for c, r in latest.items():
            table.append({"Kho": c, "Phiên bản": r["version"], "N (bài)": r["N"], "Số term": r["terms"],
                          "Cặp âm tiết df=1 đã bỏ": r["dropped_pairs_df1"], "Posting": r["postings"], "avgdl": round(r["avgdl"], 2),
                          "Dữ liệu thô (MB)": round(r["bytes"]["raw"] / 1e6, 2), "Chỉ mục Job 3 (MB)": round(r["bytes"]["job3_index"] / 1e6, 2),
                          "Chỉ mục / thô": round(r["bytes"]["job3_index"] / r["bytes"]["raw"], 2)})
        st.dataframe(pd.DataFrame(table), hide_index=True, use_container_width=True)
        st.markdown("**Thời gian từng job** (giây, 2 reducer, gồm khởi động job YARN)")
        jt = pd.DataFrame([{"Kho": c, "Job": j, "Giây": r["seconds"][j]} for c, r in latest.items() for j in ("job1", "job2", "job3", "job4")])
        st.altair_chart(alt.Chart(jt).mark_bar().encode(x=alt.X("Giây:Q"), y=alt.Y("Kho:N", title=None), color=alt.Color("Job:N"),
                        order=alt.Order("Job:N"), tooltip=["Kho", "Job", "Giây"]), use_container_width=True)
        st.markdown("**Combiner ở Job 2** (số bản ghi)")
        cb = pd.DataFrame([{"Kho": c, "Map xuất": r["job2_combiner"]["map_output_records"],
                            "Reducer nhận": r["job2_combiner"]["reduce_input_records"],
                            "Giảm": f"{1 - r['job2_combiner']['reduce_input_records'] / r['job2_combiner']['map_output_records']:.0%}"}
                           for c, r in latest.items()])
        st.dataframe(cb, hide_index=True, use_container_width=True)

# ── 4. Performance ────────────────────────────────────────────────────────────
with tabs[3]:
    bb = load("build_bench.json")
    if not bb:
        not_run("scripts/bench_build.sh")
    else:
        rows = bb["runs"]
        size = pd.DataFrame([{"Tỉ lệ dữ liệu": 100 if r["corpus"] == "kaggle" else int(r["corpus"].split("-p")[1]), "N": r["N"],
                              "Giây": r["seconds"]["total"]} for r in rows if r["reducers"] == 2]).sort_values("Tỉ lệ dữ liệu")
        red = pd.DataFrame([{"Reducer": r["reducers"], "Giây": r["seconds"]["total"]} for r in rows if r["corpus"] == "kaggle"]).sort_values("Reducer")
        c1, c2 = st.columns(2)
        with c1:
            st.markdown("**Thời gian dựng chỉ mục theo lượng dữ liệu** (kho A, 2 reducer)")
            st.altair_chart(alt.Chart(size).mark_line(point=True).encode(x=alt.X("Tỉ lệ dữ liệu:Q", title="% dữ liệu"), y="Giây:Q",
                            tooltip=["Tỉ lệ dữ liệu", "N", "Giây"]), use_container_width=True)
            st.dataframe(size, hide_index=True, use_container_width=True)
        with c2:
            st.markdown("**Thời gian dựng chỉ mục theo số reducer** (kho A, 100%)")
            st.altair_chart(alt.Chart(red).mark_bar().encode(x=alt.X("Reducer:O"), y="Giây:Q", tooltip=["Reducer", "Giây"]), use_container_width=True)
            st.dataframe(red, hide_index=True, use_container_width=True)
            if "identical_index_across_reducers" in bb:
                st.caption("Chỉ mục (Job 3 + Job 4) giống hệt nhau với 1/2/4 reducer (so md5): "
                           + ("**có**" if bb["identical_index_across_reducers"] else "**KHÔNG**"))
    st.markdown("**Độ trễ truy vấn** (ms, phía client, 21 truy vấn × nhiều vòng)")
    lat = []
    for key in CORPORA:
        for fname in (f"latency_{key}.json", f"latency_stage3_{key}.json"):
            d = load(fname)
            if d:
                for m in ("like", "tfidf", "bm25"):
                    if m in d:
                        lat.append({"Kho": key, "Cách": METHODS[m], "TB": d[m]["client"]["mean_ms"], "p95": d[m]["client"]["p95_ms"]})
                break
    if lat:
        ld = pd.DataFrame(lat)
        st.altair_chart(alt.Chart(ld.melt(id_vars=["Kho", "Cách"], var_name="Thống kê", value_name="ms")).mark_bar().encode(
            x=alt.X("ms:Q", scale=alt.Scale(type="symlog"), title="ms (thang log)"), y=alt.Y("Cách:N", title=None), color="Thống kê:N", yOffset="Thống kê:N",
            row=alt.Row("Kho:N", title=None), tooltip=["Kho", "Cách", "Thống kê", "ms"]), use_container_width=True)
        st.dataframe(ld, hide_index=True, use_container_width=True)
    else:
        not_run("scripts/bench_latency.py")
    fault = load("fault_tolerance.json")
    st.markdown("**Chịu lỗi** (dừng 1 DataNode + NodeManager khi job đang chạy)")
    if fault:
        c1, c2, c3, c4 = st.columns(4)
        c1.metric("Chuỗi job", "Hoàn thành" if fault.get("completed") else "LỖI")
        c2.metric("Chỉ mục giống bản chuẩn (md5)",
                  "Có" if fault.get("index_job3_identical") and fault.get("docstats_job4_identical") else "KHÔNG")
        c3.metric("Tổng thời gian (s)", fault["seconds_fault"]["total"], f"+{fault['extra_seconds_total']} s", delta_color="inverse")
        c4.metric("Container bị dừng", "datanode2", f"giây thứ {fault.get('stopped_seconds_into_job2')} của Job 2", delta_color="off")
        sb, sf = fault["seconds_baseline"], fault["seconds_fault"]
        st.dataframe(pd.DataFrame([{"Job": j, "Bình thường (s)": sb[j], "Có lỗi (s)": sf[j], "Chênh (s)": round(sf[j] - sb[j], 2)}
                                   for j in ("job1", "job2", "job3", "job4", "total")]), hide_index=True, use_container_width=True)
        if fault.get("am_attempts"):
            st.dataframe(pd.DataFrame(fault["am_attempts"], columns=["ApplicationMaster attempt (YARN)", "Trạng thái"]),
                         hide_index=True, use_container_width=True)
        st.caption(f"md5 Job 3: {fault['md5_job3']['fault']} · md5 Job 4: {fault['md5_job4']['fault']} · "
                   f"N = {fault['N']['fault']:,} bài, {fault['terms']['fault']:,} term (giống bản chuẩn)")
        with st.expander("JSON đầy đủ"):
            st.json(fault)
    else:
        not_run("scripts/fault_test.sh")

# ── 5. Ranking metrics ────────────────────────────────────────────────────────
with tabs[4]:
    ev = load("ranking_eval.json")
    if not ev or not ev.get("overall"):
        not_run("eval/metrics.py — cần nhóm viết 25 truy vấn và gán nhãn (eval/HUONG_DAN_GAN_NHAN.md)")
    else:
        st.caption(f"{ev['queries_evaluated']} truy vấn, {ev['labelled_pairs']} cặp (truy vấn, bài) đã gán nhãn; phiên bản chỉ mục {ev.get('index_version')}")
        ov = pd.DataFrame([{"Cách": METHODS[m], **v} for m, v in ev["overall"].items()])
        st.dataframe(ov, hide_index=True, use_container_width=True)
        st.altair_chart(alt.Chart(ov.melt(id_vars="Cách", var_name="Độ đo", value_name="Giá trị")).mark_bar().encode(
            x=alt.X("Độ đo:N", title=None), y=alt.Y("Giá trị:Q", scale=alt.Scale(domain=[0, 1])), color="Cách:N", xOffset="Cách:N",
            tooltip=["Cách", "Độ đo", "Giá trị"]), use_container_width=True)
        st.markdown("**Theo loại truy vấn** (nDCG@10)")
        bt = pd.DataFrame([{"Loại": t, "n": v["n"], **{METHODS[m]: v[m]["nDCG@10"] for m in METHODS}} for t, v in ev["by_type"].items()])
        st.dataframe(bt, hide_index=True, use_container_width=True)

# ── 6. Live search ────────────────────────────────────────────────────────────
with tabs[5]:
    key = st.radio("Kho", list(CORPORA), format_func=CORPORA.get, horizontal=True, key="live_corpus")
    q = st.text_input("Truy vấn", "giá vàng")
    if q:
        cols = st.columns(2)
        for col, ranker in zip(cols, ("tfidf", "bm25")):
            with col:
                try:
                    url = f"{SERVICE}/search?" + urllib.parse.urlencode({"q": q, "ranker": ranker, "k": 10, "corpus": key})
                    d = json.loads(urllib.request.urlopen(url, timeout=5).read())
                    st.markdown(f"**{METHODS[ranker]}** — {d['took_ms']} ms, {d['total_matches']} bài khớp, phiên bản `{d['version']}`")
                    for i, r in enumerate(d["results"], 1):
                        st.markdown(f"{i}. [{r.get('title') or r['doc_id']}]({r.get('url') or '#'}) · `{r['score']:.3f}`")
                except Exception as e:
                    st.warning(f"Dịch vụ tìm kiếm không phản hồi ({type(e).__name__}).")

# ── 7. Labelling ──────────────────────────────────────────────────────────────
with tabs[6]:
    st.caption("Thành viên nhóm gán nhãn 0/1/2 theo eval/HUONG_DAN_GAN_NHAN.md. Không hiện tên phương pháp. Lưu vào eval/labels.csv.")
    pool_p, lab_p = os.path.join(EVAL, "pool.csv"), os.path.join(EVAL, "labels.csv")
    if not os.path.exists(pool_p):
        not_run("eval/build_pool.py (cần 25 truy vấn trong eval/queries.tsv)")
    else:
        pool = list(csv.DictReader(open(pool_p, encoding="utf-8-sig")))
        who = st.text_input("Người gán nhãn (tên thành viên)")
        saved = {}
        if os.path.exists(lab_p):
            for r in csv.DictReader(open(lab_p, encoding="utf-8-sig")):
                if r.get("annotator") == who:
                    saved[(r["query_id"], r["doc_id"])] = r
        qids = list(dict.fromkeys(r["query_id"] for r in pool))
        done = {q for q in qids if all((q, r["doc_id"]) in saved for r in pool if r["query_id"] == q)}
        st.progress(len(done) / len(qids), text=f"{len(done)}/{len(qids)} truy vấn đã gán xong ({who or 'chưa nhập tên'})")
        qid = st.selectbox("Truy vấn", qids, format_func=lambda x: f"{x} — " + next(r["query"] for r in pool if r["query_id"] == x) + (" ✓" if x in done else ""))
        items = [r for r in pool if r["query_id"] == qid]
        with st.form(f"form_{qid}"):
            choices = {}
            for r in items:
                st.markdown(f"**{r['title']}**  \n{r['description']}  \n<small>{r['source']} · [link]({r['url']})</small>", unsafe_allow_html=True)
                prev = saved.get((qid, r["doc_id"]), {})
                opts = ["2", "1", "0"]
                choices[r["doc_id"]] = (st.radio("Nhãn", opts, index=opts.index(prev["label"]) if prev.get("label") in opts else None,
                                                 horizontal=True, key=f"{qid}_{r['doc_id']}", label_visibility="collapsed"),
                                        st.text_input("Ghi chú", prev.get("note", ""), key=f"n_{qid}_{r['doc_id']}", label_visibility="collapsed",
                                                      placeholder="ghi chú (nếu phân vân)"))
                st.divider()
            if st.form_submit_button("Lưu nhãn cho truy vấn này", disabled=not who):
                rows = []
                if os.path.exists(lab_p):
                    rows = [r for r in csv.DictReader(open(lab_p, encoding="utf-8-sig"))
                            if not (r["query_id"] == qid and r.get("annotator") == who)]
                for r in items:
                    lab, note = choices[r["doc_id"]]
                    if lab is not None:
                        rows.append({**r, "label": lab, "annotator": who, "note": note})
                with open(lab_p, "w", encoding="utf-8-sig", newline="") as f:
                    w = csv.DictWriter(f, fieldnames=list(pool[0].keys()))
                    w.writeheader()
                    w.writerows(rows)
                st.success(f"Đã lưu {sum(1 for v in choices.values() if v[0] is not None)}/{len(items)} nhãn.")
