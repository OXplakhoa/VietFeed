# VietFeed — Mẫu truy cập dữ liệu (Access Patterns) và bộ truy vấn

> Dùng cho báo cáo đồ án NoSQL: mục **3.6 Access Patterns**, **4.11 Ma trận AP → thiết kế** và
> **Chương 5 Truy vấn trên GUI Tool** của template SRS/SDS. Mọi tên collection, bảng CQL, nhãn
> Neo4j và key Redis dưới đây lấy từ code đang chạy, không phải bản thiết kế dự kiến.
>
> NFR, 3V, backup/restore và test case: [`nfr-backup-tests.md`](nfr-backup-tests.md).
>
> Câu lệnh nằm trong [`scripts/nosql/`](../../scripts/nosql/). **Chỉ chạy trên môi trường dev
> local** (Mongo `vietfeed`, keyspace `vietfeed`, Redis DB 2), không chạy trên production.

## 1. Bảng mẫu truy cập (mục 3.6)

Cột **Trạng thái**: `app` = ứng dụng đang dùng đúng truy vấn này; `báo cáo` = truy vấn bổ sung
cho báo cáo/demo trên cấu trúc dữ liệu có sẵn, ứng dụng chưa gọi.

| Mã | Mẫu truy cập | Loại | Tham số | Tần suất | Độ trễ mục tiêu | Nhất quán | CSDL | Trạng thái |
|---|---|---|---|---|---|---|---|---|
| AP-01 | Xem chi tiết bài viết theo slug | Đọc | `slug` | Rất cao | < 50 ms | Eventual (cache) | MongoDB + Redis | app |
| AP-02 | Danh sách bài theo chuyên mục, mới nhất trước, phân trang 12 | Đọc | `category_id`, trang | Rất cao | < 100 ms | Eventual | MongoDB | app |
| AP-03 | Trang chủ: bài mới nhất từ nguồn/chuyên mục đang bật (cá nhân hoá theo sở thích) | Đọc | danh sách `source_id`, `category_id` | Rất cao | < 150 ms | Eventual | MongoDB | app |
| AP-04 | Tìm kiếm nhanh theo tiêu đề (live search, tối đa 6 kết quả) | Đọc | chuỗi `q` | Cao | < 200 ms | Eventual | MongoDB (+ dịch vụ xếp hạng) | app |
| AP-05 | Chống trùng bài khi kéo RSS (upsert theo `original_url`) | Ghi | `original_url` | Cao (mỗi 30 phút × nguồn) | < 20 ms/bài | Strong (unique index) | MongoDB | app |
| AP-06 | Bật/tắt bookmark, liệt kê bookmark của user | Đọc/Ghi | `user_id`, `article_id` | Cao | < 50 ms | Strong (unique `user_id+article_id`) | MongoDB | app |
| AP-07 | Bình luận của một bài, mới nhất trước, kèm trả lời | Đọc/Ghi | `article_id` | Cao | < 100 ms | Strong | MongoDB | app |
| AP-08 | Đăng nhập: tìm user theo email / Google ID; kiểm quyền theo role | Đọc | `email` hoặc `google_id` | Cao | < 20 ms | Strong | MongoDB | app |
| AP-09 | Phiên đăng nhập, cache trang, hàng đợi job, giới hạn tần suất | Đọc/Ghi | session id, key | Rất cao | < 5 ms | Có thể mất (dựng lại được) | Redis | app |
| AP-10 | Top 10 bài đang nóng (ticker, trending) | Đọc | — | Rất cao | < 10 ms | Eventual | Redis Sorted Set | app |
| AP-11 | Cập nhật điểm nóng khi có bookmark/boost (nguyên tử, không đếm trùng) | Ghi | `article_id`, `event_id` | Cao | < 10 ms | Idempotent (Lua) | Redis | app |
| AP-12 | Hạn mức Reading Pass: còn mở khoá được bao nhiêu bài trong cửa sổ | Đọc/Ghi | `user_id` | Cao | < 10 ms | Strong trên 1 key (Lua) | Redis + MongoDB ledger | app |
| AP-13 | Hàng đợi kiểm duyệt theo mức ưu tiên | Đọc | — | Trung bình | < 10 ms | Eventual (dựng lại từ Mongo) | Redis Sorted Set | app |
| AP-14 | Lịch sử đọc của user theo tháng, mới nhất trước | Đọc/Ghi | `user_id`, `year_month` | Cao | < 50 ms | Eventual | Cassandra | app |
| AP-15 | Hoạt động (bookmark/boost) của một bài trong một ngày | Đọc | `article_id`, `activity_day` | Trung bình | < 50 ms | Eventual | Cassandra | app |
| AP-16 | Diễn biến của một Story theo thời gian (StoryLens timeline) | Đọc | `story_id` | Trung bình | < 50 ms | Eventual | Cassandra | app |
| AP-17 | Sức khoẻ một nguồn RSS trong một ngày (các lần fetch, lỗi) | Đọc | `source_id`, `day` | Thấp (admin) | < 100 ms | Eventual | Cassandra | app |
| AP-18 | Chuỗi quyết định của một ca kiểm duyệt (audit) | Đọc | `case_id` | Thấp (admin) | < 100 ms | Eventual | Cassandra | app |
| AP-19 | Các nguồn báo cùng đưa tin một Story, mỗi nguồn bao nhiêu bài | Đọc | `story_id` | Trung bình | < 100 ms | Eventual | Neo4j | app |
| AP-20 | Story liên quan: Story khác có chung nguồn/chuyên mục (2 bước quan hệ) | Đọc | `story_id` | Trung bình | < 200 ms | Eventual | Neo4j | báo cáo |
| AP-21 | Thống kê admin: số bài theo chuyên mục, theo nguồn | Đọc | — | Thấp | < 500 ms | Eventual | MongoDB aggregation | app |
| AP-22 | Thông báo sự kiện xử lý Story (pipeline nền, thử lại, dead-letter) | Ghi/Đọc | stream, consumer group | Cao | < 50 ms | At-least-once | Redis Stream | app |

