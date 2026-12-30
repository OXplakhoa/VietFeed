# VietFeed API & Danh mục Route

Tài liệu liệt kê toàn bộ route HTTP của VietFeed, phân nhóm theo **đối tượng tối thiểu có thể gọi** (từ khách cho tới quản trị viên, API token và webhook), kèm ý nghĩa, tham số truy vấn, payload mẫu theo đúng rule validate và cấu trúc phản hồi từ controller.

---

## 1. Cách đọc tài liệu & Cơ chế xác thực

- Mỗi route chỉ xuất hiện **một lần**, đặt dưới nhóm có quyền thấp nhất được phép gọi. Điều kiện bổ sung (rate limit, chữ ký URL, trạng thái tài khoản/xử phạt) được ghi trực tiếp cạnh từng route.
- Đường dẫn có dạng `{article}`, `{source}`, `{category}`, `{user}`, `{comment}`, `{report}`, `{sanction}`, `{item}`, `{story}` dùng ID MongoDB (UUID hoặc ObjectId); riêng `{slug}` và `{article:slug}` dùng slug bài viết/chủ đề.
- Với các form HTML gửi qua `PUT`, `PATCH`, `DELETE`, trình duyệt gửi `POST` kèm field `_method` và `_token`.

### Các loại xác thực

| Nhóm | Phạm vi | Cơ chế xác thực | Ghi chú |
|---|---|---|---|
| Khách (`guest` / công khai) | Trang đọc báo, `/api/*`, `/login`, `/register`, quên mật khẩu | Không cần đăng nhập (route có middleware `guest` chỉ cho khách chưa đăng nhập) | Các route ghi form/AJAX công khai (`POST /an-ban`, `POST /login`…) vẫn qua nhóm `web` nên cần cookie phiên + CSRF |
| Phiên web (`auth`) | `/profile*`, `/bookmarks/toggle`, `/boosts/toggle`, `/comments/{comment}/report`, `/sanctions/*`, `/account/recover`, `/verify-email*`… | Cookie phiên Laravel + CSRF (`X-CSRF-TOKEN` từ `<meta name="csrf-token">` hoặc `_token`) | Nhóm `web` tự gắn thêm `SetLocaleFromEdition`, `EnforceAccountDeletion`, `CheckUserSanction`, `TrackUserSession` |
| Đã xác minh email (`auth, verified`) | `/bookmarks`, bình luận, sở thích, lịch sử đọc, `/billing/*` | Phiên web + `email_verified_at != null` | Middleware `EnsureEmailIsVerified` |
| Học (`auth, verified`) | `/hoc/*`, `/tra-tu/luu` | Phiên web + email đã xác minh, miễn phí. Riêng `GET /hoc` và `GET /hoc/doc/{article}` mở cho mọi người | Middleware `auth`, `verified` |
| Quản trị viên (`auth, admin, can:*`) | `/admin/*` | Phiên web + vai trò `admin`/`super_admin` + Gate `can:<ability>` | Middleware `AdminMiddleware` + `AdminRoutes` |
| API token cho app (`/api/v1/*`) | `/api/v1/*` | `Authorization: Bearer <access_token>` (middleware `ApiBearer`, stateless, không dùng cookie/CSRF) | Access token mặc định 15 phút (`900s`), refresh token 30 ngày (`2592000s`), lưu Redis (`nosql`) |
| Webhook Stripe | `POST /stripe/webhook` | Header `Stripe-Signature` kiểm chứng bằng `STRIPE_WEBHOOK_SECRET` | Bỏ qua middleware `web` (không session, không CSRF) |
| Tìm kiếm xếp hạng (`SEARCH_DRIVER`) | `redis` (Redis 8.4 Query Engine trên DB 0) / `like` | Kết nối Redis `search` | Không nằm trong danh sách route Laravel |

### Hành vi chặn toàn cục trên nhóm `web`

- **Tài khoản đang chờ xóa (`EnforceAccountDeletion`)**: mọi phiên cũ bị đăng xuất và redirect về `/login`. Chỉ phiên đăng nhập *sau* khi có yêu cầu xóa (mang dấu phiên khôi phục) được vào `/account/recover`, `POST /account/recover`, `POST /logout`; mọi route khác redirect về `/account/recover`.
- **Tài khoản bị cấm vĩnh viễn (`CheckUserSanction`)**: mọi route `web` redirect về `/banned`, trừ `sanctions.banned`, `logout`, `sanctions.appeal`, `account.recover`, `account.recover.store`.

### Phản hồi lỗi phổ biến

#### Nhóm web & AJAX (`/api/*`, form, tương tác)

| HTTP | Tình huống | Hành vi thực tế |
|---|---|---|
| `401` | Chưa đăng nhập | HTML: redirect `302` → `/login`. Request có `Accept: application/json`: `{ "message": "Unauthenticated." }` |
| `403` | Chưa xác minh email (middleware `verified`) | Request JSON: `403` `{ "message": "Vui lòng xác minh email để sử dụng tính năng này.", "verify_required": true }`. Request HTML: redirect về trang trước (hoặc `home` nếu trang trước là `/api/*`/khác host) kèm flash `verify_email_required = true` |
| `403` | Tương tác bị chặn ở controller | `/bookmarks/toggle` chưa xác minh: `{ "error": "unverified", "verify_required": true, "message": "Vui lòng xác minh email để lưu bài viết" }`. `/bookmarks/toggle` hoặc `/boosts/toggle` bị cấm: `{ "error": "restricted", "message": "…" }` |
| `403` | Thiếu quyền `admin` hoặc Gate `can:*` / owner check | HTML trang lỗi `403` (hoặc JSON `{ "message": "Unauthorized." }` / `"This action is unauthorized."`) |
| `419` | Thiếu hoặc hết hạn CSRF token | HTML trang `419 Page Expired` (hoặc JSON `{ "message": "CSRF token mismatch." }`) |
| `422` | Lỗi dữ liệu đầu vào (validation) | Request JSON: `{ "message": "…", "errors": { "<field>": ["…"] } }`. Form HTML: redirect `back()` kèm lỗi trong session (hoặc error bag riêng như `updatePassword`, `userDeletion`, `emailChange`, `otherDevices`) |
| `429` | Vượt rate limit | `public-pages` (120/phút), `public-search` (60/phút), `public-feed` (60/phút), `public-ticker` (120/phút): JSON hoặc `/api/*` trả `{ "message": "Bạn thao tác hơi nhanh, thử lại sau ít giây nhé." }`, HTML trả view `errors.429`. `interaction-toggles` (30/phút/user): `{ "message": "Bạn thao tác quá nhanh. Vui lòng thử lại sau." }`. Các `throttle:N,1` chuẩn khác trả `429` kèm header `Retry-After` |

#### Nhóm API token (`/api/v1/*`)

Mọi phản hồi lỗi đều là JSON kèm header `Cache-Control: no-store`, cấu trúc `{ "error": { "code": "…" } }`, không lộ stack trace hay giá trị đã gửi:

| HTTP | Các `code` có thể trả về |
|---|---|
| `401` | `invalid_credentials`, `unauthenticated`, `invalid_access_token`, `access_token_expired`, `invalid_refresh_token`, `refresh_token_expired`, `refresh_token_reused`, `token_family_revoked`, `account_unavailable` |
| `403` | `email_unverified`, `interaction_forbidden`, `forbidden` |
| `404` / `405` | `not_found`, `method_not_allowed` |
| `422` | `validation_error` |
| `429` | `rate_limited` (kèm header `Retry-After`) |
| `503` / `500` | `service_unavailable` (lỗi Redis token store), `server_error` |

---

## 2. Bảng Vai trò & Quyền hạn

Định nghĩa trong `App\Authorization\Permissions`, `App\Authorization\AdminRoutes`, `App\Authorization\UserAuthorization` và `App\Models\User`.

| Vai trò (`user.role`) | `admin-dashboard` | `content.manage` | `comments.manage` | `moderation.manage` | `operations.manage` | `stories.review` | `users.manage` | `data.export` | `data.backup` | `super-admin` | Ghi chú thực thi |
|---|---|---|---|---|---|---|---|---|---|---|---|
| `user` (mặc định) | — | — | — | — | — | — | — | — | — | — | Truy cập khu vực người dùng; bình luận/lưu/Pro phụ thuộc `email_verified_at`, gói Pro và trạng thái xử phạt |
| `admin` | Có | Theo `permissions` | Theo `permissions` | Theo `permissions` | Theo `permissions` | Theo `permissions` | Theo `permissions` | Theo `permissions` | Theo `permissions` | — | Chỉ có các quyền được cấp trong mảng `user.permissions`. Với `users.manage` (`manage-user-account`): chỉ sửa/xóa/khôi phục tài khoản `role=user`, không được đổi `role`/`permissions`, không được ban quản trị viên |
| `super_admin` | Có | Có | Có | Có | Có | Có | Có | Có | Có | Có | Tự động có toàn bộ 8 quyền + `super-admin` + `manage-user-account` với mọi tài khoản; được đổi `role`/`permissions` và ban `admin` (không thể ban `super_admin` trước khi hạ vai trò; không thể hạ quyền `super_admin` cuối cùng) |

> Gate bổ sung trong `Permissions::register()`: `review-story-brief` (tương đương `stories.review`) và `manage-user-account` (kiểm tra cặp actor–target ở `Admin\UserController`).

---

## 3. Khách (Công khai & `guest`)

### 3.1. Trang HTML công khai

