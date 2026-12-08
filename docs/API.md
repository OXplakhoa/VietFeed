# VietFeed API

Ngắn gọn: các endpoint trả JSON, kèm payload mẫu thật (đã rút gọn). Các trang HTML liệt kê ở cuối.

| Nhóm | Prefix | Xác thực |
|---|---|---|
| API cho web (JS trong trang) | `/api/*` | không cần, có rate limit |
| Thao tác của người dùng web | `/bookmarks/toggle`, `/boosts/toggle`… | cookie phiên + CSRF |
| API cho app (token) | `/api/v1/*` | `Authorization: Bearer <access_token>` |
| Dịch vụ tìm kiếm (nội bộ) | `http://127.0.0.1:8091` | chỉ loopback, Laravel gọi |

---

## 1. API công khai cho web

### `GET /api/live-search?q=…`
Gợi ý khi gõ ô tìm kiếm (tối thiểu 2 ký tự, tối đa 6 kết quả).

```json
[
  {
    "title": "Giá vàng hôm nay 17/11: SJC quay đầu tăng 500.000 đồng/lượng",
    "url": "https://vietfeed.app/articles/gia-vang-hom-nay-1711-sjc-quay-dau-tang",
    "image": "https://static-images.vnncdn.net/…/anh.jpg",
    "category": "Kinh doanh",
    "date": "3 tuần trước"
  }
]
```
Quá giới hạn → `429` kèm JSON.

### `GET /api/articles?page=2`
Trang tiếp theo cho cuộn vô hạn ở **Tin mới nhất** (HTML đã render sẵn).

```json
{ "html": "<div class=\"col-sm-6 col-lg-4 mb-4\"><article class=\"article-card\">…", "hasMore": true, "nextPage": 3 }
```

### `GET /api/ticker`
Tỷ giá USD và giá vàng SJC trên thanh đầu trang.

```json
{
  "usd": { "value": 26010, "delta_pct": 0, "trend": "up", "history": [26010],
           "updated_at": "2026-12-08T17:52:02+07:00", "source": "exchangerate-api", "stale": false },
  "sjc": { "buy": 132500000, "sell": 136500000, "delta_pct": -0.365, "trend": "up",
           "history": [134900000, 136000000], "updated_at": "2026-12-08T23:40:27+07:00",
           "source": "vang.today", "stale": false }
}
```

### `GET /stories/{id}/sections`
Dữ liệu StoryLens của một Story. Trang Story gọi lại endpoint này để cập nhật dần.

```json
{
  "story": { "id": "01a215fb-…", "title": "Tổng Bí thư… hội kiến…", "version": 5, "article_count": 5, "source_count": 2 },
  "evidence": [
    { "id": "01a215fb-468f-…", "title": "…", "original_url": "https://vnexpress.net/…",
      "published_at": "2026-11-14T22:17:04+07:00", "excerpt": "…",
      "source": { "name": "VnExpress – Thế giới" }, "category": { "slug": "the-gioi", "name": "Thế giới" } }
  ],
  "sections": {
    "timeline": { "state": "ready", "projected_version": 5,
                  "data": [{ "type": "story.article_added.v1", "article_id": "…", "article_title": "…",
                             "occurred_at": "2026-11-26T03:51:58+00:00", "occurred_at_display": "26/11/2026 10:51" }] },
    "graph":    { "state": "ready", "projected_version": 5,
                  "data": [{ "name": "VnExpress – Thế giới", "url": "https://vnexpress.net", "article_count": 3 }] }
  },
  "brief": { "kind": "extractive", "label": "Tóm tắt trích từ nguồn",
             "points": [{ "text": "…", "evidence": [{ "id": "…", "title": "…" }] }] }
}
```
`state` của mỗi section là `ready`, `pending` hoặc `failed`. Khi Cassandra hoặc Neo4j lỗi, trang vẫn hiện phần evidence.

---

## 2. Thao tác của người dùng web (cookie + CSRF)

Gửi kèm header `X-CSRF-TOKEN`, lấy từ `<meta name="csrf-token">`.

| Method + đường dẫn | Body | Trả về |
|---|---|---|
| `POST /bookmarks/toggle` | `{ "article_id": "…" }` | `{ "action": "added", "count": 3 }` hoặc `removed` |
| `POST /boosts/toggle` | `{ "article_id": "…" }` | `{ "action": "added", "count": 1 }` |
| `POST /an-ban` | `edition=viet_nam\|quoc_te\|nhat_ban` | redirect, lưu cookie và tài khoản |
| `POST /articles/{slug}/comments` | `body` (≤ 2000 ký tự), `parent_id?` | redirect (cần email đã xác minh) |
| `POST /comments/{id}/report` | `reason` = `spam\|harassment\|hate_speech\|misinformation\|sexual_content\|other`, `description?` | redirect |
| `PATCH` / `DELETE /ho-so/lich-su-doc` | bật/tắt hoặc xoá lịch sử đọc | redirect |
| `POST /billing/checkout` | — | redirect sang Stripe Checkout (test mode) |
| `POST /stripe/webhook` | sự kiện Stripe có chữ ký | `200` |