## 2. Lý do chọn CSDL theo AP (mục 4.2, rút gọn)

| Nhóm AP | CSDL | Lý do | Phương án loại |
|---|---|---|---|
| AP-01…08, AP-21 | MongoDB | Bài viết, user, nguồn có thuộc tính thay đổi (bản JP/VN, snapshot nguồn); đọc trọn 1 document; unique index chống trùng | RDBMS: nhiều bảng + JOIN cho mỗi trang |
| AP-09…13, AP-22 | Redis | Độ trễ < 10 ms, TTL sẵn có, Sorted Set xếp hạng, Lua nguyên tử, Stream có consumer group | Mongo: phải tự làm TTL, xếp hạng và hàng đợi |
| AP-14…18 | Cassandra | Ghi nối đuôi theo thời gian, truy vấn luôn theo 1 partition (user/tháng, bài/ngày, story) | Mongo: index phình theo thời gian, xoá lịch sử tốn kém |
| AP-19, AP-20 | Neo4j | Duyệt quan hệ Article–Story–Source–Category nhiều bước | Mongo `$graphLookup` chậm khi sâu và khó đọc |

## 3. Ma trận AP → thiết kế → truy vấn (mục 4.11 + 3.8)

| AP | Cấu trúc đáp ứng | Truy vấn trong `scripts/nosql/` |
|---|---|---|
| AP-01 | `articles` + index `{slug: 1}` (thêm trong PR này) | Q-M01 |
| AP-02 | `articles` + index `{category_id: 1, published_at: -1}` (ESR: Equality → Sort) | Q-M02, Q-M10 (explain) |
| AP-03 | `articles` lọc `$in` + sort `published_at` | Q-M03 |
| AP-04 | `articles` regex tiêu đề (dịch vụ xếp hạng là phần mở rộng) | Q-M04 |
| AP-05 | `articles` unique `original_url` | Q-M05 |
| AP-06 | `bookmarks` unique `{user_id, article_id}`, `{user_id, created_at: -1}` | Q-M06, Q-M08 |
| AP-07 | `comments` `{article_id: 1, created_at: -1}`, `{parent_id: 1}` | Q-M07 |
| AP-08 | `users` unique `email`, sparse unique `google_id` | Q-M01b |
| AP-09 | `vietfeed-database-*` (session/cache/queue), `throttle` key có TTL | Q-R01, Q-R02 |
| AP-10 | ZSET `interactions:trending:v1` | Q-R04 |
| AP-11 | Lua `ZINCRBY` + key khoá `interactions:trending:v1:lock` | Q-R06 |
| AP-12 | `reading-pass:v1:u:{user}:w` (ZSET cửa sổ) + `article_unlocks` | Q-R05 |
| AP-13 | ZSET `moderation:queue:v1` + HASH `moderation:queue:v1:meta` | Q-R03 |
| AP-14 | `reads_by_user_month` PK `((user_id, year_month), read_at, article_id)` | Q-C01, Q-C05 |
| AP-15 | `activity_by_article_day` PK `((article_id, activity_day), occurred_at, event_id)` | Q-C02 |
| AP-16 | `story_events_by_story` PK `((story_id), occurred_at, event_id)` | Q-C03 |
| AP-17 | `source_fetches_by_source_day` PK `((source_id, day), started_at, attempt_id)` | Q-C04 |
| AP-18 | `moderation_events_by_case` PK `((case_id), occurred_at, event_id)` | Q-C06 |
| AP-19 | `(:Article)-[:PART_OF]->(:Story)`, `(:Article)-[:FROM]->(:Source)` | Q-N02 |
| AP-20 | thêm `(:Article)-[:IN]->(:Category)` | Q-N04, Q-N05 |
| AP-21 | `articles` `$group` + `$lookup categories` | Q-M09 |
| AP-22 | Stream `stories:events:v1`, group `story-graph-v1`, dead-letter `stories:dead:graph:v1` | Q-R07 |

