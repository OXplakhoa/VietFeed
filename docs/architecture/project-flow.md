# VietFeed chạy như thế nào

VietFeed là trang đọc tin. Nó gom bài từ RSS của các báo, chia theo chuyên mục và **Story** (nhiều bài cùng một sự kiện), rồi luôn dẫn người đọc về bài gốc của tòa soạn.

## 1. Bức tranh tổng thể

```mermaid
flowchart LR
  RSS[(RSS các báo)] -->|feeds:fetch mỗi 30'| L[Laravel app]
  U((Người đọc)) -->|HTTPS| CF[Cloudflare Tunnel] --> C[Caddy] --> L
  L <--> M[(MongoDB<br/>dữ liệu chính)]
  L <--> R[(Redis<br/>phiên, cache, queue, streams)]
  L --> CA[(Cassandra<br/>lịch sử, timeline, audit)]
  L --> N[(Neo4j<br/>đồ thị Story)]
  L -->|tìm kiếm| S[vietfeed-search<br/>127.0.0.1:8091]
  S <--> MS[(Mongo vietfeed_demo_search<br/>chỉ mục BM25)]
  L -->|thanh toán| ST[Stripe test]
```

| Kho | Giữ gì | Nếu kho này hỏng |
|---|---|---|
| **MongoDB** | bài viết, nguồn, chuyên mục, user, bookmark, boost, comment, Story, sổ mở khoá | site ngừng hoạt động (kho chính) |
| **Redis** | phiên đăng nhập, cache trang chủ, hàng đợi job, Redis Streams, token API, cửa sổ Reading Pass | thao tác vẫn thành công, sự kiện được phát lại sau |
| **Cassandra** | lịch sử đọc, timeline Story, lịch sử lấy feed, nhật ký kiểm duyệt và phân quyền | phần đó hiện "tạm thời không khả dụng" |
| **Neo4j** | đồ thị Story → bài → nguồn | phần đồ thị hiện trạng thái lỗi, trang vẫn mở được |
| **vietfeed-search** | chỉ mục BM25/TF-IDF, dựng lại mỗi giờ | tự quay về tìm LIKE cũ |

## 2. Lấy tin: RSS → bài viết

```mermaid
sequenceDiagram
  participant Sch as Scheduler
  participant F as FetchFeeds
  participant I as FeedIngestionService
  participant DB as MongoDB
  participant Q as Queue (Redis)
  Sch->>F: feeds:fetch (mỗi 30 phút)
  F->>I: từng Source đang bật
  I->>I: đọc RSS 2.0 / RDF (Nhật), giải mã entity, chuẩn hoá link
  I->>DB: updateOrCreate theo original_url (không trùng bài)
  I->>Q: MeasureReadingTime (VN)
  I->>Q: FetchArticleImage (queue images, lấy og:image khi RSS không kèm ảnh)
  I->>DB: ghi lịch sử lấy feed (Cassandra) → /admin/sources/health
```

- Khoá chống trùng bài là `original_url`. Slug tạo từ tiêu đề; tiêu đề tiếng Nhật không có chữ Latin nên slug thành `bai-viet-xxxx`.
- Ảnh: lấy từ RSS (enclosure, `media:content`, `<img>`). Nếu RSS không có thì chạy job đọc `og:image`, chỉ với các host trong `config/article_images.php`. Bài không có ảnh nào sẽ hiện khung chữ "VietFeed".

## 3. Một request trang đi qua đâu

```mermaid
flowchart LR
  Req[GET /] --> MW[Middleware web:<br/>phiên Redis · Ấn bản → ngôn ngữ · kiểm tra bị cấm]
  MW --> HC[HomeController]
  HC --> Cache{cache trang chủ<br/>theo Ấn bản?}
  Cache -- có --> View[Blade + JS]
  Cache -- chưa --> Q[(Mongo)] --> View
```

- **Ấn bản** gồm `viet_nam`, `quoc_te` và `nhat_ban`. Ấn bản quyết định nguồn báo được hiện và ngôn ngữ giao diện (vi, en, ja; bản dịch trong `lang/*.json`). Lựa chọn lưu ở tài khoản, nếu chưa đăng nhập thì lưu ở cookie.
- `home:warm` dựng sẵn cache trang chủ mỗi phút, nên người đọc hầu như không phải chờ truy vấn.

## 4. Bookmark / Boost → Streams → thống kê

```mermaid
sequenceDiagram
  participant B as Trình duyệt
  participant T as InteractionToggle
  participant M as MongoDB
  participant RS as Redis Stream
  participant W as streams:work core
  B->>T: POST /boosts/toggle
  T->>M: tạo/xoá membership (khoá tự nhiên user+bài)
  T->>RS: publish sự kiện BOOSTED / UNBOOSTED
  T-->>B: { action, count }
  W->>RS: đọc theo consumer group
  W->>W: Trending (Redis ZSET) + hoạt động (Cassandra)
```