| Method | Đường dẫn | Route name | Throttle | Ý nghĩa & Query params |
|---|---|---|---|---|
| `GET` | `/` | `home` | `public-pages` (120/phút) | Trang HTML: trang chủ theo ấn bản hiện tại (cá nhân hóa nếu đã đăng nhập). Không có query param |
| `GET` | `/moi-nhat` | `latest` | `public-feed` (60/phút) | Trang HTML: danh sách bài mới nhất theo ấn bản (phân trang 12 bài). Query: `page`, `mine=1` (chỉ hiện nguồn ưu tiên nếu người dùng đã chọn báo yêu thích) |
| `GET` | `/articles` | `articles.index` | — | Trang HTML: duyệt và lọc tất cả bài viết đang hoạt động (phân trang 12 bài). Query: `q`, `category` (slug), `source` (ID nguồn), `page` |
| `GET` | `/articles/{slug}` | `articles.show` | — | Trang HTML: chi tiết bài viết, bình luận, bài liên quan, StoryLens, Reading Pass và khung học. Không có query param |
| `GET` | `/categories/{slug}` | `categories.show` | — | Trang HTML: danh sách bài viết theo chủ đề đang bật (phân trang 12 bài). Query: `page` |
| `GET` | `/stories/{story}` | `stories.show` | — | Trang HTML: trang StoryLens cho một Story (`{story}` là UUID). Không có query param |
| `GET` | `/search` | `search` | `search-page` (30/phút theo IP) | Trang HTML: tìm kiếm bài viết theo ấn bản hiện tại (tối thiểu 2 ký tự), tự nạp thêm bằng `LIKE` nếu dưới 10 kết quả xếp hạng. Query: `q`, `ranker=hybrid\|bm25\|like` (hoặc `tfidf` khi `legacy`), `compare=1` (cột `Cũ (LIKE)` \| `BM25` \| `Hybrid`; ẩn `Hybrid` khi tắt AI), `page` |
| `GET` | `/pricing` | `pricing` | — | Trang HTML: bảng giá và trạng thái gói VietFeed Pro. Không có query param |
| `GET` | `/dieu-khoan` | `terms` | `public-pages` (120/phút) | Trang HTML: điều khoản sử dụng (`legal.terms`). Không có query param |
| `GET` | `/quyen-rieng-tu` | `privacy` | `public-pages` (120/phút) | Trang HTML: chính sách quyền riêng tư (`legal.privacy`). Không có query param |
| `GET` | `/offline` | `offline` | — | Trang HTML: trang dự phòng khi ngoại tuyến (`offline`). Không có query param |

### 3.2. Endpoint JSON công khai cho web & Đổi ấn bản

#### `GET /api/live-search` (`search.live`) — `throttle:public-search` (60/phút)
Trả gợi ý tìm kiếm nhanh theo ấn bản hiện tại khi gõ ô tìm kiếm (query `q`, tối thiểu 2 ký tự; nếu `< 2` ký tự trả `[]`; tối đa 6 kết quả; ưu tiên `bm25` rồi nạp đủ bằng tiêu đề `LIKE`, kèm header `X-Search-Terms` dạng JSON URL-encoded).

Response (`200`):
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

#### `GET /api/articles` (`api.articles.load`) — `throttle:public-feed` (60/phút)
Tải thêm trang bài viết dạng HTML đã render sẵn cho cuộn vô hạn ở **Tin mới nhất**. Query: `page` (mặc định `2`, tối thiểu `1`), `mine=1` (tùy chọn).

Response (`200`):
```json
{
  "html": "<div class=\"col-sm-6 col-lg-4 mb-4\"><article class=\"article-card\">…</article></div>",
  "hasMore": true,
  "nextPage": 3
}
```

#### `GET /api/ticker` (`api.ticker`) — `throttle:public-ticker` (120/phút)
Trả tỷ giá USD/VND và giá vàng SJC cho thanh đầu trang (tự gọi nguồn ngoài khi hết cache, fallback sang bản `.bak` kèm `"stale": true`, hoặc `null` nếu chưa có dữ liệu).

Response (`200`):
```json
{
  "usd": {
    "value": 26010,
    "delta_pct": 0,
    "trend": "up",
    "history": [26010],
    "updated_at": "2026-12-08T17:52:02+07:00",
    "source": "exchangerate-api",
    "stale": false
  },
  "sjc": {
    "buy": 132500000,
    "sell": 136500000,
    "delta_pct": -0.365,
    "trend": "up",
    "history": [134900000, 136000000],
    "updated_at": "2026-12-08T23:40:27+07:00",
    "source": "vang.today",
    "stale": false
  }
}
```

#### `GET /stories/{story}/sections` (`stories.sections`)
Trả dữ liệu StoryLens (bài bằng chứng, timeline, đồ thị nguồn và tóm tắt) của một Story (`{story}` là UUID), luôn có header `Cache-Control: no-store`. `state` của mỗi section là `ready`, `pending` hoặc `failed`.

Response (`200`):
```json
{
  "story": {
    "id": "01a215fb-468f-7000-8000-000000000001",
    "title": "Tổng Bí thư… hội kiến…",
    "version": 5,
    "article_count": 5,
    "source_count": 2
  },
  "evidence": [
    {
      "id": "01a215fb-468f-7000-8000-000000000002",
      "title": "…",
      "original_url": "https://vnexpress.net/…",
      "published_at": "2026-11-14T22:17:04+07:00",
      "published_at_display": "14/11/2026 22:17",
      "excerpt": "…",
      "source": { "name": "VnExpress – Thế giới" },
      "category": { "slug": "the-gioi", "name": "Thế giới" }
    }
  ],
  "sections": {
    "timeline": {
      "state": "ready",
      "projected_version": 5,
      "data": [
        {
          "type": "story.article_added.v1",
          "article_id": "01a215fb-468f-7000-8000-000000000002",
          "article_title": "…",
          "occurred_at": "2026-11-26T03:51:58+00:00",
          "occurred_at_display": "26/11/2026 10:51"
        }
      ]
    },
    "graph": {
      "state": "ready",
      "projected_version": 5,
      "data": [
        { "name": "VnExpress – Thế giới", "url": "https://vnexpress.net", "article_count": 3 }
      ]
    }
  },
  "brief": {
    "kind": "extractive",
    "label": "Tóm tắt trích từ nguồn",
    "points": [
      { "text": "…", "evidence": [{ "id": "…", "title": "…" }] }
    ]
  }
}
```

#### `GET /stories/{story}/related` (`stories.related`)
Trả tối đa 5 **Câu chuyện liên quan** của một Story (`{story}` là UUID) truy vấn giao dịch chỉ đọc có timeout từ đồ thị Neo4j (`Story`–`Article`–`Source`–`Category`), lọc lại chỉ giữ các Story công khai trong MongoDB (`status = active` hoặc Story cũ chưa gán `status`), xếp hạng theo điểm trọng số (bài chung, nguồn chung, chuyên mục chung) cộng điểm ưu tiên Story mới và cache theo `story` trong 10 phút.

Khi Neo4j gặp lỗi/timeout hoặc không tìm thấy Story liên quan, endpoint vẫn trả `200` với `items: []` và `graph: { nodes: [], edges: [] }` (trả `404` nếu `{story}` sai định dạng UUID hoặc không tồn tại).

Response (`200`):
```json
{
  "items": [
    {
      "id": "01a215fb-468f-7000-8000-000000000009",
      "title": "Diễn biến mới quanh hội nghị kinh tế khu vực",
      "url": "/stories/01a215fb-468f-7000-8000-000000000009",
      "reason": "Cùng 3 nguồn tin · Cùng chuyên mục Thế giới",
      "score": 13
    }
  ],
  "graph": {
    "nodes": [
      {
        "id": "01a215fb-468f-7000-8000-000000000001",
        "title": "Tổng Bí thư… hội kiến…",
        "url": "/stories/01a215fb-468f-7000-8000-000000000001",
        "current": true
      },
      {
        "id": "01a215fb-468f-7000-8000-000000000009",
        "title": "Diễn biến mới quanh hội nghị kinh tế khu vực",
        "url": "/stories/01a215fb-468f-7000-8000-000000000009",
        "current": false
      }
    ],
    "edges": [
      {
        "source": "01a215fb-468f-7000-8000-000000000001",
        "target": "01a215fb-468f-7000-8000-000000000009",
        "weight": 4,
        "score": 13,
        "label": "4 điểm chung"
      }
    ]
  }
}
```

#### `POST /an-ban` (`edition.switch`) — `throttle:public-pages` (120/phút)
Chuyển ấn bản hiển thị (lưu cookie `vf_edition` 1 năm và cập nhật `user.edition` nếu đã đăng nhập).

Request (form + CSRF):
```json
{
  "edition": "viet_nam",
  "back": "/moi-nhat"
}
```
(`edition` thuộc `viet_nam | quoc_te | nhat_ban`; `back` tùy chọn, chỉ nhận đường dẫn cùng site bắt đầu bằng `/`, tự bỏ query `page`.)

Response: `302` redirect tới đường dẫn `back` hợp lệ hoặc `route('home')`, kèm cookie `vf_edition`.

---

#### `GET /tra-tu` (`lookup.show`) — `throttle:word-lookup` (120 lần/phút)

Tra từ trong đoạn đang tô trên trang bài báo và trang đọc (`/hoc/doc/{article}`), miễn phí cho mọi người đọc. Không dùng AI.

