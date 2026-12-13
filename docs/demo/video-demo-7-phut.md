# Kịch bản video demo VietFeed (tối đa 7 phút)

> Quay màn hình có lồng tiếng trên **môi trường dev cục bộ** (`docker compose` + `http://127.0.0.1:8000` hoặc `http://vietfeed.test`), **tuyệt đối không thao tác trên bản production**. Chia đôi màn hình: **bên trái** là trình duyệt VietFeed, **bên phải** là GUI Tool tương ứng (MongoDB Compass, RedisInsight, `cqlsh`, Neo4j Browser) hoặc terminal để chứng minh dữ liệu NoSQL thay đổi trực tiếp.

---

## 1. Bảng tổng quan

| Thời lượng | Phần | Màn hình web | GUI Tool / Terminal | Tiêu chí chấm (Template Chương 5–6) |
|---|---|---|---|---|
| 0:00–1:00 | 1. Giới thiệu | Slide bìa, sơ đồ kiến trúc, Trang chủ (`/`) | Giới thiệu 4 GUI Tool đã mở sẵn | Mở đầu, kiến trúc 4 loại NoSQL (4.1, 6.1) |
| 1:00–1:30 | 2a. Quản trị người dùng & phân quyền | `/login`, `/admin/users`, `/admin/users/{user}/edit`, `/admin/authorization/audit` | RedisInsight (DB 0), MongoDB Compass (`users`), `cqlsh` (`authorization_audit_by_day`) | TC 8, TC 9 nhóm 1 (quản trị người dùng, phiên, RBAC) |
| 1:30–2:15 | 2b. Thao tác CSDL (CRUD, tìm kiếm, backup) | `/admin/categories`, `/search`, `/api/live-search` | MongoDB Compass (`categories`, `articles`), Terminal (`scripts/nosql/backup-restore.sh`) | TC 6–7 (5.4, 5.6), TC 9 nhóm 2 (thêm/sửa/xoá/tìm/backup) |
| 2:15–2:40 | 2c. Quản lý theo nghiệp vụ | `/articles/{slug}`, `/admin/reports?view=queue` | MongoDB Compass (`bookmarks`, `boosts`, `comments`), RedisInsight (DB 2), `cqlsh` (`activity_by_article_day`, `moderation_events_by_case`) | TC 6–7, TC 9 nhóm 3 (nghiệp vụ đọc, tương tác, kiểm duyệt) |
| 2:40–3:00 | 2d. Chức năng hỗ trợ | `/admin/dashboard`, `/admin/sources/health` | MongoDB Compass (`$facet` aggregation), `cqlsh` (`source_fetches_by_source_day`) | TC 7 (5.5), TC 9 nhóm 4 (thống kê, theo dõi sức khoẻ nguồn) |
| 3:00–3:30 | 3a. Gần thời gian thực (Redis Streams + polling) | `/stories/{story}` (tự gọi `/stories/{story}/sections`) | RedisInsight (DB 2: `stories:events:v1`), `cqlsh` (`story_events_by_story`) | TC 7 (5.5), TC 9 nhóm 4 & 6.4 (pipeline bất đồng bộ) |
| 3:30–4:00 | 3b. Gợi ý & quan hệ đa nguồn (Neo4j) | `/stories/{story}` (khối nguồn đưa tin) | Neo4j Browser (`Q-N02`, `Q-N04`, `Q-N05`) | TC 7 (5.5), TC 9 nhóm 4 (duyệt đồ thị nhiều bước) |
| 4:00–4:25 | 3c. Cache Redis (so sánh có/không cache) | Trang chủ (`/`) | Terminal (`curl` đo thời gian), RedisInsight (DB 1: `*home:v2:shared*`) | TC 8, 6.4 (tối ưu cache-aside / flexible cache) |
| 4:25–4:50 | 3d. Chứng minh Index ESR (`explain()`) | Trang chuyên mục (`/categories/{slug}`) | MongoDB Compass / `mongosh` (`Q-M10`: `COLLSCAN` vs `IXSCAN`) | TC 7 (5.2, 5.5), 6.4 (chứng minh index ESR) |
| 4:50–5:15 | 3e. Dừng 1 kho (Neo4j), app vẫn chạy & phục hồi | `/stories/{story}`, `/admin/processing` (bấm **Thử lại**) | Terminal (mô phỏng ngắt Neo4j), RedisInsight (DB 2: `stories:dead:graph:v1`) | TC 8, NFR-03 (chịu lỗi từng phần, DLQ, replay) |
| 5:15–5:30 | 3f. Biểu đồ benchmark tải | Slide biểu đồ kết quả đo k6/JMeter | Ảnh chụp / bảng số liệu đo trước khi quay | 6.4, Chương 7 (đánh giá hiệu năng NFR-08) |
| 5:30–7:00 | 4. Hạn chế & hướng phát triển | Slide tổng kết hạn chế, lộ trình phiên bản sau | — | Chương 8 (tổng kết trung thực & hướng mở rộng) |

---

## 2. Kịch bản chi tiết (tổng 7:00 = 420 giây)

### Phần 1: Giới thiệu (`0:00–1:00`, 60 giây)

