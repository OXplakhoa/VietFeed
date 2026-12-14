# vietfeed-search

Đồ án môn Nhập môn Big Data: **hệ thống tìm kiếm và xếp hạng tin tức dùng Hadoop MapReduce, chỉ mục đảo và TF-IDF/BM25**, gắn vào trang tin VietFeed.

- Đặc tả: [DO_AN_BRIEF.md](DO_AN_BRIEF.md). Tiến độ và mọi số liệu đo thật: [PROGRESS.md](PROGRESS.md). Kịch bản demo: [RUNBOOK_DEMO.md](RUNBOOK_DEMO.md).
- VietFeed (`~/code/VietFeed`) là hệ thống có sẵn từ môn khác. Repo này là toàn bộ phần làm mới cho môn Big Data; VietFeed chỉ gọi dịch vụ qua HTTP và tự quay về tìm kiếm LIKE khi dịch vụ tắt.

## Kiến trúc

```
VietFeed MongoDB ──export──┐                         ┌── search_terms_<kho>_<ver>  (term → df, idf, posting)
Kaggle JSON ─────convert───┼─ normalize ─ JSONL ─ HDFS /vf/<kho>/raw            │
                           │   (thiếu, trùng,         │                          ├── search_docs_<kho>_<ver>   (dl, norm, top_terms)
                           │    ngoại lệ, ngày)       ▼                          ├── search_unaccent_<kho>_<ver> (từ không dấu → biến thể)
                           │              Job1 tách term (map-only)              ├── search_versions / search_current (con trỏ)
                           │              Job2 tf (combiner)                     │      FastAPI /search /related /stats /health
                           │              Job3 chỉ mục đảo + idf  ──load_index──►│  ◄── VietFeed /search (LIKE | TF-IDF | BM25, so sánh 3 cột)
                           │              Job4 dl, norm, top_terms               │  ◄── Streamlit dashboard
                           └──────────── HDFS /vf/<kho>/index/<ver>              │
```

| Thành phần | Thư mục | Công nghệ |
|---|---|---|
| Cụm Hadoop 3.3.6 (1 master + 2 worker, replication 2) | `docker/` | Docker Compose, image tự build |
| Lấy và chuẩn hóa dữ liệu | `data/` | Python thư viện chuẩn |
| 4 job MapReduce + tokenizer dùng chung | `jobs/` | Hadoop Streaming, Python thư viện chuẩn |
| Chạy chuỗi job, nạp MongoDB, đổi phiên bản, đo | `scripts/` | bash, Python |
| Dịch vụ tìm kiếm | `service/` | FastAPI, pymongo, numpy |
| Dashboard + gán nhãn | `dashboard/` | Streamlit |
| Đánh giá | `eval/` | P@5, P@10, nDCG@10, MRR |
| Test | `tests/` | unittest |

## Cài đặt từ đầu (PC Windows + WSL Ubuntu 24.04 + Docker Desktop)

```bash
cd ~/code && git clone <repo> vietfeed-search && cd vietfeed-search
cp .env.example .env                       # bộ nhớ Hadoop/YARN, Mongo; KHÔNG commit .env
```

Python (máy không có `python3-venv`/sudo: dùng pip + virtualenv cấp user):

```bash
python3 <(curl -fsSL https://bootstrap.pypa.io/get-pip.py) --user --break-system-packages   # chỉ lần đầu
~/.local/bin/pip install --user --break-system-packages virtualenv                          # chỉ lần đầu
virtualenv .venv && .venv/bin/pip install -r requirements.txt
```

### 1. Cụm Hadoop

```bash
scripts/cluster.sh up          # build image (~3 phút lần đầu), chờ 2 DataNode sống
scripts/cluster.sh status      # HDFS + YARN
scripts/cluster.sh wordcount   # job Streaming thử
```
UI (chỉ 127.0.0.1): NameNode http://127.0.0.1:9870, ResourceManager http://127.0.0.1:8088, JobHistory http://127.0.0.1:19888.
Tắt: `scripts/cluster.sh down` (giữ dữ liệu HDFS). Project Compose riêng `vfsearch`, mạng riêng `vfsearch-net`: không bao giờ chạm VietFeed.

