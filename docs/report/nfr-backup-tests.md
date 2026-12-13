# VietFeed — Yêu cầu phi chức năng, đặc tính dữ liệu, sao lưu và kiểm thử

> Dùng cho báo cáo đồ án NoSQL: mục **3.4 NFR**, **3.5 Yêu cầu dữ liệu (3V)**, **5.6 Import/export,
> backup, restore** và **7.1 Kiểm thử chức năng** của template SRS/SDS. Đi cùng
> [`access-patterns.md`](access-patterns.md) (AP-xx, Q-xx). Số liệu đo trên stack dev local ngày
> 2026-12-13; dòng nào chưa đo ghi rõ "chưa đo".

## 1. Yêu cầu phi chức năng (mục 3.4)

| Mã | Nhóm | Yêu cầu (đo được) | Cách kiểm chứng | Kết quả hiện tại |
|---|---|---|---|---|
| NFR-01 | Hiệu năng | Trang chuyên mục (AP-02) và mở bài (AP-01) không quét toàn collection: số document đọc ≤ số bài hiển thị | `explain('executionStats')` (Q-M10) | Đạt: 12 doc / `IXSCAN` (trước: 4.366 doc / `COLLSCAN`) |
| NFR-02 | Hiệu năng | Ticker/trending (AP-10) và hạn mức Reading Pass (AP-12) trả lời từ Redis, không chạm Mongo | Đọc code `Trending`, `ReadingPassQuota`; test `RedisStreamsTest`, `ReadingPassNosqlTest` | Đạt (test xanh) |
| NFR-03 | Sẵn sàng | Redis hoặc Neo4j projection lỗi thì trang bài vẫn mở được, thao tác bookmark/boost vẫn thành công, dữ liệu phụ được phát lại sau | `InteractionsMongoTest::test_redis_outage_keeps_action_successful_…`, `StoryPageProjectionsTest`, quy trình khôi phục trong `docs/database/nosql-local.md` | Đạt (test xanh) |
| NFR-04 | Nhất quán | Bookmark/boost/bình luận: strong trên 1 document (unique index); trending, lịch sử, đồ thị: eventual, chậm tối đa vài giây | Unique index + test idempotent (`RedisStreamsTest::test_trending_is_idempotent_…`) | Đạt |
| NFR-05 | Bảo mật | Mật khẩu băm; phân quyền 3 role kiểm ở mọi route admin; token API mờ (opaque) có TTL, xoay vòng, phát hiện dùng lại; CSDL chỉ nghe 127.0.0.1 | `AuthorizationTest`, `ApiTokensTest`, `docker-compose.yml` | Đạt (test xanh). Cassandra dev chưa bật xác thực (đã ghi trong compose) |
| NFR-06 | Sao lưu | Khôi phục được từng CSDL; drill xoá → khôi phục → đếm lại khớp 100% | `scripts/nosql/backup-restore.sh` (mục 3) | Đạt trên dev, mỗi CSDL < 1 phút |
| NFR-07 | Chi phí AI | Tra nghĩa (chế độ học) có giới hạn 200 lượt mới/người/ngày, câu trả lời được cache dùng chung | `StudyLookupTest` | Đạt (nhánh `feat/study-lookup`, chưa merge) |
| NFR-08 | Hiệu năng | Trang chủ p95 < 300 ms ở 20 người dùng đồng thời | k6 / JMeter trên máy demo | Chưa đo |

## 2. Đặc tính dữ liệu 3V (mục 3.5a)

Số lượng là số thật trên dev ngày 2026-12-13; tốc độ là ước lượng theo lịch chạy và cấu hình.