- **[0:00] Mở đầu & bài toán (15s)**
  - **Thao tác:** Mở slide bìa (tên đồ án **VietFeed**, danh sách thành viên `[Điền họ tên & MSSV]`), chuyển nhanh sang Trang chủ `GET /` và một trang Story `GET /stories/{story}`.
  - **Mở GUI Tool:** Chưa thao tác, chỉ để thấy thanh taskbar có sẵn 4 cửa sổ GUI Tool.
  - **Lời thoại:** "Chào cô và các bạn, nhóm em là `[Tên nhóm]`, hôm nay xin demo đồ án **VietFeed** — ứng dụng tổng hợp tin tức đa nguồn giúp người đọc theo dõi cùng một sự kiện từ nhiều tờ báo trên một trang Story duy nhất, kèm dòng thời gian và tóm tắt có dẫn nguồn gốc."

- **[0:15] Công nghệ & công cụ (20s)**
  - **Thao tác:** Mở slide công nghệ (Laravel 13, PHP 8.4, Blade/Bootstrap 5, chạy 4 CSDL NoSQL qua Docker cục bộ, không dùng CSDL quan hệ SQL).
  - **Mở GUI Tool:** Lướt nhanh 4 cửa sổ đã kết nối sẵn: **MongoDB Compass**, **RedisInsight**, **`cqlsh`**, **Neo4j Browser**.
  - **Lời thoại:** "VietFeed xây dựng trên Laravel 13 và sử dụng thuần 4 hệ quản trị NoSQL, hoàn toàn không dùng SQL khi vận hành. Trong buổi demo này, mọi thao tác trên web sẽ được đối chiếu trực tiếp bằng MongoDB Compass, RedisInsight, cqlsh và Neo4j Browser."

- **[0:35] Sơ đồ kiến trúc & vai trò từng CSDL (25s)**
  - **Thao tác:** Hiển thị sơ đồ kiến trúc (Browser → Laravel → MongoDB / Redis / Redis Streams → Cassandra & Neo4j).
  - **Mở GUI Tool:** Chỉ chuột theo từng khối trên sơ đồ.
  - **Lời thoại:** "Mỗi CSDL đảm nhận đúng loại bài toán mạnh nhất của nó: **MongoDB** (Document) giữ toàn bộ trạng thái hiện hành như bài viết, người dùng, bình luận; **Redis** (Key-Value) lo phiên đăng nhập, cache, bảng tin nóng và hàng đợi luồng sự kiện; **Cassandra** (Column-family) lưu lịch sử và nhật ký theo thời gian; còn **Neo4j** (Graph) mô hình hoá mối liên hệ giữa Story, bài viết, nguồn báo và chuyên mục."

---

### Phần 2: Giao diện & tính năng theo phân quyền (`1:00–3:00`, 120 giây)

#### (a) Quản trị người dùng & phân quyền (`1:00–1:30`, 30 giây)

- **[1:00] Đăng nhập & phiên Redis (15s)**
  - **Thao tác:** Vào `/login`, đăng nhập tài khoản Super Admin (`admin@vietfeed.com`) → hệ thống tự chuyển tới `/admin/dashboard`.
  - **Mở GUI Tool:** Mở **RedisInsight** (chọn **DB 0**) lọc key phiên đăng nhập, chỉ giá trị TTL (7200 giây / 120 phút); chuyển nhanh **MongoDB Compass** collection `vietfeed.users` lọc `{ email: "admin@vietfeed.com" }` thấy `role: "super_admin"`.
  - **Lời thoại:** "Đầu tiên là nhóm quản trị người dùng và phân quyền. Khi đăng nhập, VietFeed kiểm tra thông tin người dùng ở MongoDB và lưu phiên làm việc trên Redis DB 0 với thời hạn 120 phút, thay vì ghi bảng session quan hệ."

- **[1:15] Phân quyền RBAC & nhật ký kiểm toán (15s)**
  - **Thao tác:** Mở `/admin/users` → bấm sửa một tài khoản `admin` (`/admin/users/{user}/edit`) → bật/tắt 1 quyền trong 6 quyền cố định (ví dụ `content.manage`) rồi bấm lưu → mở `/admin/authorization/audit`.
  - **Mở GUI Tool:** Trên **MongoDB Compass** bấm Refresh `users` thấy mảng `permissions` đổi ngay; trên **`cqlsh`** chạy:
    `SELECT occurred_at, action, actor_id, target_id FROM vietfeed.authorization_audit_by_day WHERE day = '<YYYY-MM-DD>' LIMIT 5;`
  - **Lời thoại:** "Hệ thống có 3 vai trò `user`, `admin`, `super_admin` cùng 6 quyền cố định và cơ chế bảo vệ không cho hạ quyền Super Admin cuối cùng. Mọi thay đổi quyền cập nhật trực tiếp trong MongoDB và ghi nhật ký kiểm toán vào Cassandra."

#### (b) Thao tác CSDL: thêm, sửa, xoá, tìm kiếm & backup (`1:30–2:15`, 45 giây)