Tài khoản chưa xác minh email nhận `{ "error": "unverified" }`, JS sẽ mở modal xác minh. Tài khoản đang bị hạn chế nhận `{ "error": "restricted" }`.

---

## 3. API token cho app: `/api/v1`

Access token sống 15 phút, refresh token sống 30 ngày, đều lưu trong Redis. Mỗi lần refresh sẽ xoay vòng token. Nếu một refresh token đã dùng bị gửi lại, cả họ token bị thu hồi.

```mermaid
sequenceDiagram
  App->>API: POST /api/v1/auth/login {email, password}
  API-->>App: access_token (15') + refresh_token (30d)
  App->>API: GET /api/v1/auth/me  (Bearer access)
  App->>API: POST /api/v1/auth/refresh {refresh_token}
  API-->>App: cặp token mới (refresh cũ hết hiệu lực)
  App->>API: POST /api/v1/auth/logout
```

**Login**: `POST /api/v1/auth/login`
```json
// request
{ "email": "reader@example.com", "password": "••••••••" }
// 200
{ "token_type": "Bearer", "access_token": "wvPD19PX…", "refresh_token": "4svWS-TA…",
  "expires_in": 900, "refresh_expires_in": 2592000 }
```

| Endpoint | Body | 200 |
|---|---|---|
| `POST /auth/refresh` | `{ "refresh_token": "…" }` | cặp token mới (giới hạn 10 lần/phút) |
| `GET /auth/me` | — | `{ "user": { "id": "6b18…", "name": "…", "email": "…", "email_verified": true } }` |
| `POST /auth/logout` | — | `{ "status": "logged_out" }`, chỉ thu hồi họ token đang dùng |
| `POST /boosts/toggle` | `{ "article_id": "…" }` | `{ "action": "added", "count": 1 }` |
| `GET /stories/{id}` | — | giống `/stories/{id}/sections` |

**Lỗi** luôn có dạng `{ "error": { "code": "…" } }`, không lộ chi tiết bên trong:

| HTTP | `code` |
|---|---|
| 401 | `invalid_credentials`, `unauthenticated`, `token_family_revoked`, `account_unavailable` |
| 403 | `email_unverified`, `interaction_forbidden`, `forbidden` |
| 404 / 405 | `not_found`, `method_not_allowed` |
| 422 | `validation_error` (không trả lại giá trị đã gửi) |
| 429 | `rate_limited` |
| 503 / 500 | `service_unavailable` (Redis hoặc Mongo lỗi), `server_error` |

Đổi mật khẩu, bị khoá tài khoản hay xoá tài khoản đều thu hồi mọi token.

---

## 4. Dịch vụ tìm kiếm nội bộ (vietfeed-search, cổng 8091)

Chỉ lắng nghe trên `127.0.0.1`. `SearchController` gọi nó khi `VIETFEED_SEARCH_ENABLED=true`. Nếu dịch vụ lỗi hoặc chậm, Laravel tự quay về cách tìm LIKE cũ.

`GET /search?q=gia vang&corpus=vietfeed&ranker=bm25&k=20&fresh=true&half_life=3`
```json
{
  "query": "gia vang", "ranker": "bm25", "version": "v20261208162626",
  "query_terms": ["gia", "vang", "gia_vang"],
  "expanded_terms": { "giá": 0.456, "vàng": 0.81, "giá_vàng": 1.0 },
  "total_matches": 1890,
  "results": [
    { "doc_id": "01a2562b-…", "score": 13.99, "title": "Tối 8/12, giá vàng tiến sát mốc 3.800 USD…",
      "url": "https://dantri.com.vn/…", "topic": "kinh-doanh", "published_at": "2026-12-08T14:29:44Z" }
  ]
}
```
- `ranker`: `bm25` hoặc `tfidf`. Laravel có thêm lựa chọn `like` (cách tìm cũ).
- Tiếng Việt gõ không dấu vẫn tìm được, vì "gia vang" được mở rộng thành "giá vàng".
- Tiếng Nhật được tách thành cặp chữ: 消費支出 → 消費 · 費支 · 支出.
- Endpoint khác: `GET /related/{doc_id}` (bài liên quan), `GET /health`, `GET /stats`.

---

## 5. Trang HTML (tham khảo nhanh)

| Ai xem | Trang |
|---|---|
| Khách | `/`, `/moi-nhat`, `/articles`, `/articles/{slug}`, `/categories/{slug}`, `/stories/{id}`, `/search?q=…&ranker=bm25\|tfidf\|like&compare=1`, `/pricing`, `/dieu-khoan`, `/quyen-rieng-tu`, `/login`, `/register` |
| Đã đăng nhập | `/profile`, `/profile/reading-pass`, `/bookmarks`, `/onboarding/interests`, `/billing/*` |
| Admin, theo quyền | `/admin/dashboard` (staff), `articles` · `categories` · `sources` (`content.manage`), `comments` (`comments.manage`), `reports` · `sanctions` (`moderation.manage`), `processing` · `sources/health` (`operations.manage`), `stories` (`stories.review`), `users` (`users.manage`), `authorization/audit` (super admin) |

Danh sách đầy đủ: `php artisan route:list`.