- Query: `lang` (`en` | `ja`, bắt buộc), `text` (bắt buộc, tối đa 400 ký tự), `before`, `after` (tối đa 12 ký tự mỗi bên; chỉ dùng với tiếng Nhật để nới một mẩu chữ ra trọn từ hoặc trọn tên).
- `200`: `{ "text": "大谷翔平", "before": 2, "after": 0, "target": "vi", "words": [{ "text", "headword", "reading", "entries": [{ "part_of_speech", "reading", "lang", "meanings": [] }], "sources": [], "saved": false }] }`. `before`/`after` là số ký tự đã nới. `words` rỗng khi từ điển không có. Cả câu do trình duyệt của người đọc tự dịch.

### 3.3. Đăng ký, đăng nhập, OAuth & quên mật khẩu (middleware `guest`)

#### Trang HTML & điều hướng `guest`

| Method | Đường dẫn | Route name | Throttle | Ý nghĩa & Ghi chú |
|---|---|---|---|---|
| `GET` | `/login` | `login` | — | Trang HTML: form đăng nhập. Không có query param |
| `GET` | `/register` | `register` | — | Trang HTML: form đăng ký tài khoản mới. Không có query param |
| `GET` | `/auth/google/redirect` | `auth.google.redirect` | `10,1,google` | Chuyển hướng (`302`) sang trang OAuth Google (`openid`, `profile`, `email`) |
| `GET` | `/auth/google/callback` | `auth.google.callback` | `10,1,google` | Nhận callback Google (query `code`, `state` từ Google). Thành công: tài khoản mới → `302` `onboarding.interests` (flash `success`); tài khoản cũ → `302` intended hoặc `dashboard`; tài khoản chờ xóa → `302` `account.recover`. Lỗi → `302` `login` (flash `error` hoặc lỗi `email`) |
| `GET` | `/forgot-password` | `password.request` | — | Trang HTML: bước 1 quên mật khẩu (nhập email nhận mã 6 số). Không có query param |
| `GET` | `/reset-password/code` | `password.code` | — | Trang HTML: bước 2 đặt lại mật khẩu bằng mã 6 số (cần có email trong session; nếu thiếu → `302` `password.request` kèm flash `status`) |
| `GET` | `/reset-password/{token}` | `password.reset` | — | Link đặt lại mật khẩu kiểu cũ (đã ngừng dùng): luôn `302` → `password.request` kèm flash `status` (`passwords.link_retired`) |

#### Form POST `guest`

- **`POST /login`** (route name: `—`) — Khóa 5 lần sai/phút theo `email|IP` trong `LoginRequest`.
  - Request:
    ```json
    {
      "email": "ban@example.com",
      "password": "mat-khau-cua-ban",
      "remember": true
    }
    ```
  - Response: `302` → intended hoặc `route('dashboard')` (nếu tài khoản đang chờ xóa → `302` `route('account.recover')`). Sai thông tin hoặc quá lượt → `302` `back()` kèm validation error trên `email`.

- **`POST /register`** (route name: `—`) — `throttle:10,1,register`.
  - Request (`password` theo `Rules\Password::defaults()`):
    ```json
    {
      "name": "Nguyễn Văn A",
      "email": "ban@example.com",
      "password": "mat-khau-du-manh",
      "password_confirmation": "mat-khau-du-manh"
    }
    ```
  - Response: tạo tài khoản, gửi mail xác minh, đăng nhập luôn → `302` `route('dashboard')` kèm flash `show_verify_banner = true`.

- **`POST /forgot-password`** (`password.email`) — `throttle:6,1,password-email`.
  - Request:
    ```json
    { "email": "ban@example.com" }
    ```
  - Response: gửi mã 6 số nếu tài khoản hợp lệ (không lộ sự tồn tại của email) → `302` `route('password.code')` kèm flash `status` (`passwords.code_sent`).

- **`POST /reset-password`** (`password.store`) — `throttle:6,1,password-reset`.
  - Request (`code` gồm 6 chữ số, tự lọc khoảng trắng/dấu gạch; đặt lại mật khẩu đồng thời thu hồi mọi API token):
    ```json
    {
      "email": "ban@example.com",
      "code": "123456",
      "password": "mat-khau-moi-du-manh",
      "password_confirmation": "mat-khau-moi-du-manh"
    }
    ```
  - Response: thành công → `302` `route('login')` kèm flash `status` (`passwords.reset`). Sai/hết hạn mã → `302` `back()` kèm lỗi validation trên `code`.

---

## 4. Người dùng đã đăng nhập (`auth`, chưa bắt buộc xác minh email)

### 4.1. Trang HTML, điều hướng & xác minh email

| Method | Đường dẫn | Route name | Middleware bổ sung | Ý nghĩa & Phản hồi |
|---|---|---|---|---|
| `GET` | `/dashboard` | `dashboard` | — | Điều hướng sau đăng nhập: `admin`/`super_admin` → `302` `admin.dashboard`; người dùng thường → `302` `home` |
| `GET` | `/profile` | `profile.edit` | — | Trang HTML: trang hồ sơ cá nhân. Query: `tab=tong-quan\|ho-so\|bao-mat\|hoat-dong\|goi-pro\|so-thich\|nguy-hiem` (mặc định `tong-quan`) |
| `GET` | `/profile/reading-pass` | `profile.reading-pass` | — | Trang HTML: xem hạn mức đọc bài (Reading Pass) và trạng thái gói Pro. Không có query param |
| `GET` | `/verify-email` | `verification.notice` | — | Trang HTML: nhắc xác minh email (`auth.verify-email`); nếu đã xác minh → `302` `dashboard` |
| `GET` | `/verify-email/{id}/{hash}` | `verification.verify` | `signed`, `throttle:6,1` | Xác nhận link email có chữ ký (query `expires`, `signature`). Đánh dấu đã xác minh → `302` intended hoặc `/dashboard?verified=1` |
| `GET` | `/confirm-password` | `password.confirm` | — | Trang HTML: form xác nhận lại mật khẩu (`auth.confirm-password`). Không có query param |
| `GET` | `/banned` | `sanctions.banned` | — | Trang HTML: thông báo tài khoản bị cấm kèm chi tiết quyết định xử phạt đang hiệu lực và form kháng cáo. Không có query param |
| `GET` | `/account/recover` | `account.recover` | — | Trang HTML: trang khôi phục tài khoản đang chờ xóa; nếu không có yêu cầu xóa → `302` `home` |

### 4.2. Endpoint JSON tương tác (`auth`)

#### `POST /bookmarks/toggle` (`bookmarks.toggle`) — `throttle:interaction-toggles` (30/phút/user)
Thêm hoặc gỡ lưu (bookmark) một bài viết. Controller tự kiểm tra email đã xác minh (`403` `error: "unverified"`) và trạng thái cấm (`403` `error: "restricted"`).

Request (`application/json` + `X-CSRF-TOKEN`):
```json
{ "article_id": "01a215fb-468f-7000-8000-000000000002" }
```
Response (`200`):
```json
{ "action": "added", "count": 3 }
```
(`action` là `"added"` hoặc `"removed"`.)

#### `POST /boosts/toggle` (`boosts.toggle`) — `throttle:interaction-toggles` (30/phút/user)
Thêm hoặc gỡ đề xuất (boost) một bài viết. Controller kiểm tra `canBoost()` (chặn tài khoản bị cấm với `403` `error: "restricted"`).

Request (`application/json` + `X-CSRF-TOKEN`):
```json
{ "article_id": "01a215fb-468f-7000-8000-000000000002" }
```
Response (`200`):
```json
{ "action": "added", "count": 1 }
```
(`action` là `"added"` hoặc `"removed"`.)

### 4.3. Form ghi dữ liệu tài khoản, bảo mật, báo cáo & kháng cáo (`auth`)

- **`POST /logout`** (`logout`): đăng xuất phiên web hiện tại, hủy session và xóa khỏi chỉ mục thiết bị.
  - Request: body rỗng (chỉ cần CSRF).
  - Response: `302` → `/`.

- **`POST /email/verification-notification`** (`verification.send`) — `throttle:6,1`: gửi lại email xác minh.
  - Request: body rỗng (chỉ cần CSRF).
  - Response: nếu đã xác minh → `302` `home`; ngược lại → `302` `back()` kèm flash `status = "verification-link-sent"`.

- **`POST /confirm-password`** (route name: `—`): xác nhận mật khẩu hiện tại vào session (`auth.password_confirmed_at`).
  - Request:
    ```json
    { "password": "mat-khau-hien-tai" }
    ```
  - Response: `302` → intended hoặc `route('home')` (sai mật khẩu → lỗi validation trên `password`).

- **`PUT /password`** (`password.update`): đổi mật khẩu (đồng thời thu hồi mọi API token của tài khoản). Lỗi validate trả vào error bag `updatePassword`.
  - Request:
    ```json
    {
      "current_password": "mat-khau-hien-tai",
      "password": "mat-khau-moi-du-manh",
      "password_confirmation": "mat-khau-moi-du-manh"
    }
    ```
  - Response: `302` `back()` kèm flash `status = "password-updated"`.

- **`PATCH /profile`** (`profile.update`): cập nhật tên hiển thị (`ProfileUpdateRequest`).
  - Request (`_tab` tùy chọn để giữ nguyên tab hiện tại):
    ```json
    {
      "name": "Nguyễn Văn B",
      "_tab": "ho-so"
    }
    ```
  - Response: `302` `route('profile.edit', ['tab' => …])` kèm flash `status = "profile-updated"`.

- **`DELETE /profile`** (`profile.destroy`): lên lịch tự xóa tài khoản (có thời gian chờ khôi phục), đăng xuất ngay và thu hồi API token. Lỗi validate trả vào error bag `userDeletion`.
  - Request:
    ```json
    { "password": "mat-khau-hien-tai" }
    ```
  - Response: `302` → `/` kèm flash `success`.