- **[1:30] Thêm / Sửa / Xoá chuyên mục (20s)**
  - **Thao tác:** Vào `/admin/categories` → bấm **Thêm mới** (`/admin/categories/create`) tạo chuyên mục `Demo NoSQL` (`slug: demo-nosql`) → vào **Sửa** đổi tên thành `Demo NoSQL 2` → bấm **Xoá**.
  - **Mở GUI Tool:** Trên **MongoDB Compass** mở `vietfeed.categories`, lọc `{ slug: "demo-nosql" }` và bấm **Refresh** sau từng thao tác thêm, sửa, xoá.
  - **Lời thoại:** "Tiếp theo là nhóm thao tác CSDL cơ bản trên giao diện quản trị chuyên mục. Khi em thêm mới, cập nhật tên rồi xoá chuyên mục demo, các thay đổi tương ứng lập tức phản ánh trên collection `categories` trong MongoDB Compass."

- **[1:50] Tìm kiếm bài viết (10s)**
  - **Thao tác:** Gõ `"kinh tế"` vào ô tìm kiếm trên thanh điều hướng (hiện danh sách gợi ý từ `/api/live-search`), nhấn Enter mở `/search?q=kinh+tế`.
  - **Mở GUI Tool:** Trên **MongoDB Compass** mở `vietfeed.articles`, chạy filter `{ title: { $regex: "kinh tế", $options: "i" } }` (Q-M04) cho thấy kết quả khớp với giao diện.
  - **Lời thoại:** "Chức năng tìm kiếm nhanh và trang kết quả truy vấn trực tiếp bài viết theo tiêu đề, khớp với dữ liệu thực tế trong collection `articles`."

- **[2:00] Backup & Restore bằng script (15s)**
  - **Thao tác:** Chuyển sang cửa sổ Terminal (nói rõ ứng dụng không đặt nút backup trên web mà thao tác qua kịch bản vận hành). Chạy:
    `./scripts/nosql/backup-restore.sh mongo`
  - **Mở GUI Tool:** Terminal in kết quả `mongodump` tạo file `.archive.gz`, khôi phục vào `vietfeed_restore`, xoá collection `articles` (`articles after drop: 0`), khôi phục lại riêng `articles` và bảng so sánh số bản ghi khớp 100% giữa bản gốc và bản phục hồi.
  - **Lời thoại:** "Về sao lưu và khôi phục, vì ứng dụng không đưa nút backup lên giao diện web nên nhóm chuẩn bị script tự động cho cả 4 CSDL. Ở đây em chạy thử với MongoDB: sao lưu nén, xoá sạch bảng bài viết trên bản sao về 0, rồi khôi phục lại và đếm khớp 100% số bản ghi."

#### (c) Quản lý theo nghiệp vụ (`2:15–2:40`, 25 giây)

- **[2:15] Tương tác độc giả: Lưu bài, Đề xuất, Bình luận (15s)**
  - **Thao tác:** Chuyển cửa sổ trình duyệt đăng nhập tài khoản độc giả (`user1@vietfeed.com`), mở một bài viết `/articles/{slug}` → bấm **Lưu bài** (`POST /bookmarks/toggle`), bấm **Đề xuất** (`POST /boosts/toggle`), đăng 1 bình luận ngắn.
  - **Mở GUI Tool:**
    - **MongoDB Compass:** kiểm tra bản ghi mới trong `bookmarks`, `boosts`, `comments`.
    - **RedisInsight (DB 2):** chạy `ZRANGE vietfeed-database-interactions:trending:v1 +inf (0 BYSCORE REV LIMIT 0 5 WITHSCORES` (Q-R04) thấy điểm bài viết tăng.
    - **`cqlsh`:** chạy `SELECT occurred_at, type, user_id FROM vietfeed.activity_by_article_day WHERE article_id = '<article-uuid>' AND activity_day = '<YYYY-MM-DD>' LIMIT 5;` (Q-C02).
  - **Lời thoại:** "Ở nhóm nghiệp vụ đọc báo, khi độc giả lưu bài, đề xuất và bình luận, trạng thái hiện hành được lưu ngay vào MongoDB, bảng tin nổi bật cập nhật điểm trên Redis Sorted Set, còn lịch sử tương tác được đẩy sang Cassandra."

- **[2:30] Hàng đợi kiểm duyệt bình luận (10s)**
  - **Thao tác:** Chuyển lại tài khoản quản trị, mở `/admin/reports?view=queue` → bấm **Chi tiết** một báo cáo mẫu → áp dụng xử lý (ví dụ **Cảnh cáo** + **Ẩn bình luận**).
  - **Mở GUI Tool:** **RedisInsight (DB 2)** chạy `ZREVRANGE vietfeed-database-moderation:queue:v1 0 9 WITHSCORES` (Q-R03) thấy hàng đợi ưu tiên cập nhật; **`cqlsh`** chạy `SELECT occurred_at, type, actor_id, case_version FROM vietfeed.moderation_events_by_case WHERE case_id = <case-uuid>;` (Q-C06).
  - **Lời thoại:** "Khi kiểm duyệt bình luận bị báo cáo, hàng đợi ưu tiên đọc từ Redis Sorted Set, trạng thái xử lý lưu ở MongoDB và chuỗi quyết định được ghi nối đuôi trong Cassandra để đối soát sau này."