| Nhóm dữ liệu | Volume | Velocity | Variety | Vòng đời / TTL | CSDL |
|---|---|---|---|---|---|
| Bài viết | 4.377 bài, ~5 MB nén (mongodump) | ghi: 49 nguồn × mỗi 30 phút; đọc: mọi trang | bán cấu trúc: bản VN/JP/Quốc tế, snapshot nguồn, ảnh tuỳ chọn | vĩnh viễn | MongoDB |
| Người dùng, nguồn, chuyên mục | 13 user, 49 nguồn, 10 chuyên mục | ít ghi, đọc mỗi request | document có mảng quyền, sở thích; `categories`/`sources` có `$jsonSchema` validator | vĩnh viễn | MongoDB |
| Phiên, cache, hàng đợi | vài chục key | mỗi request | key-value, list, hash | phiên 120 phút, cache vài phút | Redis |
| Trending, hạn mức, stream sự kiện | 31 bài trong trending, 14 key ở DB 2 | mỗi bookmark/boost/mở bài | sorted set, stream, Lua, Pub/Sub | trending trượt theo thời gian; stream cắt theo độ dài | Redis |
| Lịch sử đọc, hoạt động, Story, fetch nguồn, audit | 15 đọc + 10 hoạt động + 10 Story + 29 fetch + 7 audit (dev) | append-only theo sự kiện | bản ghi theo thời gian | theo tháng/ngày (partition bucket) | Cassandra |
| Đồ thị Story–Article–Source–Category | 15 node (dev) | cập nhật khi StoryLens gom bài | node + quan hệ | dựng lại được từ Mongo | Neo4j |

## 3. Import/export, backup và restore (mục 5.6)

Lệnh: `scripts/nosql/backup-restore.sh mongo|cassandra|neo4j|redis|all`. Bản backup nằm ngoài repo, ở
`~/backups/vietfeed-dev/<thời-điểm>/`. Script không bao giờ xoá dữ liệu ứng dụng: phần "xoá" của
drill chỉ đụng bản sao hoặc dữ liệu demo.

| CSDL | Backup / Import-Export | Drill xoá → khôi phục & Import/Export | Kết quả 2026-12-13 |
|---|---|---|---|
| MongoDB | `mongodump --db vietfeed --archive --gzip` (5,0 MB) + `mongoexport` JSON `categories` (2,1 KB) | restore toàn bộ vào `vietfeed_restore`, `drop` `articles`, restore riêng `articles` (`--nsInclude`, `--nsFrom/--nsTo`); `mongoimport` JSON vào `vietfeed_restore.categories_import` rồi đếm khớp và xoá bản tạm | `articles`: 4.377 → 0 → 4.377; 6 collection khớp 100% (`users` 13, `sources` 49, `categories` 10, `bookmarks` 24, `comments` 14); `mongoimport` `categories`: 10 → 10; DB `vietfeed` không đổi |
| Cassandra | `nodetool snapshot -t report-<ts> vietfeed` (14 bảng) + `COPY … TO` CSV | `TRUNCATE vietfeed.report_demo_events` rồi `COPY … FROM` CSV | 8 → 0 → 8 dòng |
| Neo4j | `neo4j-admin database dump` (offline, 15 KB) + `LOAD CSV WITH HEADERS` | trên container Neo4j tạm (cùng image): tạo 10 node, dump, `DETACH DELETE` hết, `neo4j-admin database load`, đếm lại; sau đó `LOAD CSV` 3 dòng vào nhãn tạm `:ReportCsvDemo`, đếm rồi xoá riêng `:ReportCsvDemo` | Backup/restore: 10 → 0 → 10 node; `LOAD CSV`: 3 → 0 node `:ReportCsvDemo`; container tạm tự xoá, không chạm Neo4j dùng chung |
| Redis | RDB (`BGSAVE`/`LASTSAVE` + chép `dump.rdb`, 306 KB) + AOF (`CONFIG SET appendonly yes` + `BGREWRITEAOF`, khôi phục `appendonly = no`) | `DEL` key `report:backup:zset` trên server thật, khởi động Redis tạm đọc `dump.rdb`, đếm lại; bật AOF tạm, chạy `BGREWRITEAOF`, kiểm tra file trong `/data/appendonlydir`, rồi khôi phục cấu hình cũ | RDB: `LASTSAVE` `1797152204 → 1797152602`, key 1 → 0 trên server thật, Redis tạm có đủ 14 key DB 2 và `a:5 b:3 c:1`; AOF: tạo `appendonly.aof.2.base.rdb` (305,2 KB), `appendonly.aof.2.incr.aof`, `appendonly.aof.manifest` (88 B), đã khôi phục `appendonly = no` |
| Giao diện Admin (`/admin/data`) | Xuất CSV (UTF-8 BOM, chống CSV injection) & JSONL bằng cursor MongoDB (`articles` có lọc ngày, `sources` kèm sức khỏe, `categories`, `stories`); sao lưu qua queued job `CreateContentBackupJob` ghi `<collection>.jsonl.gz` + `manifest.json` (số doc, SHA-256) vào `storage/app/backups/<timestamp>/` (disk cục bộ, không public), khoá Redis chống chạy trùng, cắt giữ tối đa `N` bản, tải `.zip` qua route có quyền `data.backup` và ghi audit Cassandra (`data_operations_by_day`, tạo bảng tường minh qua `php artisan data:audit schema`) | Job chỉ đọc 4 collection nội dung (`categories`, `sources`, `articles`, `stories`) với projection allowlist tường minh, tuyệt đối không xuất/sao lưu `users`, mật khẩu, token hay thanh toán; kiểm chứng qua `AdminDataExportBackupTest` (Storage fake + Mongo write subscriber + Redis lock) | Đạt (`AdminDataExportBackupTest`: 12/12 test xanh). **Khôi phục (restore) không mở trên UI** — vận hành qua CLI (`gzip -dc <collection>.jsonl.gz \| mongoimport …` sau khi đối chiếu SHA-256 trong `manifest.json`, hoặc `scripts/nosql/backup-restore.sh`) |