- **`POST /profile/devices/logout-others`** (`profile.devices.logout-others`) — `throttle:6,1,profile-devices`: đăng xuất toàn bộ thiết bị/phiên khác.
  - Request (chỉ bắt buộc `current_password` nếu tài khoản có mật khẩu; tài khoản chỉ dùng Google có thể gửi body rỗng):
    ```json
    { "current_password": "mat-khau-hien-tai" }
    ```
  - Response: `302` `route('profile.edit', ['tab' => 'bao-mat'])` kèm flash `status = "other-devices-logged-out"` và flash `success` (lỗi vào bag `otherDevices`).

- **Luồng đổi email trong hồ sơ** (tất cả redirect về `route('profile.edit', ['tab' => 'bao-mat'])`, lỗi vào bag `emailChange`):
  - **`POST /profile/email/old-code`** (`profile.email.old-code`) — `throttle:6,1,profile-email-old`: gửi mã 6 số tới email cũ (chỉ dùng cho tài khoản không có mật khẩu / Google-only; tài khoản có mật khẩu chỉ redirect về tab `bao-mat`). Request: body rỗng. Thành công: flash `status = "email-old-code-sent"`.
  - **`POST /profile/email/request`** (`profile.email.request`) — `throttle:6,1,profile-email-request`: yêu cầu đổi sang email mới và gửi mã 6 số tới email mới.
    - Request (gửi `current_password` nếu có mật khẩu, hoặc `old_code` 6 chữ số nếu không có mật khẩu):
      ```json
      {
        "email": "email-moi@example.com",
        "current_password": "mat-khau-hien-tai"
      }
      ```
    - Response: flash `status = "email-code-sent"`.
  - **`POST /profile/email/confirm`** (`profile.email.confirm`) — `throttle:10,1,profile-email-confirm`: xác nhận mã 6 số ở email mới, cập nhật email đã xác minh và thu hồi mọi API token.
    - Request:
      ```json
      { "code": "654321" }
      ```
    - Response: flash `status = "email-changed"` và `success`.
  - **`POST /profile/email/cancel`** (`profile.email.cancel`): hủy yêu cầu đổi email đang chờ. Request: body rỗng. Response: flash `status = "email-change-cancelled"`.

- **`POST /account/recover`** (`account.recover.store`): xác nhận khôi phục tài khoản đang chờ tự xóa (chỉ dùng trong phiên khôi phục).
  - Request: body rỗng (chỉ cần CSRF).
  - Response: `302` `route('home')` kèm flash `success`.

- **`POST /comments/{comment}/report`** (`reports.store`): báo cáo một bình luận vi phạm. Yêu cầu tài khoản đã xác minh email, không phải admin và không bị cấm (kiểm tra trong `ModerationService`, trả thông báo lỗi thân thiện thay vì redirect xác minh).
  - Request (`reason`: `hate_speech | harassment | spam | misinformation | sexual_content | other`; `description` tùy chọn ≤ 2000 ký tự):
    ```json
    {
      "reason": "spam",
      "description": "Bình luận chứa liên kết quảng cáo lặp lại."
    }
    ```
  - Response: `302` `back()` kèm flash `success` (hoặc flash `error` nếu không đủ điều kiện / bình luận đã xóa).

- **`POST /sanctions/{sanction}/appeal`** (`sanctions.appeal`): gửi kháng cáo cho một biện pháp xử lý của chính tài khoản (kể cả khi đang bị cấm vĩnh viễn).
  - Request (`appeal_message`: 10–2000 ký tự):
    ```json
    { "appeal_message": "Tôi cho rằng bình luận của mình bị hiểu nhầm ngữ cảnh, mong đội ngũ xem xét lại." }
    ```
  - Response: `302` `back()` kèm flash `success` (hoặc `error`; trả `403` nếu không phải chủ sở hữu sanction).

---

## 5. Người dùng đã xác minh email (`auth, verified`)

### 5.1. Trang HTML & điều hướng thanh toán (`auth, verified`)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/bookmarks` | `bookmarks.index` | Trang HTML: danh sách bài viết đã lưu của người dùng. Không có query param |
| `GET` | `/onboarding/interests` | `onboarding.interests` | Trang HTML: chọn các chủ đề yêu thích sau khi đăng ký. Không có query param |
| `GET` | `/billing/portal` | `billing.portal` | Tạo phiên Stripe Billing Portal để quản lý thẻ/hủy gói → `303` redirect sang Stripe (chưa có `stripe_customer_id` hoặc lỗi Stripe → `302` `pricing` kèm flash `error`) |
| `GET` | `/billing/success` | `billing.success` | Trang đích sau khi thanh toán Stripe thành công (Stripe gắn `?session_id=…`) → `302` `profile.reading-pass` kèm flash `success` |

### 5.2. Form ghi dữ liệu (`auth, verified`)

- **`POST /billing/checkout`** (`billing.checkout`): khởi tạo phiên Stripe Checkout đăng ký gói VietFeed Pro.
  - Request: body rỗng (chỉ cần CSRF).
  - Response: `303` redirect sang Stripe Checkout. Nếu đã là Pro → `302` `profile.reading-pass` (flash `success`); đang có hóa đơn gia hạn lỗi → `302` `profile.reading-pass` (flash `error`); chưa cấu hình `STRIPE_PRO_PRICE_ID` hoặc Stripe lỗi → `302` `pricing` (flash `error`).

- **`POST /articles/{article:slug}/comments`** (`comments.store`): đăng bình luận mới hoặc trả lời bình luận trên bài viết (chặn nếu đang bị mute/ban).
  - Request (`body` ≤ 2000 ký tự; `parent_id` tùy chọn là ID bình luận cha):
    ```json
    {
      "body": "Bài phân tích khá rõ ràng.",
      "parent_id": null
    }
    ```
  - Response: `302` `back()` kèm flash `success` (hoặc flash `error` nếu bị hạn chế bình luận).

- **`PUT /comments/{comment}`** (`comments.update`): chỉnh sửa bình luận của chính mình (trả `403` nếu không phải tác giả; từ chối nếu đang bị hạn chế hoặc bình luận đã bị ẩn).
  - Request:
    ```json
    { "body": "Nội dung bình luận đã chỉnh sửa." }
    ```
  - Response: `302` `back()` kèm flash `success` (hoặc flash `error`).

- **`DELETE /comments/{comment}`** (`comments.destroy`): xóa bình luận (cho phép tác giả bình luận hoặc quản trị viên có quyền `comments.manage`; người khác nhận `403`).
  - Request: body rỗng (chỉ cần CSRF + `_method=DELETE`).
  - Response: `302` `back()` kèm flash `success`.

- **`POST /onboarding/interests`** (`onboarding.interests.save`): lưu danh sách ID chủ đề yêu thích đang hoạt động.
  - Request:
    ```json
    { "categories": ["01a215fb-468f-7000-8000-000000000010", "01a215fb-468f-7000-8000-000000000011"] }
    ```
  - Response: `302` `route('home')` kèm flash `success`.

- **`PUT /profile/preferences`** (`profile.preferences`): cập nhật danh sách chủ đề yêu thích trong hồ sơ.
  - Request:
    ```json
    { "categories": ["01a215fb-468f-7000-8000-000000000010"] }
    ```
  - Response: `302` `back()` kèm flash `status = "preferences-updated"`.

- **`PUT /profile/publishers`** (`profile.publishers`): lưu ưu tiên nguồn báo (`primary`, `extra`, `hidden`, hoặc `""` để bỏ chọn; tối đa 100 mục). Gửi `merge=true` khi đổi nhanh 1 báo ngay trên trang bài viết để gộp vào cấu hình sẵn có.
  - Request:
    ```json
    {
      "publishers": {
        "VnExpress": "primary",
        "Tuổi Trẻ": "extra",
        "Báo Khác": "hidden"
      },
      "merge": false
    }
    ```
  - Response: nếu `merge=true` → `302` `back()`; ngược lại → `302` `/profile?tab=so-thich#publishers-heading`; đều kèm flash `status = "publishers-updated"`.

- **`PATCH /ho-so/lich-su-doc`** (`profile.reading-history.update`): bật hoặc tắt ghi nhận lịch sử đọc.
  - Request:
    ```json
    { "enabled": true }
    ```
  - Response: `302` `route('profile.edit', ['tab' => 'so-thich'])` kèm flash `status = "reading-history-enabled"` hoặc `"reading-history-disabled"`.

- **`DELETE /ho-so/lich-su-doc`** (`profile.reading-history.destroy`): xóa toàn bộ lịch sử đọc của tài khoản.
  - Request: body rỗng (chỉ cần CSRF + `_method=DELETE`).
  - Response: `302` `route('profile.edit', ['tab' => 'so-thich'])` kèm flash `status = "reading-history-erased"`.

---

## 6. Học (`auth, verified`)

Trang `/hoc` và `/hoc/doc/{article}` mở cho mọi người; các route còn lại cần tài khoản đã xác minh email, không cần gói Pro. Mọi thao tác trên `{item}` và `{clipping}` (UUID) kiểm tra đúng chủ sở hữu, sai chủ trả `404`.

### 6.1. Trang HTML & polling trạng thái