#### (d) Chức năng hỗ trợ (`2:40–3:00`, 20 giây)

- **[2:40] Thống kê Dashboard & sức khoẻ nguồn tin (20s)**
  - **Thao tác:** Mở `/admin/dashboard` (lướt nhanh các ô tổng hợp bài viết, người dùng, biểu đồ 30 ngày) rồi mở `/admin/sources/health` xem tình trạng thu thập của từng nguồn báo.
  - **Mở GUI Tool:** **MongoDB Compass** (tab Aggregations trên `articles`) chạy pipeline `$facet` gom nhóm theo chuyên mục và top nguồn (Q-M09); **`cqlsh`** chạy `SELECT started_at, status, error_type FROM vietfeed.source_fetches_by_source_day WHERE source_id = '<source-uuid>' AND day = '<YYYY-MM-DD>' LIMIT 5;` (Q-C09).
  - **Lời thoại:** "Nhóm chức năng hỗ trợ gồm trang thống kê tổng quan dùng MongoDB Aggregation `$facet` để tổng hợp nhiều chỉ số trong một truy vấn, cùng màn hình theo dõi sức khoẻ từng nguồn báo đọc lịch sử thu thập theo ngày từ Cassandra."

---

### Phần 3: Tính năng nâng cao & tối ưu hệ thống (`3:00–5:30`, 150 giây)

- **[3:00] Gần thời gian thực qua Redis Streams & StoryLens polling (30s)**
  - **Thao tác:** Mở một trang Story `GET /stories/{story}` (cho thấy phần bằng chứng từ MongoDB hiện ngay, trang tự gọi định kỳ `GET /stories/{story}/sections` ở tab Network DevTools để cập nhật mục dòng thời gian và đồ thị nguồn).
  - **Mở GUI Tool:**
    - **RedisInsight (DB 2):** chạy `XINFO GROUPS vietfeed-database-stories:events:v1` và `XREVRANGE vietfeed-database-stories:events:v1 + - COUNT 3` (Q-R07) chỉ 2 consumer group `story-timeline-v1` và `story-graph-v1`.
    - **`cqlsh`:** chạy `SELECT occurred_at, aggregate_version, type, article_id FROM vietfeed.story_events_by_story WHERE story_id = <story-uuid>;` (Q-C03).
  - **Lời thoại:** "Bước sang phần kỹ thuật nâng cao. VietFeed không dùng WebSocket đẩy thông báo, mà xử lý gần thời gian thực qua **Redis Streams**: khi có bài mới gắn vào Story, hai consumer group độc lập sẽ chiếu dữ liệu sang dòng thời gian Cassandra và đồ thị Neo4j, trong khi trang web tự hỏi lại trạng thái theo từng phần để hiển thị ngay mà không bắt người đọc chờ."

- **[3:30] Gợi ý & truy vấn đồ thị bằng Neo4j (30s)**
  - **Thao tác:** Giữ trang `/stories/{story}` bên trái (chỉ khối danh sách các tờ báo cùng đưa tin).
  - **Mở GUI Tool:** Trên **Neo4j Browser** (`http://127.0.0.1:7474`), chạy lần lượt 3 câu Cypher:
    1. `Q-N02`: `MATCH (s:Story)<-[:PART_OF]-(a:Article) WITH s, count(a) AS size ORDER BY size DESC LIMIT 1 MATCH (s)<-[:PART_OF]-(a:Article)-[:FROM]->(src:Source) RETURN s.title AS story, src.name AS source, count(DISTINCT a) AS articles ORDER BY articles DESC;`
    2. `Q-N04` (gợi ý Story liên quan qua nguồn chung 2 bước): `MATCH (s:Story)<-[:PART_OF]-(a:Article) WITH s, count(a) AS size ORDER BY size DESC LIMIT 1 MATCH (s)<-[:PART_OF]-(:Article)-[:FROM]->(src:Source)<-[:FROM]-(:Article)-[:PART_OF]->(other:Story) WHERE other <> s RETURN other.title AS related_story, count(DISTINCT src) AS shared_sources, collect(DISTINCT src.name)[0..3] AS via ORDER BY shared_sources DESC LIMIT 5;`
    3. `Q-N05` (`shortestPath` giữa 2 nguồn báo): `MATCH (a:Source), (b:Source) WHERE a.uuid < b.uuid WITH a, b LIMIT 1 MATCH p = shortestPath((a)-[:FROM|PART_OF*..6]-(b)) RETURN a.name, b.name, length(p) AS hops, [n IN nodes(p) | coalesce(n.name, n.title)] AS path;`
  - **Lời thoại:** "Với Neo4j, đồ thị nối các nút `Article`, `Story`, `Source` và `Category` cho phép liệt kê ngay các báo cùng đưa tin một sự kiện đúng như trên giao diện. Ngoài ra, nhóm khai thác thêm truy vấn nhiều bước để gợi ý các Story liên quan qua nguồn chung và tìm đường đi ngắn nhất `shortestPath` giữa hai tờ báo."