Ghi chú khi bảo vệ:

- **Neo4j dùng chung với bản demo đang chạy**, nên drill không tắt Neo4j thật và cả bước `LOAD CSV`
  cũng chạy trên container tạm `vietfeed-neo4j-drill` (cùng image `neo4j:5-community`). Muốn backup
  Neo4j thật phải chấp nhận vài chục giây ngừng: `docker stop -t 120 vietfeed-neo4j`, chạy
  `neo4j-admin database dump` bằng container một lần trên volume `vietfeed_neo4j-data`, rồi `docker start`.
- Đồ thị và lịch sử Cassandra là dữ liệu chiếu (projection) từ Mongo, nên ngoài backup còn có thể
  dựng lại bằng lệnh replay (`docs/database/nosql-local.md`).
- Import/export đã diễn tập tự động trong `scripts/nosql/backup-restore.sh`: `mongoexport`/`mongoimport`
  JSON (MongoDB), `COPY TO/FROM` CSV (Cassandra), `LOAD CSV WITH HEADERS` (Neo4j), RDB `BGSAVE` và AOF
  `BGREWRITEAOF` (Redis).

## 4. Kiểm thử chức năng (mục 7.1)

Toàn bộ test chạy bằng `composer run test` trên Mongo `vietfeed_test`, Redis DB 15, Cassandra keyspace
`vietfeed_test`: **690/690 đạt** ngày 2026-12-13 (gồm test mới `MongoSchemaValidationTest`), cộng
`php artisan test tests/Integration` **34/34 đạt**. Bảng dưới chọn một test đại diện cho mỗi yêu cầu.