| Method | Đường dẫn | Route name | Ý nghĩa & Query / Response |
|---|---|---|---|
| `GET` | `/hoc` | `study.index` | Trang HTML công khai (`throttle:public-pages`): sạp báo tiếng Nhật và tiếng Anh. Người đã đăng nhập thấy thêm sổ cắt báo, từ đã lưu và bài đang học. Query: `page`, `tu`, `mau` |
| `GET` | `/hoc/doc/{article}` | `study.read` | Trang HTML công khai (`throttle:public-pages`, `{article}` là UUID): trang đọc mở toàn văn bài báo trên sạp báo ngay trong VietFeed với ghi nguồn, bút Tra từ và cắt vào sổ cắt báo. Chỉ mở với các tờ nằm trong `config('study.reader_publishers')` đã có `ArticleText` sẵn sàng; bài khác trả `404` |
| `GET` | `/hoc/dan` | `study.paste` | Trang HTML: form dán văn bản tự học. Query tùy chọn: `title`, `url` (điền sẵn) |
| `GET` | `/hoc/nhan` | `study.capture` | Trang HTML: trang hướng dẫn/tiếp nhận nội dung từ bookmarklet/capture (`study.capture`). Không có query param |
| `GET` | `/hoc/{item}` | `study.show` | Trang HTML chi tiết bài học (nếu gắn với bài viết trên VietFeed sẽ `302` → `/articles/{slug}#hoc`). Khi gửi `Accept: application/json` (polling tiến trình tải bài) trả `200`: `{ "status": "fetching" }` (hoặc `"ready"` / `"failed"`) |

### 6.2. Tạo, tra nghĩa, lưu từ & xóa bài học

- **`POST /hoc/bai/{article}`** (`study.fromArticle`) — `throttle:20,1`: tạo hoặc mở bài học từ một bài viết VietFeed (dùng văn bản sẵn có, hoặc đẩy job `FetchStudyText` nếu tên miền nguồn được phép tải, hoặc fallback sang tóm tắt).
  - Request: body rỗng (chỉ cần CSRF).
  - Response: `302` → `/articles/{slug}#hoc`.

- **`POST /hoc/dan`** (`study.paste.store`) — `throttle:20,1`: tạo/cập nhật bài học từ văn bản người dùng dán.
  - Request (`title` ≤ 500, `source_url` tùy chọn phải bắt đầu bằng `https://` ≤ 2048, `text` ≤ 200000):
    ```json
    {
      "title": "Japan household spending rises",
      "source_url": "https://example.com/news/japan-spending",
      "text": "Household spending in Japan increased in October…"
    }
    ```
  - Response: `302` → trang bài học (`/hoc/{item}` hoặc `/articles/{slug}#hoc`).

- **`POST /hoc/nhan`** (`study.capture.store`) — `throttle:20,1`: nhận nội dung các đoạn văn được chụp (capture) từ trình duyệt và tạo/cập nhật bài học (trả JSON).
  - Request (`paragraphs`: 1–500 đoạn, mỗi đoạn ≤ 20000 ký tự):
    ```json
    {
      "title": "Bài báo tiếng Nhật",
      "url": "https://example.jp/article/123",
      "paragraphs": ["消費支出が前年同月比で増加した。", "…"]
    }
    ```
  - Response (`200`):
    ```json
    { "url": "https://vietfeed.app/hoc/01a215fb-468f-7000-8000-000000000099" }
    ```
    (Nếu lọc sạch không còn đoạn hợp lệ → `422` `{ "message": "Không tìm thấy nội dung văn bản hợp lệ." }`.)

- **`POST /hoc/{item}/tra`** (`study.lookup`) — `throttle:60,1`: tra một từ trong từ điển offline (Wiktionary tiếng Việt, JMdict). Câu hoặc từ không có trong từ điển thì trả `mode: "translate"` để trình duyệt tự dịch bằng Translator API của Chrome/Edge.
  - Request (`text` ≤ `config('study.lookup.max_sentence_chars', 400)` ký tự; `context` tùy chọn ≤ 600 ký tự):
    ```json
    {
      "text": "消費支出",
      "context": "日本の消費支出が前年同月比で増加した。"
    }
    ```
  - Response (`200`) — có trong từ điển:
    ```json
    {
      "mode": "word",
      "headword": "発表",
      "reading": "はっぴょう",
      "entries": [
        { "part_of_speech": "Danh từ", "reading": null, "lang": "en", "meanings": ["announcement; publication; presenting; statement"] }
      ],
      "sources": ["JMdict"]
    }
    ```
  - Response (`200`) — trình duyệt tự dịch:
    ```json
    { "mode": "translate", "source": "ja", "target": "vi" }
    ```
  - Khi `STUDY_LOOKUP_AI=true` (cần `GEMINI_API_KEY`), phần không có trong từ điển được gửi tới Gemini, tối đa `STUDY_LOOKUP_DAILY_CAP` lượt mỗi ngày (mặc định 200). Khi đó từ có thêm `part_of_speech`, `meanings`, `level` thay cho `entries`, còn câu trả `mode: "sentence"` với `translation` và `grammar`.
  - Lỗi riêng: `422` (bài chưa sẵn sàng hoặc đầu vào không hợp lệ), `429` (vượt hạn mức tra trong ngày), `503` (dịch vụ tra nghĩa tạm gián đoạn) — đều có dạng `{ "message": "…" }`.

- **`POST /hoc/{item}/tu`** (`study.words.store`) — `throttle:60,1`: lưu (hoặc cập nhật nếu trùng `headword` + `lang`) một từ vựng vào sổ từ của bài học.
  - Request (`headword` ≤ 40, `reading` ≤ 60, `meaning` ≤ 200, `sentence` ≤ 300):
    ```json
    {
      "headword": "消費支出",
      "reading": "しょうひししゅつ",
      "meaning": "chi tiêu tiêu dùng",
      "sentence": "日本の消費支出が前年同月比で増加した。"
    }
    ```
  - Response (`201`):
    ```json
    {
      "word": {
        "id": "01a215fb-468f-7000-8000-000000000101",
        "headword": "消費支出",
        "reading": "しょうひししゅつ",
        "meaning": "chi tiêu tiêu dùng",
        "sentence": "日本の消費支出が前年同月比で増加した。",
        "lang": "ja"
      }
    }
    ```

- **`DELETE /hoc/{item}`** (`study.destroy`): xóa bài học của người dùng.
  - Request: body rỗng (chỉ cần CSRF + `_method=DELETE`).
  - Response: nếu gắn với bài viết VietFeed → `302` `articles.show` (flash `success`); ngược lại → `302` `study.index` (flash `status`).

### 6.3. Lưu từ khi đọc bài (`throttle:60,1`)

- **`POST /tra-tu/luu`** (`lookup.words.store`): `lang` (`en` | `ja`), `headword` (tối đa 60), tùy chọn `reading`, `meaning` (200), `sentence` (300), `article_id`. Trả `201` `{ "saved": true }`; lưu lại từ đã có thì cập nhật.
- **`DELETE /tra-tu/luu`** (`lookup.words.destroy`): `lang`, `headword`. JSON trả `204`; form HTML chuyển về `/hoc`.
- Từ đã lưu hiện trong trang `/hoc` (phân trang 24 mục, query `tu`).

### 6.4. Sổ cắt báo

- **`POST /hoc/mau`** (`study.clippings.store`): `lang` (`en` | `ja`), `text` (tối đa 300), tùy chọn `article_id` để giữ đường về bài gốc. Trả `201` `{ "id": "…", "text": "…", "marks": [] }`.
- **`PATCH /hoc/mau/{clipping}`** (`study.clippings.update`): `marks` là danh sách `[từ, đến, kiểu]`, kiểu là `mark` (tô) hoặc `u` (gạch chân), vị trí tính theo đơn vị UTF-16 như trong trình duyệt. Trả `204`.
- **`DELETE /hoc/mau/{clipping}`** (`study.clippings.destroy`): trả `204`.

---

## 7. Quản trị viên (`auth, admin, can:<ability>`)

Mọi route `/admin/*` đều yêu cầu phiên đăng nhập (`auth`), vai trò `admin`/`super_admin` (`admin`) và quyền Gate tương ứng (`can:<ability>`). Form ghi dữ liệu trả redirect kèm flash `success` hoặc `error`. Các route mà trang quản trị gọi bằng `fetch` (báo cáo, kháng cáo, ẩn bình luận, duyệt tóm tắt, bật/tắt và lấy lại nguồn tin, bật/tắt chủ đề, thử lại tiến trình) trả JSON khi có `Accept: application/json`: `{"message": "…", "undo": {"url": "…", "method": "PATCH", "data": {}}}` (`undo` chỉ có khi hoàn tác được), hoặc `422` với `{"message": "…"}`.

### 7.1. Quyền `admin-dashboard` (mọi `admin` & `super_admin`)

| Method | Đường dẫn | Route name | Ý nghĩa |
|---|---|---|---|
| `GET` | `/admin/dashboard` | `admin.dashboard` | Trang HTML "Hôm nay": báo cáo, kháng cáo, bản tóm tắt chờ duyệt, nguồn tin lỗi và tiến trình bị kẹt (mỗi phần theo quyền của người xem), kèm số liệu trong ngày. Người đọc mới và số Pro cần `users.manage`; tên và tình trạng nguồn tin cần `content.manage` hoặc `operations.manage` |
| `GET` | `/admin/figures` | `admin.figures` | Trang HTML "Số liệu": tổng số, biểu đồ 30 ngày, chủ đề, nguồn tin, bài được lưu và Boost nhiều nhất. Số liệu tài khoản và nguồn tin theo quyền như `/admin/dashboard` |
| `GET` | `/admin/find` | `admin.find` | JSON cho ô tìm nhanh. Query: `q` (từ 2 ký tự). Trả tài khoản, nguồn tin, bài viết theo quyền của người gọi |