- **[4:00] Cache Redis — so sánh thời gian có / không cache (25s)**
  - **Thao tác:** Trên Terminal, chạy lệnh đo thời gian tải Trang chủ `GET /` khi cache đã được làm ấm (`php artisan home:warm`) và ngay sau khi xoá cache DB 1 (kết quả đã đo sẵn để đọc nhanh: `[ĐO TRƯỚC KHI QUAY: có cache … ms vs không cache … ms]`).
  - **Mở GUI Tool:** Mở **RedisInsight (DB 1)** lọc `*home:v2:shared*` chỉ rõ key cache Trang chủ và TTL đang đếm ngược (60–120 giây, dùng cơ chế flexible cache tránh cache stampede).
  - **Lời thoại:** "Để tối ưu tốc độ Trang chủ, VietFeed lưu phần danh sách dùng chung theo từng Ấn bản vào Redis DB 1 và làm ấm định kỳ mỗi phút. Khi đo thực tế trên máy cục bộ, tải trang không có cache mất `[ĐO TRƯỚC KHI QUAY: … ms]`, còn khi đọc từ Redis cache chỉ còn `[ĐO TRƯỚC KHI QUAY: … ms]`."

- **[4:25] Chứng minh Index ESR bằng `explain()` trên MongoDB (25s)**
  - **Thao tác:** Mở một trang chuyên mục `/categories/{slug}` bên trái.
  - **Mở GUI Tool:** Trên **MongoDB Compass** (hoặc `mongosh` chạy phần `Q-M10` trong `scripts/nosql/mongo-queries.js`):
    - Trước (ép không dùng index bằng `.hint({ $natural: 1 })`): `SORT <- COLLSCAN`, quét toàn bộ collection (`[ĐO TRƯỚC KHI QUAY: … document]`, bản đo tham chiếu ngày 11/12 là 4.366 document).
    - Sau (dùng compound index ESR `{ category_id: 1, published_at: -1 }`): `LIMIT <- FETCH <- IXSCAN(category_id_1_published_at_-1)`, chỉ đọc đúng **12 document**, không phải sắp xếp lại trong bộ nhớ.
  - **Lời thoại:** "Để chứng minh tối ưu truy vấn MongoDB, em chạy `explain()` cho trang chuyên mục lấy 12 bài mới nhất. Nếu không có index, MongoDB phải `COLLSCAN` quét toàn bộ hàng nghìn bài và tự sắp xếp; sau khi tạo compound index theo quy tắc ESR `{ category_id: 1, published_at: -1 }`, kế hoạch chuyển sang `IXSCAN` và chỉ đọc đúng 12 document."

- **[4:50] Dừng 1 kho dữ liệu (Neo4j), ứng dụng vẫn chạy & phục hồi (25s)**
  - **Thao tác:** Nói thẳng đây là môi trường 1 node mỗi CSDL, không phải cụm failover; sau đó trình diễn kịch bản ngắt kết nối Neo4j (chạy trước consumer lỗi với `NEO4J_BOLT_PORT=1` hoặc dừng `vietfeed-neo4j` để tạo 1 mục lỗi) → tải lại `/stories/{story}` thấy danh sách bài gốc và dòng thời gian vẫn đọc bình thường, riêng phần đồ thị hiện trạng thái lỗi thân thiện → mở `/admin/processing`, khôi phục Neo4j, bấm **Thử lại** rồi chạy consumer → quay lại `/stories/{story}` thấy đồ thị về `Sẵn sàng`.
  - **Mở GUI Tool:** **RedisInsight (DB 2)** chạy `XLEN vietfeed-database-stories:dead:graph:v1` cho thấy sự kiện lỗi nằm trong dead-letter stream rồi giảm về 0 sau khi bấm **Thử lại**.
  - **Lời thoại:** "Vì chạy cục bộ trên máy cá nhân nên mỗi CSDL chỉ có 1 node đơn lẻ, không phải cụm cluster. Tuy vậy, khi kho phụ như Neo4j tạm gián đoạn, trang Story vẫn mở bình thường với đầy đủ bài viết từ MongoDB và dòng thời gian từ Cassandra; phần đồ thị lỗi được đưa vào hàng đợi xử lý lại ở `/admin/processing`, và chỉ cần bấm Thử lại sau khi Neo4j chạy lại là đồ thị tự phục hồi mà không phải nạp lại bài."

- **[5:15] Biểu đồ benchmark hiệu năng (15s)**
  - **Thao tác:** Mở slide biểu đồ benchmark đo bằng k6/JMeter trên máy demo cục bộ (`[ĐO TRƯỚC KHI QUAY: biểu đồ độ trễ p50 / p95 và RPS cho 20 người dùng đồng thời trên /, /categories/{slug}, /api/live-search]`).
  - **Mở GUI Tool:** —
  - **Lời thoại:** "Cuối phần tối ưu là kết quả đo tải giả lập 20 người dùng đồng thời trên máy cục bộ với k6: độ trễ p95 của Trang chủ đạt `[ĐO TRƯỚC KHI QUAY: … ms]`, trang chuyên mục `[ĐO TRƯỚC KHI QUAY: … ms]` và tìm kiếm nhanh `[ĐO TRƯỚC KHI QUAY: … ms]`, đối chiếu với mục tiêu dưới 300 ms."