| Mã TC | Yêu cầu / AP | Bước thực hiện | Kết quả mong đợi | Test tự động | Đạt |
|---|---|---|---|---|---|
| TC-01 | AP-05 chống trùng RSS | Kéo cùng một bài hai lần | 1 document duy nhất theo `original_url` | `ArticleMongoTest::test_original_url_dedup_via_update_or_create` | ✅ |
| TC-02 | AP-02/03 danh sách, tải thêm | Mở trang 2 của danh sách | Đúng 12 bài kế tiếp, mới nhất trước | `ArticleMongoTest::test_load_more_second_page` | ✅ |
| TC-03 | AP-06 bookmark/boost | Bật/tắt nhiều lần, xen kẽ | Mỗi thay đổi phát đúng 1 sự kiện, đếm đúng | `InteractionsMongoTest::test_interleaved_adds_and_deletes_retry_and_each_change_gets_one_event` | ✅ |
| TC-04 | NFR-03 Redis lỗi | Tắt Redis rồi bookmark | Thao tác vẫn thành công, phát lại sau khôi phục | `InteractionsMongoTest::test_redis_outage_keeps_action_successful_and_reemit_recovers_the_original_add` | ✅ |
| TC-05 | AP-07 bình luận | Xoá bình luận có trả lời nhiều tầng | Xoá cả cây trả lời, giữ báo cáo | `CommentsMongoTest::test_deleting_a_comment_deletes_its_replies_at_any_depth_and_keeps_reports` | ✅ |
| TC-06 | AP-08 đăng nhập, phiên | Đăng nhập, đăng xuất | Phiên ghi vào Redis, id đổi khi đăng nhập, xoá khi đăng xuất | `RedisSessionTest::test_login_writes_session_to_redis_and_regenerates_id` | ✅ |
| TC-07 | AP-10/11 trending | Gửi lại cùng sự kiện, sự kiện cũ | Không cộng điểm hai lần, bỏ phiên bản cũ | `RedisStreamsTest::test_trending_is_idempotent_and_rejects_stale_versions` | ✅ |
| TC-08 | AP-22 stream lỗi | Sự kiện hỏng liên tục | Thử lại có backoff rồi vào đúng 1 dead-letter | `RedisStreamsTest::test_poison_retries_with_backoff_then_ends_in_one_dead_letter` | ✅ |
| TC-09 | AP-12 Reading Pass | Mở khoá qua nửa đêm VN | Cửa sổ reset đúng 0 giờ, bài cũ mở lại miễn phí | `ReadingPassNosqlTest::test_day_windows_reset_at_vietnam_midnight_and_old_unlocks_reopen_free` | ✅ |
| TC-10 | AP-14 lịch sử đọc | Mở cùng bài nhiều lần trong 30 phút | Ghi 1 dòng Cassandra | `ReadingHistoryTest::test_signed_in_open_records_once_and_deduplicates_within_thirty_minutes` | ✅ |
| TC-11 | AP-13/18 kiểm duyệt | Báo cáo, xử lý một ca | Trạng thái ở Mongo, hàng đợi Redis, audit Cassandra | `ModerationNosqlTest` (21 test) | ✅ |
| TC-12 | AP-16/19 StoryLens | Mở trang Story khi projection đang chờ | Bằng chứng hiện ngay, phần đồ thị ghi "đang xử lý" | `StoryPageTest::test_story_first_response_contains_all_evidence_before_pending_sections_and_json_is_safe` | ✅ |
| TC-13 | NFR-05 phân quyền | Gọi mọi route admin bằng mọi role | Chỉ role có quyền mới vào được | `AuthorizationTest::test_every_admin_route_has_an_enforced_ability_for_every_role_and_permission` | ✅ |
| TC-14 | NFR-05 token API | Dùng lại refresh token cũ | Thu hồi cả họ token | `ApiTokensTest::test_rotation_preserves_old_access_but_reuse_revokes_every_generation` | ✅ |
| TC-15 | Thanh toán | Webhook Stripe sai chữ ký | Không thay đổi gì | `StripeBillingTest::test_invalid_missing_and_expired_signatures_have_no_side_effects` | ✅ |
| TC-16 | AP-17 nguồn RSS | Fetch nguồn thành công / lỗi | Ghi lịch sử theo ngày ở Cassandra | `SourceFetchHistoryTest` (7 test) | ✅ |
| TC-17 | NFR-06 backup | Chạy `backup-restore.sh all` | Đếm sau khôi phục khớp trước khi xoá | thủ công, mục 3 | ✅ |
| TC-18 | NFR-01 index | Chạy Q-M10 | `IXSCAN`, đọc 12 doc | thủ công, `scripts/nosql/run-queries.sh mongo` | ✅ |
| TC-19 | Schema validation MongoDB | Lưu `Category`/`Source` hợp lệ; chèn bản ghi thiếu trường bắt buộc | Bản ghi hợp lệ lưu thành công; bản ghi thiếu trường bị MongoDB từ chối (mã lỗi `121`) | `MongoSchemaValidationTest::test_categories_and_sources_enforce_json_schema_validation` | ✅ |
| TC-20 | Xuất & sao lưu từ UI Admin (`/admin/data`) | Kiểm tra 403 khi thiếu quyền `data.export`/`data.backup`; xuất CSV có BOM + chống CSV injection + lọc ngày; chạy job sao lưu kiểm tra manifest + projection allowlist + chỉ đọc Mongo; path traversal; khoá Redis bỏ qua job thứ 2 & giải phóng khi lỗi; tải ZIP & ghi audit Cassandra (schema tường minh) | Mọi quyền, định dạng, checksum, read-only Mongo và khoá Redis đạt chuẩn | `AdminDataExportBackupTest` (12 test) | ✅ |