### 7.2. Quyền `content.manage`

#### Bài viết (`/admin/articles`)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/articles` | `admin.articles.index` | Trang HTML: danh sách bài viết (20/trang). Query: `q`, `category` (slug), `source` (UUID), `date_from`, `date_to`, `sort=boosts\|bookmarks`, `page` |
| `GET` | `/admin/articles/{article}` | `admin.articles.show` | Trang HTML: chi tiết bài viết, bình luận và lượt mở khóa Reading Pass |
| `GET` | `/admin/articles/{article}/edit` | `admin.articles.edit` | Trang HTML: form chỉnh sửa bài viết |
| `PUT\|PATCH` | `/admin/articles/{article}` | `admin.articles.update` | Cập nhật thông tin bài viết (không đổi `slug`) → `302` `admin.articles.index` (flash `success`) |
| `DELETE` | `/admin/articles/{article}` | `admin.articles.destroy` | Xóa một bài viết → `302` `back()` (flash `success`) |
| `POST` | `/admin/articles/bulk-destroy` | `admin.articles.bulk-destroy` | Xóa hàng loạt bài viết theo mảng `ids` → `302` `back()` (flash `success`, hoặc `error` nếu mảng rỗng) |

Request mẫu — `PUT|PATCH /admin/articles/{article}` (`category_id`/`source_id` cho phép `nullable` nếu bài cũ chỉ còn snapshot):
```json
{
  "title": "Tiêu đề bài viết đã biên tập",
  "description": "Đoạn mô tả ngắn…",
  "image_url": "https://cdn.example.com/images/cover.jpg",
  "category_id": "01a215fb-468f-7000-8000-000000000010",
  "source_id": "01a215fb-468f-7000-8000-000000000020",
  "published_at": "2026-12-08 10:30:00"
}
```
Request mẫu — `POST /admin/articles/bulk-destroy`:
```json
{
  "ids": [
    "01a215fb-468f-7000-8000-000000000002",
    "01a215fb-468f-7000-8000-000000000003"
  ]
}
```

#### Chủ đề (`/admin/categories`)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/categories` | `admin.categories.index` | Trang HTML: danh sách chủ đề (20/trang). Query: `q`, `status=active\|inactive`, `sort=name\|articles_count`, `dir=asc\|desc`, `page` |
| `GET` | `/admin/categories/create` | `admin.categories.create` | Trang HTML: form tạo chủ đề mới |
| `POST` | `/admin/categories` | `admin.categories.store` | Tạo chủ đề mới (mặc định `is_active=true`) → `302` `admin.categories.index` (flash `success`) |
| `GET` | `/admin/categories/{category}` | `admin.categories.show` | Chuyển hướng thẳng `302` → `admin.categories.edit` |
| `GET` | `/admin/categories/{category}/edit` | `admin.categories.edit` | Trang HTML: form chỉnh sửa chủ đề |
| `PUT\|PATCH` | `/admin/categories/{category}` | `admin.categories.update` | Cập nhật chủ đề → `302` `admin.categories.index` (flash `success`) |
| `DELETE` | `/admin/categories/{category}` | `admin.categories.destroy` | Xóa chủ đề (từ chối nếu còn bài viết/nguồn tin → `302` `back()` flash `error`; thành công → `302` `admin.categories.index` flash `success`) |
| `PATCH` | `/admin/categories/{category}/toggle-active` | `admin.categories.toggle-active` | Bật hoặc tắt chủ đề theo `active` (`0`/`1`, bắt buộc) → `302` `back()` (flash `success`) |

Request mẫu — `POST /admin/categories` & `PUT|PATCH /admin/categories/{category}` (`slug` chỉ gồm `a-z`, `0-9`, `-`):
```json
{
  "name": "Công nghệ",
  "slug": "cong-nghe",
  "is_active": true
}
```

#### Nguồn tin (`/admin/sources` — phần quản trị nội dung)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/sources` | `admin.sources.index` | Trang HTML: danh sách nguồn RSS (20/trang). Query: `q`, `sort=name\|articles_count\|last_fetched_at`, `dir=asc\|desc`, `page` |
| `GET` | `/admin/sources/create` | `admin.sources.create` | Trang HTML: form thêm nguồn RSS |
| `POST` | `/admin/sources` | `admin.sources.store` | Tạo nguồn RSS mới → `302` `admin.sources.index` (flash `success`) |
| `GET` | `/admin/sources/{source}` | `admin.sources.show` | Trang HTML: chi tiết nguồn, 15 bài gần nhất (query `page`) và 15 log thu thập gần nhất |
| `GET` | `/admin/sources/{source}/edit` | `admin.sources.edit` | Trang HTML: form chỉnh sửa nguồn RSS |
| `PUT\|PATCH` | `/admin/sources/{source}` | `admin.sources.update` | Cập nhật nguồn RSS → `302` `admin.sources.index` (flash `success`) |
| `DELETE` | `/admin/sources/{source}` | `admin.sources.destroy` | Xóa nguồn RSS → `302` `admin.sources.index` (flash `success`) |
| `PATCH` | `/admin/sources/{source}/toggle-active` | `admin.sources.toggle-active` | Bật hoặc tắt nguồn RSS theo `active` (`0`/`1`, bắt buộc) → `302` `back()` (flash `success`) |

Request mẫu — `POST /admin/sources` & `PUT|PATCH /admin/sources/{source}` (`prestige` 1–5, mặc định `3`):
```json
{
  "name": "VnExpress – Kinh doanh",
  "url": "https://vnexpress.net/kinh-doanh",
  "feed_url": "https://vnexpress.net/rss/kinh-doanh.rss",
  "logo_url": "https://vnexpress.net/favicon.ico",
  "category_id": "01a215fb-468f-7000-8000-000000000010",
  "is_active": true,
  "prestige": 4
}
```

### 7.3. Quyền `comments.manage`

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/comments` | `admin.comments.index` | Trang HTML: danh sách bình luận mới nhất (25/trang). Query: `q` (tìm theo nội dung), `show=visible\|hidden`, `page` |
| `POST` | `/admin/comments/visibility` | `admin.comments.visibility` | Ẩn hoặc hiện lại tối đa 50 bình luận: `ids[]`, `hidden=1\|0`. Mỗi lần đều ghi vào lịch sử quyết định. Bình luận bị ẩn bởi một mức phạt chỉ hiện lại khi mức phạt được thu hồi |
| `DELETE` | `/admin/comments/{comment}` | `admin.comments.destroy` | Xóa một bình luận (body rỗng) → `302` `back()` (flash `success`) |

### 7.4. Quyền `moderation.manage`

#### Báo cáo vi phạm (`/admin/reports`)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/reports` | `admin.reports.index` | Trang HTML: hộp thư hồ sơ báo cáo hoặc hàng đợi ưu tiên từ Redis. Query: `status=pending\|actioned\|dismissed\|false_report`, `reason=hate_speech\|harassment\|spam\|misinformation\|sexual_content\|other`, `q` (≤ 200), `view=queue`, `page` |
| `GET` | `/admin/reports/{report}` | `admin.reports.show` | Trang HTML: chi tiết hồ sơ báo cáo và lịch sử liên quan (`404` nếu không tồn tại) |
| `PUT\|PATCH` | `/admin/reports/{report}` | `admin.reports.update` | Quyết định mọi báo cáo đang chờ của một bình luận: bỏ qua, chỉ ẩn bình luận, hoặc xử phạt → `302` `back()` (flash `success` hoặc `error`) |
| `POST` | `/admin/reports/{report}/undo` | `admin.reports.undo` | Hoàn tác quyết định `decision` (op id, bắt buộc) và mở lại báo cáo: gỡ mức phạt hoặc hiện lại bình luận đi kèm, ghi thêm một mục lịch sử. Từ chối nếu đã có quyết định mới hơn hoặc người bị phạt đã kháng cáo |

Request mẫu — `PUT|PATCH /admin/reports/{report}` (`status`: `dismissed | false_report | hide | warning | mute | temporary_ban | permanent_ban`; bốn mức phạt cần `reason`, `mute` và `temporary_ban` cần `duration_days`, có thể thêm `hide_comment`):
```json
{
  "status": "dismissed",
  "note": "Nội dung bình luận không vi phạm quy tắc cộng đồng."
}
```