---

### Phần 4: Hạn chế & hướng phát triển (`5:30–7:00`, 90 giây)

- **[5:30] Hạn chế hiện tại và lý do (45s)**
  - **Thao tác:** Trình chiếu slide 3 nhóm hạn chế thực tế của hệ thống.
  - **Lời thoại:** "Về hạn chế, thứ nhất, do giới hạn bộ nhớ máy cá nhân nên cả 4 CSDL đều chạy 1 node đơn lẻ — MongoDB chưa dựng Replica Set nên chưa có multi-document transaction mà xử lý bằng cập nhật có điều kiện trên từng document, Cassandra cục bộ chưa bật xác thực CQL và hệ số nhân bản là 1, còn bản Neo4j Community chỉ sao lưu khi tạm dừng. Thứ hai, việc gom nhiều bài viết vào cùng một Story hiện dùng bộ dữ liệu chuẩn bị sẵn chứ chưa tự động phân cụm bài mới theo thời gian thực, và một số nút mở rộng như `Entity` hay `Aspect` trên Neo4j mới dừng ở mức thiết kế. Thứ ba, cập nhật trạng thái đang dùng cơ chế hỏi định kỳ kết hợp Redis Streams chứ chưa đẩy tức thời qua WebSocket."

- **[6:15] Hướng phát triển phiên bản sau & kết thúc (45s)**
  - **Thao tác:** Trình chiếu slide lộ trình phiên bản tiếp theo và slide cảm ơn.
  - **Lời thoại:** "Trong phiên bản sau, nhóm định hướng triển khai cụm nhiều node có chịu lỗi cho từng CSDL; xây dựng bộ phân cụm tin tức tự động theo ngữ nghĩa và mở rộng đồ thị Neo4j sang `Entity`, `Aspect` cùng gợi ý cá nhân hoá theo Gu đọc ngay trên Trang chủ; đồng thời bổ sung WebSocket cho cập nhật tức thời và hoàn thiện quy trình đánh giá chất lượng tóm tắt có biên tập viên duyệt. Phần demo VietFeed của nhóm em xin dừng tại đây, cảm ơn cô và các bạn đã lắng nghe!"

---

## 3. Chuẩn bị trước khi quay

### 3.1. Khởi động hạ tầng cục bộ & nạp dữ liệu sạch

> Không bao giờ chạy `migrate:fresh` hay `db:wipe` trên MongoDB dev (`docs/database/nosql-local.md`). Tất cả biến môi trường lấy từ `.env` (mẫu tại `.env.example`); không ghi mật khẩu thật vào slide hay lịch sử terminal.

```bash
# 1. Khởi động 4 container NoSQL cục bộ và chờ khoẻ mạnh (docker-compose.yml, README.md)
docker compose up -d && ./scripts/nosql/health.sh --wait 120

# 2. Bảo đảm APP_NAME=VietFeed trong .env để tiền tố Redis khớp "vietfeed-database-" (config/database.php)
php artisan config:clear

# 3. Tạo index MongoDB và toàn bộ bảng Cassandra (README.md, docs/database/nosql-local.md)
php artisan migrate --force
php artisan storylens schema
php artisan interactions schema
php artisan reading-pass schema
php artisan moderation:audit schema
php artisan sources:history-manage bootstrap
php artisan rbac:audit schema

# 4. Seed chuyên mục, nguồn báo, tài khoản mẫu và dữ liệu kiểm duyệt (database/seeders/DatabaseSeeder.php, UserSeeder.php, ModerationDemoSeeder.php)
php artisan db:seed --force
php artisan db:seed --class=ModerationDemoSeeder

# 5. Nạp dữ liệu StoryLens và kéo thêm bài báo mới (README.md, docs/database/nosql-local.md)
php artisan storylens ingest
php artisan feeds:fetch
php artisan home:warm

# 6. Chạy ứng dụng + queue + scheduler (AGENTS.md, routes/console.php)
composer run dev
# (hoặc mở 3 tab riêng: php artisan serve | php artisan queue:listen --tries=1 --timeout=0 | php artisan schedule:work)
```

- **Tài khoản cần đăng nhập sẵn trên 2 profile trình duyệt (hoặc 1 cửa sổ thường + 1 ẩn danh):**
  - **Super Admin:** `admin@vietfeed.com` — mật khẩu dev cục bộ xem trong `database/seeders/UserSeeder.php`.
  - **Admin phụ (để sửa quyền ở `[1:15]`):** `mod-admin@vietfeed.test` — mật khẩu dev cục bộ xem trong `database/seeders/ModerationDemoSeeder.php`.
  - **Độc giả đã xác minh email (cho `[2:15]`):** `user1@vietfeed.com` — mật khẩu xem trong `database/seeders/UserSeeder.php`.