Nếu Redis lỗi, thao tác vẫn thành công vì Mongo là nguồn sự thật. Lệnh `interactions reemit` phát lại sự kiện bị lỡ. Các consumer chạy trong lệnh `streams:work {core|history|projections}`: mỗi nhóm một tiến trình, khởi động lại mỗi phút.

## 5. StoryLens

```mermaid
flowchart LR
  A[Bài được gắn vào Story] --> E[sự kiện story.article_added]
  E --> P1[projection timeline → Cassandra]
  E --> P2[projection graph → Neo4j]
  E --> BR[Brief: trích câu từ các bài nguồn]
  P1 & P2 & BR --> API[/stories/id/sections JSON/]
  API --> Page[Trang Story tự cập nhật]
```

Brief chỉ dùng câu trích nguyên văn, có dẫn bài nguồn, và admin duyệt ở `/admin/stories`. Câu tiếng Nhật được tách theo dấu 。.

## 6. Tìm kiếm

```mermaid
flowchart LR
  Q[/search?q=giá vàng/] --> SC[SearchController]
  SC -->|cờ bật, không phải chỉ hiragana| RS[vietfeed-search BM25]
  RS -->|lỗi hoặc chậm| LIKE[tìm LIKE cũ]
  SC -->|ranker=like hoặc cờ tắt| LIKE
  T[timer mỗi giờ] --> RB[rebuild_local.sh:<br/>export → normalize → index → load → chuyển phiên bản]
  RB --> RS
```

- Tách từ tiếng Việt theo âm tiết và cặp âm tiết (`giá`, `vàng`, `giá_vàng`). Gõ không dấu vẫn tìm được.
- Tiếng Nhật tách thành cặp chữ kanji/katakana.
- Kết quả mới được cộng điểm (half-life 3 ngày).
- `compare=1` hiện 3 cột LIKE / TF-IDF / BM25 cạnh nhau.

## 7. Reading Pass (giới hạn đọc)

| Ai | Được đọc |
|---|---|
| Khách | 5 bài/ngày (theo giờ VN) |
| Chưa xác minh email | 8 bài/ngày |
| Đã xác minh | 15 bài / 5 giờ gần nhất |
| Pro, Admin | không giới hạn |

Mở lại bài đã mở thì không tính lượt. Cửa sổ đếm lưu ở Redis, sổ gốc ở Mongo; khi Redis mất dữ liệu thì dựng lại từ Mongo. Lượt mở của khách được chuyển sang tài khoản khi đăng nhập.

## 8. Lịch chạy nền (`routes/console.php`)

| Lệnh | Khi nào | Làm gì |
|---|---|---|
| `feeds:fetch` | 30 phút | lấy RSS |
| `home:warm` | 1 phút | dựng sẵn cache trang chủ |
| `streams:work core/history/projections` | 1 phút, chạy 57 giây | consumer: tương tác, Reading Pass, lịch sử nguồn, StoryLens, kiểm duyệt |
| `rbac:audit retry` | 1 phút | gửi lại nhật ký phân quyền chưa ghi được |
| `moderation:repair` | 5 phút | sửa hàng đợi kiểm duyệt |
| `accounts:purge` | 1 giờ | xoá hẳn tài khoản đã hết hạn khôi phục |
| `unlocks:cleanup` | 02:15 | dọn lượt mở cũ của khách |

## 9. Quyền admin

`role`: `user`, `admin` hoặc `super_admin`. Admin có thêm danh sách `permissions`, mỗi quyền mở một nhóm trang:

`content.manage` (bài, nguồn, chuyên mục) · `comments.manage` · `moderation.manage` (báo cáo, chế tài) · `operations.manage` (xử lý stream, sức khoẻ nguồn) · `stories.review` · `users.manage`. Super admin còn xem được nhật ký phân quyền. Mọi thay đổi quyền đều ghi audit vào Cassandra.

## 10. Thư mục đáng nhớ

| Ở đâu | Là gì |
|---|---|
| `app/Http/Controllers` | trang và API (`Admin/`, `Api/`) |
| `app/Services/Rss` | đọc RSS |
| `app/Content` | Ấn bản, catalog bài, trang chủ |
| `app/Interaction`, `app/ReadingPass`, `app/ReadingHistory` | tương tác, giới hạn đọc, lịch sử đọc |
| `app/StoryProcessing`, `app/StoryLens` | projection Story và phần hiển thị |
| `app/Search` | client gọi vietfeed-search |
| `app/Moderation`, `app/Authorization` | kiểm duyệt, phân quyền |
| `deploy/` | systemd, Caddy, `start-all.sh`, `health.sh` |
| `lang/en.json`, `lang/ja.json` | bản dịch giao diện |

Xem thêm: [API.md](../API.md) · [CONTEXT.md](../../CONTEXT.md) (thuật ngữ) · [deploy/README.md](../../deploy/README.md).