#### Biện pháp xử lý / Sanction (`/admin/sanctions`)

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/sanctions` | `admin.sanctions.index` | Trang HTML: danh sách quyết định xử phạt và số kháng cáo chờ duyệt. Query: `type=warning\|mute\|temporary_ban\|permanent_ban`, `status=active\|expired\|revoked\|pending_appeal`, `q` (≤ 200), `page` |
| `POST` | `/admin/sanctions` | `admin.sanctions.store` | Áp dụng biện pháp xử phạt mới (lệnh cấm `temporary_ban`/`permanent_ban` đồng thời thu hồi mọi API token của người dùng; chỉ `super_admin` mới được ban `admin`) → `302` `admin.sanctions.index` (flash `success`; lỗi → `302` `back()` flash `error`) |
| `GET` | `/admin/sanctions/{sanction}` | `admin.sanctions.show` | Trang HTML: chi tiết biện pháp xử lý và nội dung kháng cáo (`404` nếu không tồn tại) |
| `PUT\|PATCH` | `/admin/sanctions/{sanction}` | `admin.sanctions.update` | Duyệt hoặc từ chối kháng cáo đang chờ → `302` `back()` (flash `success` hoặc `error`) |
| `POST` | `/admin/sanctions/{sanction}/revoke` | `admin.sanctions.revoke` | Thu hồi biện pháp xử lý đang hiệu lực → `302` `admin.sanctions.index` (flash `success`; lỗi → `302` `back()` flash `error`) |

Request mẫu — `POST /admin/sanctions` (`duration_days` 1–365 dùng cho `mute`/`temporary_ban`; `report_id`, `hide_comment`, `note` tùy chọn):
```json
{
  "user_id": "6760a1b2c3d4e5f60718293a",
  "report_id": "01a215fb-468f-7000-8000-000000000300",
  "type": "mute",
  "reason": "Lặp lại bình luận quấy rối sau khi đã nhắc nhở.",
  "duration_days": 7,
  "hide_comment": true,
  "note": "Ẩn bình luận gốc kèm khóa bình luận 7 ngày."
}
```
Request mẫu — `PUT|PATCH /admin/sanctions/{sanction}` (`appeal_status`: `approved | denied`):
```json
{
  "appeal_status": "approved",
  "note": "Chấp nhận kháng cáo sau khi đối chiếu ngữ cảnh."
}
```
Request mẫu — `POST /admin/sanctions/{sanction}/revoke`:
```json
{
  "note": "Gỡ xử phạt sớm theo quyết định kiểm duyệt."
}
```

### 7.5. Quyền `operations.manage`

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/processing` | `admin.processing.index` | Trang HTML: giám sát hàng đợi/stream xử lý Story (`timeline`, `graph`) và kiểm duyệt (`moderation`). Không có query param |
| `POST` | `/admin/processing/retry` | `admin.processing.retry` | Đẩy lại (replay) một entry lỗi trong Redis Stream → `302` `admin.processing.index` (flash `success` hoặc `error`) |
| `GET` | `/admin/sources/health` | `admin.sources.health` | Trang HTML: bảng theo dõi sức khỏe nguồn RSS (15/trang) và 20 log thu thập toàn hệ thống trong 7 ngày. Query: `q`, `category` (ID), `status=healthy\|warning\|failed\|stale\|critical\|disabled\|never_fetched`, `sort=name\|health_status\|last_successful_fetch_at\|consecutive_failures`, `dir=asc\|desc`, `page` |
| `POST` | `/admin/sources/{source}/test` | `admin.sources.test` | Chạy kiểm tra đọc RSS tức thì cho một nguồn (body rỗng) → `302` `back()` kèm flash `success` và mảng flash `test_result` (`source`, `status`, `http_status`, `items_found`, `valid_items`, `invalid_items`, `missing_image_count`, `date_parse_error_count`, `duration_ms`, `sample_items`, `error_type`, `error_message`) |
| `POST` | `/admin/sources/{source}/retry` | `admin.sources.retry` | Đưa job `FetchSourceFeedJob` vào hàng đợi thu thập lại nguồn (body rỗng) → `302` `back()` (flash `success`) |

Request mẫu — `POST /admin/processing/retry` (`section`: `timeline | graph | moderation`; `id`: Redis Stream ID khớp `/^\d+-\d+$/`):
```json
{
  "section": "timeline",
  "id": "1733640000000-0"
}
```

### 7.6. Quyền `stories.review`

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/stories` | `admin.stories.index` | Trang HTML: danh sách các Story gần nhất và trạng thái bản tóm tắt AI. Không có query param |
| `GET` | `/admin/stories/{story}` | `admin.stories.show` | Trang HTML: chi tiết Story (`{story}` UUID), bài bằng chứng, bản nháp AI và lịch sử duyệt (`404` nếu không tồn tại) |
| `POST` | `/admin/stories/{story}/accept` | `admin.stories.accept` | Duyệt xuất bản bản nháp tóm tắt AI hiện tại của Story → `302` `admin.stories.show` (flash `success` hoặc `error` nếu bản nháp đã cũ) |
| `POST` | `/admin/stories/{story}/reject` | `admin.stories.reject` | Từ chối bản nháp tóm tắt AI hiện tại của Story → `302` `admin.stories.show` (flash `success` hoặc `error`) |
| `POST` | `/admin/stories/{story}/retry` | `admin.stories.retry` | Đưa yêu cầu tạo lại bản tóm tắt AI cho Story vào hàng đợi (body rỗng) → `302` `admin.stories.show` (flash `success` hoặc `error`) |

Request mẫu — `POST /admin/stories/{story}/accept` & `POST /admin/stories/{story}/reject`:
```json
{
  "candidate_id": "01a215fb-468f-7000-8000-000000000500",
  "story_version": 5,
  "note": "Trích dẫn đúng nguồn bằng chứng."
}
```

### 7.7. Quyền `users.manage`

> Kiểm tra bổ sung theo từng đối tượng (`manage-user-account`): `admin` có `users.manage` chỉ được thao tác trên tài khoản có `role=user`; chỉnh sửa `admin`/`super_admin` hoặc gửi trường `role`/`permissions` yêu cầu `super_admin` (vi phạm trả `403` và ghi audit từ chối).

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/users` | `admin.users.index` | Trang HTML: danh sách người dùng (20/trang) kèm thống kê bình luận, bookmark, Reading Pass. Query: `q` (tên/email), `plan=pro`, `synthetic=1` (xem tài khoản tổng hợp), `page` |
| `GET` | `/admin/users/{user}/edit` | `admin.users.edit` | Trang HTML: form chỉnh sửa thông tin & phân quyền người dùng |
| `PUT\|PATCH` | `/admin/users/{user}` | `admin.users.update` | Cập nhật tên, email (đổi email sẽ bỏ xác minh & thu hồi API token), và (chỉ `super_admin`) `role`/`permissions` → `302` `admin.users.index` (hoặc `admin.dashboard`/`home` nếu `super_admin` tự hạ quyền chính mình) kèm flash `success` |
| `DELETE` | `/admin/users/{user}` | `admin.users.destroy` | Lên lịch xóa tài khoản người dùng (khóa ngay, thu hồi API token; chỉ quản trị viên khôi phục được trong thời hạn chờ) → `302` `back()` (flash `success`) |
| `POST` | `/admin/users/{user}/recover` | `admin.users.recover` | Khôi phục tài khoản đang chờ xóa (body rỗng) → `302` `back()` (flash `success`) |

Request mẫu — `PUT|PATCH /admin/users/{user}` (`role` và `permissions` chỉ gửi khi người gọi là `super_admin`; `permissions` bị cấm nếu `role !== "admin"`):
```json
{
  "name": "Trần Quản Trị",
  "email": "quantri@example.com",
  "role": "admin",
  "permissions": ["content.manage", "comments.manage"]
}
```