- **Trạng thái dữ liệu cần kiểm tra trước khi bấm quay:**
  - Chạy `php artisan storylens inspect --section=graph` (`docs/demo/storylens-progressive-rendering.md`) để lấy sẵn `<story-uuid>` có đủ timeline (Cassandra) và graph (Neo4j), kiểm tra mở được `/stories/<story-uuid>`.
  - Kiểm tra có ít nhất 1 báo cáo đang chờ tại `/admin/reports?view=queue` (do `ModerationDemoSeeder` tạo sẵn trên bài `/articles/bai-viet-demo-kiem-duyet`) và 1 nguồn có lịch sử thu thập tại `/admin/sources/health`.
  - Mở sẵn 1 tab terminal đã `export REDISCLI_AUTH="$REDIS_PASSWORD"` (đọc từ `.env`, không gõ mật khẩu trực tiếp trên màn hình) để chạy `scripts/nosql/backup-restore.sh` (`scripts/nosql/backup-restore.sh`).

### 3.2. Kết nối 4 GUI Tool (cổng từ `docker-compose.yml`)

> Lưu ý: các cổng dưới đây là mặc định trong `docker-compose.yml` (chỉ lắng nghe `127.0.0.1`). Kiểm tra file `.env` vì `MONGO_PORT` (cũng như `CASSANDRA_PORT`, `NEO4J_BOLT_PORT`, `REDIS_PORT`) có thể đã được ghi đè trên máy của bạn (`config/nosql.php`, `config/database.php`).

| GUI Tool | Địa chỉ kết nối | Xác thực (chỉ dùng tên biến env trong `.env`) | Ghi chú mở sẵn tab |
|---|---|---|---|
| **MongoDB Compass** | `mongodb://127.0.0.1:${MONGO_PORT:-27017}/?authSource=admin` | `MONGO_ROOT_USER` / `MONGO_ROOT_PASSWORD`, DB `MONGO_DB` (`vietfeed`) | Mở sẵn tab `users`, `categories`, `articles` (dán sẵn query `Q-M04`, `Q-M09`, `Q-M10`), `bookmarks` (`scripts/nosql/mongo-queries.js`) |
| **RedisInsight** | `127.0.0.1:${REDIS_PORT:-6379}` | Password = `REDIS_PASSWORD` | Tạo/mở sẵn 3 tab: **DB 0** (session), **DB 1** (cache `*home:v2:shared*`), **DB 2** (`nosql`: trending, moderation queue, stream `stories:events:v1`) (`config/database.php`, `scripts/nosql/redis-queries.redis`) |
| **`cqlsh` (hoặc DataStax Studio)** | `docker exec -it vietfeed-cassandra cqlsh` (hoặc `127.0.0.1:${CASSANDRA_PORT:-9042}`) | Không bật xác thực cục bộ (chỉ loopback, `docker-compose.yml`) | Dán sẵn các lệnh `SELECT` với `<story-uuid>`, `<article-uuid>`, `<case-uuid>`, `<source-uuid>` thật (`scripts/nosql/cassandra-queries.cql`) |
| **Neo4j Browser** | `http://127.0.0.1:${NEO4J_HTTP_PORT:-7474}` (Bolt `bolt://127.0.0.1:${NEO4J_BOLT_PORT:-7687}`) | `NEO4J_USER` / `NEO4J_PASSWORD` | Lưu sẵn 3 lệnh Cypher `Q-N02`, `Q-N04`, `Q-N05` vào Favorites (`scripts/nosql/neo4j-queries.cypher`) |

### 3.3. Bố cục màn hình khi quay

- Độ phân giải `1920×1080`, ẩn thanh bookmark và tắt thông báo hệ điều hành.
- **Nửa trái (50%):** Trình duyệt VietFeed (phóng to 110% để chữ rõ).
- **Nửa phải (50%):** Xếp chồng gọn 4 cửa sổ (MongoDB Compass, RedisInsight, Neo4j Browser, Terminal chạy `cqlsh` & script) và chuyển nhanh bằng phím tắt `Alt+Tab`.

### 3.4. Quy trình đo trước các số liệu `[ĐO TRƯỚC KHI QUAY]` (không bịa số)

1. **Đo thời gian Trang chủ có cache vs không cache (`[4:00]`):** (`app/Content/HomeEdition.php`, `config/cache.php`)
   ```bash
   # Lần 1 — có cache (làm ấm sẵn rồi đo 5 lần, lấy trung vị):
   php artisan home:warm
   for i in 1 2 3 4 5; do curl -o /dev/null -s -w "warm #$i: %{time_total}s\n" http://127.0.0.1:8000/; done

   # Lần 2 — không có cache (xoá riêng Redis DB 1 cache, KHÔNG đụng DB 0 hay DB 2, rồi đo ngay):
   docker exec -e REDISCLI_AUTH="$REDIS_PASSWORD" vietfeed-redis redis-cli -n 1 FLUSHDB
   curl -o /dev/null -s -w "cold: %{time_total}s\n" http://127.0.0.1:8000/
   php artisan home:warm   # làm ấm lại sau khi đo
   ```