### 2. Dữ liệu

```bash
# Kho B: VietFeed (chỉ đọc MongoDB của VietFeed, container vietfeed-mongo phải đang chạy)
data/export_vietfeed.sh
python3 -I data/normalize.py --corpus vietfeed --input data/raw/vietfeed/vietfeed_export.jsonl \
  --out-dir data/work/vietfeed --sample-out sample/vietfeed_sample_1000.jsonl
scripts/hdfs_put.sh vietfeed data/work/vietfeed/vietfeed.jsonl

# Kho A: Kaggle "Vietnamese Online News Dataset" (CC0) — tải tay archive.zip vào data/downloads/ (cần tài khoản Kaggle)
mkdir -p data/raw/kaggle && python3 -I -c "import zipfile; zipfile.ZipFile('data/downloads/archive.zip').extract('news_dataset.json','data/raw/kaggle')"
python3 -I data/convert_kaggle.py data/raw/kaggle/news_dataset.json data/raw/kaggle/kaggle_raw.jsonl
python3 -I data/normalize.py --corpus kaggle --input data/raw/kaggle/kaggle_raw.jsonl \
  --out-dir data/work/kaggle --sample-out sample/kaggle_sample_1000.jsonl
scripts/hdfs_put.sh kaggle data/work/kaggle/kaggle.jsonl
```

### 3. Chuỗi job MapReduce

```bash
scripts/run_local.sh sample/vietfeed_sample_1000.jsonl /tmp/vf_local   # cat | mapper | sort | reducer, không cần cụm
scripts/run_pipeline.sh vietfeed                  # → /vf/vietfeed/index/<phiên bản>, metrics/vietfeed_<phiên bản>.json
scripts/run_pipeline.sh kaggle "" 2               # ~8,5 phút
scripts/fetch_index.sh vietfeed <phiên bản> /tmp/idx && python3 scripts/verify_index.py data/work/vietfeed/vietfeed.jsonl /tmp/idx
```

### 4. Nạp MongoDB và dịch vụ tìm kiếm

Cấu hình Mongo trong `.env` (`MONGO_URI` hoặc `MONGO_HOST/PORT/DB/USER/PASSWORD`). MongoDB thử (không đụng VietFeed): `scripts/cluster.sh devmongo` → `MONGO_URI=mongodb://127.0.0.1:27019/`.

```bash
.venv/bin/python scripts/load_index.py vietfeed <phiên bản> --corpus-jsonl data/work/vietfeed/vietfeed.jsonl --switch
scripts/serve.sh start                              # http://127.0.0.1:8090
curl -G http://127.0.0.1:8090/search --data-urlencode "q=giá vàng" -d ranker=bm25 -d k=10
curl http://127.0.0.1:8090/related/<doc_id>
curl http://127.0.0.1:8090/stats
scripts/rebuild.sh vietfeed                         # cập nhật theo lô: chạy lại toàn bộ, nạp phiên bản mới, đổi con trỏ
.venv/bin/python scripts/load_index.py vietfeed --switch-to <phiên bản cũ>   # quay về
```

#### Ưu tiên bài mới (`fresh`)

`/search` nhận thêm hai tham số tùy chọn `fresh` (mặc định `false`) và `half_life` (mặc định `7` ngày, trong `(0, 3650]`). Khi `fresh=true`, điểm mỗi bài được nhân với hệ số `0.5 + 0.5 * 0.5^(age_days / half_life)` (bài cũ hoặc thiếu `published_at` giữ tối thiểu `0.5` điểm để độ liên quan vẫn chi phối; mốc thời gian là bài mới nhất trong chỉ mục nên thứ hạng luôn tất định theo phiên bản):

```bash
curl -G http://127.0.0.1:8090/search --data-urlencode "q=giá vàng" -d ranker=bm25 -d k=10 -d fresh=true -d half_life=7
```

#### Cập nhật định kỳ