### 7.8. Quyền `data.export`

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/data` | `admin.data.index` | Trang HTML: giao diện xuất dữ liệu nội dung công khai (và phần sao lưu nếu tài khoản đồng thời có quyền `data.backup`), kèm lịch sử thao tác gần đây từ Cassandra (`data_operations_by_day`) |
| `GET` | `/admin/data/export` | `admin.data.export` | Stream tệp xuất dữ liệu bằng MongoDB cursor (`StreamedResponse`, không tải toàn bộ vào RAM). Query: `dataset=articles\|sources\|categories\|stories`, `format=csv\|jsonl`, `date_from` & `date_to` (tùy chọn, chỉ áp dụng cho `articles`). CSV có UTF-8 BOM và vô hiệu hóa công thức (CSV injection cho ô bắt đầu bằng `=`, `+`, `-`, `@`, tab/CR); tuyệt đối chỉ gồm trường nội dung công khai (không xuất `users`, mật khẩu, email, token hay thanh toán). Mỗi lần xuất đều ghi audit vào Cassandra (bảng `data_operations_by_day`, khởi tạo tường minh bằng `php artisan data:audit schema`) |

### 7.9. Quyền `data.backup`

> Khóa Redis (`data:backup:lock:v1` trên kết nối `nosql`) ngăn 2 tác vụ sao lưu chạy song song. Job `CreateContentBackupJob` chỉ đọc 4 collection nội dung (`categories`, `sources`, `articles`, `stories`) với projection allowlist tường minh bằng driver MongoDB của ứng dụng, không ghi bất kỳ collection nào, lưu `<collection>.jsonl.gz` + `manifest.json` (số document, SHA-256, thời điểm) vào disk cục bộ `backups` (`storage/app/backups/<timestamp>/`, không public) và tự động cắt giữ tối đa `DATA_BACKUP_MAX_RETAINED` bản (mặc định 10). Mỗi lần tạo, tải xuống và xóa bản sao lưu đều ghi audit vào Cassandra (`data_operations_by_day`, khởi tạo bằng `php artisan data:audit schema`).

| Method | Đường dẫn | Route name | Ý nghĩa & Phản hồi |
|---|---|---|---|
| `GET` | `/admin/data/backups` | `admin.data.backups.index` | Trang HTML: trang Dữ liệu hiển thị danh sách bản sao lưu và lịch sử thao tác (dành cho admin chỉ có quyền `data.backup`) |
| `POST` | `/admin/data/backups` | `admin.data.backups.store` | Đẩy `CreateContentBackupJob` vào hàng đợi (từ chối nếu đang có bản sao lưu giữ khóa Redis) → `302` kèm flash `success` hoặc `error` |
| `GET` | `/admin/data/backups/{backup}/download` | `admin.data.backups.download` | Đóng gói tạm và tải xuống tệp `.zip` gồm `manifest.json` và 4 tệp `.jsonl.gz` của một bản sao lưu hoàn tất (`{backup}` khớp `Ymd-His[-xxxx]`, trả `404` nếu không tồn tại/chưa hoàn tất) |
| `DELETE` | `/admin/data/backups/{backup}` | `admin.data.backups.destroy` | Xóa thư mục bản sao lưu cũ khỏi disk cục bộ `backups` → `302` kèm flash `success` hoặc `error` |

> **Khôi phục (Restore) chỉ thực hiện qua CLI/script (không hỗ trợ từ UI):** giải nén tệp `.zip` đã tải về, kiểm tra checksum SHA-256 theo `manifest.json`, sau đó khôi phục từng collection vào MongoDB bằng `gzip -dc <collection>.jsonl.gz | mongoimport --db <db> --collection <collection>` (hoặc diễn tập/khôi phục toàn bộ stack bằng `scripts/nosql/backup-restore.sh`).

### 7.10. Quyền `super-admin` (chỉ `super_admin`)

| Method | Đường dẫn | Route name | Ý nghĩa |
|---|---|---|---|
| `GET` | `/admin/authorization/audit` | `admin.authorization.audit` | Trang HTML: nhật ký kiểm toán thay đổi phân quyền và các lần từ chối đặc quyền (đọc từ Cassandra, tối đa 50 sự kiện trong 30 ngày gần nhất). Không có query param |

---

## 8. API Token cho App (`/api/v1`)

Access token sống 15 phút (`900s`), refresh token sống 30 ngày (`2592000s`), kiểm tra hạn theo đồng hồ Redis (`nosql`). Mỗi lần refresh sẽ xoay vòng cặp token; nếu refresh token đã dùng bị gửi lại, toàn bộ họ token bị thu hồi (`401` `refresh_token_reused` / `token_family_revoked`). Đổi mật khẩu, đổi email, bị cấm, hạ quyền hoặc xóa tài khoản đều tăng `api_token_epoch` và thu hồi toàn bộ token.

```mermaid
sequenceDiagram
  App->>API: POST /api/v1/auth/login {email, password}
  API-->>App: access_token (15') + refresh_token (30d)
  App->>API: GET /api/v1/auth/me (Bearer access_token)
  App->>API: POST /api/v1/auth/refresh {refresh_token}
  API-->>App: cặp token mới (refresh cũ hết hiệu lực)
  App->>API: POST /api/v1/auth/logout (Bearer access_token)
```

### `POST /api/v1/auth/login` (route name: `—`, middleware: `api`)
Đăng nhập lấy cặp Bearer token (stateless, `Cache-Control: no-store`). Giới hạn đăng nhập sai: 5 lần/phút theo `sha256(email|IP)` và 30 lần/phút theo IP; từ chối tài khoản đang bị cấm hoặc đang chờ xóa (`401 invalid_credentials`).

Request:
```json
{
  "email": "ban@example.com",
  "password": "mat-khau-cua-ban"
}
```
Response (`200`):
```json
{
  "token_type": "Bearer",
  "access_token": "<access_token>",
  "refresh_token": "<refresh_token>",
  "expires_in": 900,
  "refresh_expires_in": 2592000
}
```

### `POST /api/v1/auth/refresh` (route name: `—`, middleware: `api`, `throttle:10,1,api-refresh`)
Đổi `refresh_token` lấy cặp token mới cùng họ (`Cache-Control: no-store`). Access token cũ vẫn dùng được đến hết hạn riêng nếu họ token chưa bị thu hồi.

Request:
```json
{ "refresh_token": "<refresh_token>" }
```
Response (`200`):
```json
{
  "token_type": "Bearer",
  "access_token": "<new_access_token>",
  "refresh_token": "<new_refresh_token>",
  "expires_in": 900,
  "refresh_expires_in": 2592000
}
```

### `GET /api/v1/auth/me` (route name: `—`, middleware: `api, ApiBearer`)
Lấy thông tin cơ bản của tài khoản gắn với Bearer token hiện tại.

Response (`200`):
```json
{
  "user": {
    "id": "6760a1b2c3d4e5f60718293a",
    "name": "Nguyễn Văn A",
    "email": "ban@example.com",
    "email_verified": true
  }
}
```

### `POST /api/v1/auth/logout` (route name: `—`, middleware: `api, ApiBearer`)
Thu hồi duy nhất họ token (token family) đang dùng (không đăng xuất phiên Blade web).

Request: body rỗng.

Response (`200`):
```json
{ "status": "logged_out" }
```

### `POST /api/v1/boosts/toggle` (route name: `—`, middleware: `api, ApiBearer`)
Thêm hoặc gỡ đề xuất (boost) một bài viết. Kiểm tra email đã xác minh (`403 email_unverified`) và quyền boost (`403 interaction_forbidden`).

Request:
```json
{ "article_id": "01a215fb-468f-7000-8000-000000000002" }
```
Response (`200`):
```json
{ "action": "added", "count": 1 }
```

### `GET /api/v1/stories/{story}` (route name: `—`, middleware: `api, ApiBearer`)
Đọc dữ liệu StoryLens của một Story (`{story}` là UUID) cho ứng dụng dùng Bearer token. Cấu trúc JSON trả về giống `GET /stories/{story}/sections` (`story`, `evidence`, `sections`, `brief`).

---

## 9. Nội bộ & Webhook

### `POST /stripe/webhook` (`stripe.webhook`) — không qua middleware `web`
Nhận sự kiện bất đồng bộ từ Stripe để đồng bộ trạng thái gói Pro trong MongoDB (`checkout.session.completed`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`; các loại sự kiện khác được ghi nhận và bỏ qua).

Request: raw JSON sự kiện Stripe kèm header `Stripe-Signature: t=…,v1=…`:
```json
{
  "id": "evt_1QExample000000000001",
  "type": "customer.subscription.updated",
  "created": 1733640000,
  "data": {
    "object": {
      "id": "sub_1QExample000000000001",
      "customer": "cus_Example000001",
      "status": "active"
    }
  }
}
```
Response (plain text):
- `200`: `OK`
- `400`: `Invalid webhook` (chữ ký hoặc cấu trúc sự kiện không hợp lệ)
- `503`: `Webhook temporarily unavailable` (thiếu `STRIPE_WEBHOOK_SECRET` hoặc tạm lỗi xử lý/khóa đồng thời — Stripe sẽ gửi lại)

### Hệ thống tìm kiếm (`SEARCH_DRIVER`: Redis 8.4 Query Engine)

`SearchController` và `ArticleController` gọi qua interface `App\Search\SearchEngine` (`config/search.php`, biến `SEARCH_DRIVER=like|redis`):

- **`redis` (mặc định production/demo):** chạy trực tiếp trên Redis 8.4 Query Engine (DB 0, prefix `vf:s:{env}:doc:`, cửa sổ 30 ngày, lọc theo `@edition`). Hỗ trợ `BM25STD` (tiếng Việt có/không dấu, bigram `_`, bigram kanji/katakana) và `FT.HYBRID` (`COMBINE RRF` với vector `gemini-embedding-2` 768 chiều `FLOAT16` khi `AI_PROVIDER=gemini`, cache truy vấn 10 phút, timeout 400 ms, giới hạn `AI_EMBED_DAILY_CAP`). Khi Redis lỗi hoặc chỉ có hiragana, tự quay về `LIKE` / bài cùng chuyên mục; khi kết quả xếp hạng < 10 bài sẽ tự nạp thêm bài khớp `LIKE`.
- **`like`:** chỉ dùng truy vấn `LIKE` trên MongoDB.

---

## 10. Cách thử nhanh

Đặt biến môi trường gốc (ví dụ môi trường cục bộ `http://127.0.0.1:8000`):

```bash
BASE_URL="http://127.0.0.1:8000"
```

### 1. Tìm kiếm nhanh công khai (không cần xác thực)

```bash
curl -sS "$BASE_URL/api/live-search?q=gia+vang"
```

### 2. Đăng nhập lấy API token rồi gọi `/api/v1/auth/me`

```bash
curl -sS -X POST "$BASE_URL/api/v1/auth/login" \
  -H "Content-Type: application/json" \
  -d '{"email":"ban@example.com","password":"<mat_khau>"}'
```

Lấy `access_token` từ kết quả trả về rồi gọi các endpoint bảo vệ bởi `ApiBearer`:

```bash
curl -sS "$BASE_URL/api/v1/auth/me" \
  -H "Authorization: Bearer <access_token>"
```

### 3. Bật/tắt đề xuất bài viết qua `/api/v1/boosts/toggle`

```bash
curl -sS -X POST "$BASE_URL/api/v1/boosts/toggle" \
  -H "Authorization: Bearer <access_token>" \
  -H "Content-Type: application/json" \
  -d '{"article_id":"01a215fb-468f-7000-8000-000000000002"}'
```

### 4. Lưu ý CSRF khi gọi form `POST` / AJAX trên web

Mọi route ghi dữ liệu thuộc nhóm `web` (như `POST /an-ban`, `POST /bookmarks/toggle`, `POST /hoc/{item}/tra`, hay các form `/admin/*`) yêu cầu cookie phiên hợp lệ **và** token CSRF:
- Gửi header `X-CSRF-TOKEN: <token>` (lấy từ thẻ `<meta name="csrf-token">` trên HTML) hoặc field `_token` trong form body.
- Dùng `curl -c cookies.txt -b cookies.txt` để giữ cookie phiên xuyên suốt các request; nếu thiếu hoặc sai token, Laravel sẽ trả `419`.

---

Đã liệt kê 131/131 route