2. **Đo benchmark 20 người dùng đồng thời cho NFR-08 (`[5:15]`):** (`docs/report/nfr-backup-tests.md`)
   - Cài **k6** (hoặc JMeter), chạy thử trên máy demo cục bộ khi đã `php artisan home:warm` và `php artisan serve` (nhớ nâng tạm rate limit hoặc chọn thời lượng ngắn trong giới hạn `throttle` ở `routes/web.php`, ghi rõ điều kiện đo trên slide):
   ```bash
   # Ví dụ chạy k6 20 VU trong 30 giây vào 3 endpoint công khai, xuất tóm tắt p50/p95 & req/s
   k6 run --vus 20 --duration 30s - <<'EOF'
   import http from 'k6/http';
   export default function () {
     http.get('http://127.0.0.1:8000/');
     http.get('http://127.0.0.1:8000/categories/the-gioi');
     http.get('http://127.0.0.1:8000/api/live-search?q=kinh+te');
   }
   EOF
   ```
   - Chụp màn hình bảng `http_req_duration` (`med` = p50, `p(95)` = p95) và dựng biểu đồ cột đưa vào slide `[5:15]`.
3. **Chạy trước kiểm chứng `Q-M10` (`[4:25]`):** chạy `./scripts/nosql/run-queries.sh mongo` (`scripts/nosql/mongo-queries.js`) để ghi nhận chính xác tổng số document của collection `articles` trên máy quay hiện tại.

---

## 4. Phương án dự phòng (nếu gặp lỗi khi quay)

| Sự cố có thể xảy ra | Cách xử lý nhanh |
|---|---|
| `schedule:work` cập nhật Cassandra/Neo4j chậm hơn 5–10 giây khi đang quay `[2:15]` hoặc `[3:00]` | Chạy tay 1 lệnh consumer trong terminal ẩn: `php artisan interactions consume --consumer=demo --limit=100` hoặc `php artisan storylens consume --section=timeline --consumer=demo --limit=100` (`docs/database/nosql-local.md`). |
| Kịch bản mô phỏng lỗi Neo4j ở `[4:50]` tốn quá nhiều thời gian chờ 5 lần thử lại | Tạo sẵn 1 mục DLQ trước khi bấm quay theo đúng 5 vòng lặp `NEO4J_BOLT_PORT=1 STORY_RETRY_MS=1 php artisan storylens consume --section=graph --consumer=demo-fault --limit=10` (`docs/demo/storylens-progressive-rendering.md`), khi quay chỉ cần mở `/stories/{story}` → `/admin/processing` → bấm **Thử lại** → chạy consumer khôi phục. |
| `./scripts/nosql/backup-restore.sh mongo` chạy chậm do máy yếu | Quay riêng clip terminal chạy `backup-restore.sh mongo` rồi cắt ghép gọn 15 giây (hiện rõ lệnh, dòng `articles after drop: 0`, và bảng đếm khớp 100%). |
| Trang `/admin/categories` không cho xoá chuyên mục | Chỉ xoá đúng chuyên mục `demo-nosql` vừa tạo (chưa có bài viết hay nguồn nào gắn vào; `docs/API.md` mục 7.2). |
| Mất mạng phòng quay làm `feeds:fetch` hoặc ảnh báo ngoài không tải được | Không chạy `feeds:fetch` trong lúc quay; toàn bộ dữ liệu bài viết, StoryLens và kiểm duyệt đã có sẵn cục bộ trong Docker volumes (`docs/demo/runbook.md`). |

---

## 5. Ghi chú nguồn đối chiếu trong repo

- **Khung thời lượng & tiêu chí chấm (Chương 5–6, TC 5–9):** `template-demo.txt` (mẫu kịch bản demo 5–7 phút của giảng viên).
- **Tổng quan, kiến trúc & câu lệnh khởi tạo:** `README.md`, `AGENTS.md`, `docs/architecture/project-flow.md`, `docs/architecture/database-feature-map.md`.
- **Thuật ngữ sản phẩm giao tiếp với người xem:** `CONTEXT.md` (Trang chủ, Tin mới nhất, Ấn bản Việt Nam/Quốc tế, Lịch sử đọc, Gu đọc).
- **Danh mục route, phân quyền & RBAC:** `routes/web.php`, `routes/api.php`, `app/Authorization/Permissions.php`, `docs/API.md`, `docs/gates/README.md`.
- **Cấu hình cổng, prefix & biến môi trường:** `docker-compose.yml`, `config/nosql.php`, `config/database.php`, `config/cache.php`, `config/session.php`, `.env.example`, `app/Content/HomeEdition.php`.
- **Bộ 35 truy vấn, NFR, backup/restore & kịch bản lỗi:** `docs/report/access-patterns.md`, `docs/report/nfr-backup-tests.md`, `scripts/nosql/mongo-queries.js`, `scripts/nosql/cassandra-queries.cql`, `scripts/nosql/neo4j-queries.cypher`, `scripts/nosql/redis-queries.redis`, `scripts/nosql/backup-restore.sh`, `docs/demo/failure-scenarios.md`, `docs/demo/storylens-progressive-rendering.md`, `docs/demo/moderation-demo.md`, `docs/database/nosql-local.md`.
- **Tài khoản seed cục bộ & lịch chạy nền:** `database/seeders/DatabaseSeeder.php`, `database/seeders/UserSeeder.php`, `database/seeders/ModerationDemoSeeder.php`, `routes/console.php`, `app/Console/Commands/StreamsWork.php`.