- **Khoảng trễ tin mới (freshness gap):** bài đăng sau lần `rebuild.sh` gần nhất chưa có trong chỉ mục cho đến lần dựng kế tiếp; một lần dựng lại kho B mất khoảng ~100–135 giây. VietFeed chỉ quay về tìm kiếm `LIKE` (thấy trực tiếp bài mới trong MongoDB) khi dịch vụ tìm kiếm tắt, nên nếu cần gần thời gian thực hãy chạy lịch dày hơn (ví dụ mỗi giờ) — bước đổi con trỏ phiên bản không gây gián đoạn dịch vụ.
- **Ví dụ `crontab`** (chỉ là ví dụ minh họa, không tự cài vào hệ thống; tạo sẵn `mkdir -p run` nếu chưa có) chạy hằng ngày lúc 03:17:

```cron
17 3 * * * cd ~/code/vietfeed-search && scripts/rebuild.sh vietfeed >> run/rebuild.log 2>&1 && scripts/prune_versions.sh vietfeed --keep 3 >> run/prune.log 2>&1
```

- **Ví dụ systemd user timer tương đương** (`~/.config/systemd/user/`):

```ini
# vietfeed-search-rebuild.service
[Unit]
Description=Rebuild and prune vietfeed-search index

[Service]
Type=oneshot
WorkingDirectory=%h/code/vietfeed-search
ExecStart=/bin/bash -lc 'mkdir -p run && scripts/rebuild.sh vietfeed >> run/rebuild.log 2>&1 && scripts/prune_versions.sh vietfeed --keep 3 >> run/prune.log 2>&1'
```

```ini
# vietfeed-search-rebuild.timer
[Unit]
Description=Daily vietfeed-search rebuild

[Timer]
OnCalendar=*-*-* 03:17:00
Persistent=true

[Install]
WantedBy=timers.target
```

Kích hoạt khi cần: `systemctl --user enable --now vietfeed-search-rebuild.timer`.

- **Dọn phiên bản cũ (`scripts/prune_versions.sh`):** luôn chạy `--dry-run` trước để xem danh sách collection MongoDB và thư mục HDFS sẽ bị xóa; mặc định giữ phiên bản đang chạy (`search_current`) và `--keep 3` phiên bản phát hành (`vYYYYMMDDHHMMSS`) mới nhất. Dùng `--include-scratch` nếu muốn dọn thêm các thư mục thử nghiệm/benchmark/chịu lỗi (`bench*`, `fault*`), dùng `--protect <phiên bản>` để khóa thêm phiên bản, hoặc `--hdfs-only` / `--mongo-only`. Phiên bản chuẩn `kaggle:v20261203114540` (dùng cho `scripts/fault_test.sh`) được bảo vệ sẵn và không bao giờ bị xóa tự động:

```bash
scripts/prune_versions.sh vietfeed --keep 3 --dry-run
scripts/prune_versions.sh vietfeed --keep 3 --include-scratch --dry-run
```

#### Tìm không dấu

Khi truy vấn `/search` toàn ASCII (không có bất kỳ ký tự có dấu hay `đ`/`Đ` nào), dịch vụ mở rộng mỗi term qua bảng `search_unaccent_<kho>_<ver>` sang tối đa 5 biến thể có dấu phổ biến nhất (gồm cả term ASCII nếu có trong chỉ mục) với trọng số `df / tổng df`. Truy vấn đã có dấu giữ nguyên trọng số `1.0` và không mở rộng. Kết quả trả về thêm trường `expanded_terms` (`{biến_thể: trọng_số}` khi có mở rộng, `{}` khi không mở rộng).

`scripts/load_index.py` tự động tạo (và `--drop` tự động xóa) collection `search_unaccent_<kho>_<ver>`. Để tạo lại riêng cho một phiên bản đã nạp:

```bash
.venv/bin/python scripts/build_unaccent.py vietfeed <phiên bản>
```

### 5. VietFeed