## 4. Bộ truy vấn (Chương 5.4–5.5)

Tổng cộng 35 truy vấn: 18 cơ bản, 17 nâng cao; hệ nào cũng có cả hai loại (template yêu cầu tối thiểu 10 + 10).

| Mã | Yêu cầu (lời người dùng) | CSDL | Loại | AP |
|---|---|---|---|---|
| Q-M01 | Mở một bài viết theo đường dẫn | MongoDB | Cơ bản | AP-01 |
| Q-M01b | Tìm tài khoản theo email, chỉ lấy tên và vai trò | MongoDB | Cơ bản | AP-08 |
| Q-M02 | 12 bài mới nhất của chuyên mục X, trang 2 | MongoDB | Cơ bản | AP-02 |
| Q-M03 | Bài mới nhất từ các nguồn đang bật | MongoDB | Cơ bản | AP-03 |
| Q-M04 | Tìm bài có tiêu đề chứa "kinh tế" | MongoDB | Cơ bản | AP-04 |
| Q-M05 | Thêm / sửa / xoá một nguồn tin (CRUD trên `sources`) | MongoDB | Cơ bản | AP-05 |
| Q-M06 | Bookmark mới nhất của một user | MongoDB | Cơ bản | AP-06 |
| Q-M07 | Bình luận gốc và số trả lời của một bài | MongoDB | Nâng cao (`$lookup`) | AP-07 |
| Q-M08 | Bookmark của user kèm tiêu đề bài | MongoDB | Nâng cao (`$lookup`, `$unwind`, `$project`) | AP-06 |
| Q-M09 | Dashboard: số bài theo chuyên mục và top nguồn trong một lần gọi | MongoDB | Nâng cao (`$facet`, `$group`) | AP-21 |
| Q-M10 | Chứng minh index: explain() trước/sau khi tạo index ESR | MongoDB | Nâng cao (explain, IXSCAN) | AP-02 |
| Q-M11 | Tăng số lần lỗi liên tiếp của một nguồn RSS nguyên tử, trả về bản sau cập nhật | MongoDB | Nâng cao (atomic `findOneAndUpdate`) | AP-17 |
| Q-C01 | 20 bài user đã đọc trong tháng | Cassandra | Cơ bản | AP-14 |
| Q-C02 | Hoạt động của một bài trong ngày | Cassandra | Cơ bản | AP-15 |
| Q-C03 | Diễn biến của một Story | Cassandra | Cơ bản | AP-16 |
| Q-C04 | Bài đọc trong khoảng thời gian (range trên clustering key) | Cassandra | Nâng cao | AP-14 |
| Q-C05 | Ghi lịch sử có TTL, kiểm tra `TTL()` | Cassandra | Nâng cao (TTL) | AP-14 |
| Q-C06 | Chuỗi quyết định kiểm duyệt của một ca | Cassandra | Cơ bản | AP-18 |
| Q-C07 | Ghi sự kiện không trùng bằng lightweight transaction (`IF NOT EXISTS`) | Cassandra | Nâng cao (LWT) | AP-16 |
| Q-C08 | Ghi một sự kiện vào hai bảng cùng lúc (logged batch) | Cassandra | Nâng cao (BATCH) | AP-15 |
| Q-C09 | Sức khoẻ nguồn RSS trong ngày | Cassandra | Cơ bản | AP-17 |
| Q-N01 | Đếm node theo nhãn | Neo4j | Cơ bản | — |
| Q-N02 | Nguồn cùng đưa tin một Story | Neo4j | Cơ bản | AP-19 |
| Q-N03 | Tạo ràng buộc duy nhất `uuid` cho các nhãn | Neo4j | Cơ bản (constraint) | — |
| Q-N04 | Story liên quan qua nguồn chung (2 bước) | Neo4j | Nâng cao (nhiều bước) | AP-20 |
| Q-N05 | Đường ngắn nhất giữa hai nguồn báo | Neo4j | Nâng cao (`shortestPath`) | AP-20 |
| Q-N06 | PROFILE truy vấn AP-19 để xem có dùng index | Neo4j | Nâng cao (PROFILE) | AP-19 |
| Q-R01 | Phiên/cache: đặt key có hạn, xem TTL | Redis | Cơ bản | AP-09 |
| Q-R02 | Đếm giới hạn tần suất (INCR + EXPIRE) | Redis | Cơ bản | AP-09 |
| Q-R03 | Xem hàng đợi kiểm duyệt theo ưu tiên | Redis | Cơ bản | AP-13 |
| Q-R04 | Top 10 bài nóng | Redis | Nâng cao (Sorted Set) | AP-10 |
| Q-R05 | Cửa sổ Reading Pass của user | Redis | Nâng cao (Sorted Set theo thời gian) | AP-12 |
| Q-R06 | Cộng điểm nóng nguyên tử, chống trùng bằng Lua | Redis | Nâng cao (`EVAL`) | AP-11 |
| Q-R07 | Stream sự kiện Story: consumer group, pending, dead-letter | Redis | Nâng cao (Stream) | AP-22 |
| Q-R08 | MULTI/EXEC: cập nhật hai key trong một giao dịch | Redis | Nâng cao (MULTI/EXEC) | AP-10 |