Tích hợp nằm trong `main` của VietFeed (PR OXplakhoa/VietFeed#53, merge 06/12/2026). Bật bằng
`VIETFEED_SEARCH_ENABLED=true`, `VIETFEED_SEARCH_URL=http://127.0.0.1:8090` (trong `.env` hoặc biến môi trường;
nếu đã `php artisan config:cache` thì phải `config:clear`). VietFeed phải đọc đúng DB đã đánh chỉ mục (`vietfeed`).
Tắt cờ hoặc tắt dịch vụ → trang tìm kiếm dùng LIKE như cũ. Lệnh chạy demo đã kiểm chứng: `RUNBOOK_DEMO.md`.

### 6. Đánh giá và dashboard

```bash
scripts/bench_build.sh                               # ~40 phút: 10/25/50/100 % dữ liệu, 1/2/4 reducer, kiểm tra chỉ mục giống nhau
# Độ trễ kho A: chỉ mục + bản thô cho LIKE nạp vào MongoDB thử (không làm phình DB của VietFeed)
scripts/cluster.sh devmongo
export DEV="MONGO_URI=mongodb://127.0.0.1:27019/ MONGO_DB=vfdev"
env $DEV .venv/bin/python scripts/load_index.py kaggle <phiên bản> --corpus-jsonl data/work/kaggle/kaggle.jsonl --switch
env $DEV .venv/bin/python scripts/load_raw_corpus.py kaggle data/work/kaggle/kaggle.jsonl
env $DEV SEARCH_CORPORA=kaggle .venv/bin/uvicorn service.app:app --host 127.0.0.1 --port 8091 &
env $DEV .venv/bin/python scripts/bench_latency.py --corpus kaggle --service http://127.0.0.1:8091 \
  --like-collection search_raw_kaggle --out metrics/latency_kaggle.json
# Độ trễ kho B: dịch vụ chính (8090) + LIKE trên collection articles của VietFeed
(set -a; . ./.env; set +a; .venv/bin/python scripts/bench_latency.py --corpus vietfeed --like-collection articles --out metrics/latency_vietfeed.json)
scripts/fault_test.sh <phiên bản chuẩn>              # dừng 1 DataNode + NodeManager khi job đang chạy, so md5 với bản chuẩn
python3 -I scripts/verify_terms_sample.py kaggle <phiên bản> --terms 5000   # kiểm tra ngẫu nhiên chỉ mục kho lớn
# Chất lượng xếp hạng: nhóm viết eval/queries.tsv, rồi:
.venv/bin/python eval/build_pool.py && # gán nhãn (dashboard tab "Gán nhãn") &&
.venv/bin/python eval/metrics.py
python3 -I scripts/dash_prepare.py vietfeed <phiên bản>; python3 -I scripts/dash_prepare.py kaggle <phiên bản>
.venv/bin/streamlit run dashboard/app.py --server.address 127.0.0.1 --server.port 8501
```

### Test

```bash
.venv/bin/python -m unittest discover -s tests     # tokenizer, chuỗi job vs bản tham chiếu, xếp hạng, API (cần devmongo), độ đo
```

### 7. Báo cáo Word và slide

```bash
.venv/bin/python -m venv --without-pip .venv-doc
.venv/bin/pip --python .venv-doc/bin/python install pypandoc_binary python-docx python-pptx matplotlib
.venv-doc/bin/python report/build_docs.py      # report/BaoCao_vietfeed-search.docx (từ report/bao_cao_nhap.md + ảnh minh chứng)
.venv-doc/bin/python report/build_slides.py    # report/Slide_vietfeed-search.pptx (từ report/slide_va_thuyet_trinh.md)
```

Mở file Word, chọn cập nhật field để có mục lục và số trang. Phần tô vàng **[NHÓM ĐIỀN]** do nhóm tự viết.
Ảnh minh chứng và bảng đối chiếu rubric: `report/minh_chung/`, `DEMO_VA_MINH_CHUNG.md`.

## Nguồn dữ liệu và giấy phép
- Kho A: Kaggle "Vietnamese Online News Dataset", `haitranquangofficial/vietnamese-online-news-dataset`, giấy phép **CC0: Public Domain**, 184.539 bài từ 25 báo điện tử, crawl tháng 6–7/2022.
- Kho B: bài báo (tiêu đề + mô tả) do VietFeed thu thập qua RSS; chỉ dùng trong phạm vi đồ án.
- Dự phòng không dùng: VNTC (`github.com/duyvuleo/VNTC`, MIT).