## 5. Ghi chú trung thực cho báo cáo

- **Index bài viết (AP-01, AP-02):** trước PR này collection `articles` chỉ có unique
  `original_url`. Mở bài theo `slug` và trang chuyên mục đều quét toàn collection (`COLLSCAN`,
  sort trong bộ nhớ). PR thêm migration tạo `{slug: 1}` và `{category_id: 1, published_at: -1}`;
  Q-M10 chụp explain() trước và sau làm minh chứng.
- **Neo4j:** đồ thị hiện có bốn nhãn `Story`, `Article`, `Source`, `Category` và ba quan hệ
  `PART_OF`, `FROM`, `IN` (do StoryLens chiếu sang). `Entity`, `Aspect`, `INTERESTED_IN` trong
  `docs/architecture/database-feature-map.md` là thiết kế dự kiến, chưa có trong code.
- **Cassandra:** keyspace dùng `SimpleStrategy`, RF = 1, một node (máy dev 8 GB). Q-C05, Q-C07,
  Q-C08 ghi vào bảng nháp `report_demo_events` để không đụng dữ liệu ứng dụng.
- **Redis:** key thật có tiền tố `vietfeed-database-` (từ `APP_NAME`) và nằm ở DB 2 (`nosql`);
  cache ở DB 1, session/queue ở DB 0. Q-R01, Q-R02, Q-R08 dùng key `report:*` riêng.

## 6. Kết quả chạy thử trên dev local (2026-12-11)

Chạy `scripts/nosql/run-queries.sh mongo|cassandra|neo4j|redis` trên stack `docker-compose.yml`
(Mongo 4.366 bài, Cassandra 11 bảng, Neo4j 15 node, Redis DB 2). Tất cả 35 truy vấn chạy
không lỗi.

| Kiểm chứng | Trước | Sau |
|---|---|---|
| Q-M10 trang chuyên mục (AP-02) | `SORT <- COLLSCAN`, đọc 4.366 document | `LIMIT <- FETCH <- IXSCAN(category_id_1_published_at_-1)`, đọc 12 document, không sort trong bộ nhớ |
| Q-M10 mở bài theo slug (AP-01) | `COLLSCAN`, đọc 4.366 document | `FETCH <- IXSCAN(slug_1)`, đọc 1 document |
| Q-C07 LWT | lần 1 `[applied] = True` | lần 2 `[applied] = False` kèm dòng đang có (chạy lại script thì cả hai là `False`) |
| Q-C05 TTL | `TTL(type)` = 7.776.000 giây (90 ngày) | — |
| Q-R06 Lua chống trùng | lần 1 trả điểm mới `5` | lần 2 trả `duplicate`, điểm giữ nguyên |
| Q-N04 Story liên quan | 1 Story liên quan, chung 2 nguồn | — |
| Q-N05 shortestPath | 2 nguồn nối nhau qua 4 bước | — |

Dữ liệu dev còn mỏng: `activity_by_article_day`, `moderation_events_by_case`,
`story_events_by_story` và hàng đợi kiểm duyệt đang rỗng nên Q-C02, Q-C03, Q-C06, Q-R03 trả 0
dòng. Khi chụp ảnh cho báo cáo, chạy sau khi đã thao tác bookmark/boost, báo cáo bình luận và
chạy StoryLens để có dữ liệu.

Q-C05/Q-C07/Q-C08 để lại bảng nháp `report_demo_events*`; xoá khi không cần:
`DROP TABLE vietfeed.report_demo_events; DROP TABLE vietfeed.report_demo_events_by_type;`
