<?php

namespace Tests\Feature;

use App\Authorization\Permissions;
use App\DataExport\ContentBackupService;
use App\DataExport\ContentExporter;
use App\DataExport\DataOperationAudit;
use App\Jobs\CreateContentBackupJob;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\Models\User;
use App\StoryProcessing\CassandraClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;
use Tests\TestCase;
use ZipArchive;

class AdminDataExportBackupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('backups');
        $this->artisan('data:audit', ['action' => 'schema'])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            $client = app(CassandraClient::class);
            if ($client->keyspace() === 'vietfeed_test') {
                $client->execute(
                    'DELETE FROM vietfeed_test.'.DataOperationAudit::TABLE.' WHERE day = ?',
                    [now()->utc()->format('Y-m-d')],
                );
            }
        } catch (\Throwable) {
            // Best-effort cleanup if a test intentionally dropped the table.
        } finally {
            parent::tearDown();
        }
    }

    public function test_regular_users_and_admins_without_data_permissions_receive_403(): void
    {
        $regularUser = User::factory()->create(['role' => Permissions::USER]);
        $adminWithoutPerms = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::CONTENT]]);
        $exportOnlyAdmin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_EXPORT]]);
        $backupOnlyAdmin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $superAdmin = User::factory()->create(['role' => Permissions::SUPER_ADMIN]);

        foreach ([$regularUser, $adminWithoutPerms] as $actor) {
            $this->actingAs($actor);
            $this->get(route('admin.data.index'))->assertForbidden();
            $this->get(route('admin.data.backups.index'))->assertForbidden();
            $this->get(route('admin.data.export', ['dataset' => 'articles', 'format' => 'csv']))->assertForbidden();
            $this->post(route('admin.data.backups.store'))->assertForbidden();
            $this->get(route('admin.data.backups.download', '20261213-120000'))->assertForbidden();
            $this->delete(route('admin.data.backups.destroy', '20261213-120000'))->assertForbidden();
        }

        // Export-only admin can open /admin/data and export, but cannot touch backup routes.
        $this->actingAs($exportOnlyAdmin);
        $this->get(route('admin.data.index'))->assertOk()->assertSee('Xuất tệp dữ liệu')->assertDontSee('Tạo bản sao lưu');
        $this->get(route('admin.data.backups.index'))->assertForbidden();
        $this->post(route('admin.data.backups.store'))->assertForbidden();
        $this->get(route('admin.data.backups.download', '20261213-120000'))->assertForbidden();
        $this->delete(route('admin.data.backups.destroy', '20261213-120000'))->assertForbidden();

        // Backup-only admin can open /admin/data/backups, but cannot access export routes.
        $this->actingAs($backupOnlyAdmin);
        $this->get(route('admin.data.backups.index'))->assertOk()->assertSee('Tạo bản sao lưu')->assertDontSee('Xuất tệp dữ liệu');
        $this->get(route('admin.data.index'))->assertForbidden();
        $this->get(route('admin.data.export', ['dataset' => 'articles', 'format' => 'csv']))->assertForbidden();

        // Super admin has both permissions automatically.
        $this->actingAs($superAdmin);
        $this->get(route('admin.data.index'))->assertOk()->assertSee('Xuất tệp dữ liệu')->assertSee('Tạo bản sao lưu');
    }

    public function test_articles_csv_export_has_bom_exact_public_headers_filters_dates_and_excludes_sensitive_data(): void
    {
        $exporter = User::factory()->create([
            'role' => Permissions::ADMIN,
            'permissions' => [Permissions::DATA_EXPORT],
            'email' => 'secret-admin@example.test',
        ]);
        User::factory()->create(['email' => 'private-reader@example.test']);

        $category = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe', 'is_active' => true]);
        $source = Source::create([
            'name' => 'VnExpress – Số hóa',
            'url' => 'https://vnexpress.net/so-hoa',
            'feed_url' => 'https://vnexpress.net/rss/so-hoa.rss',
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        $inRange = Article::create([
            'title' => 'Trí tuệ nhân tạo tại Việt Nam',
            'slug' => 'ai-viet-nam',
            'original_url' => 'https://vnexpress.net/ai-viet-nam',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'published_at' => Carbon::parse('2026-12-10 08:30:00', 'UTC'),
            'reading_minutes' => 4,
        ]);

        Article::create([
            'title' => 'Bài viết quá cũ ngoài khoảng lọc',
            'slug' => 'bai-qua-cu',
            'original_url' => 'https://vnexpress.net/bai-qua-cu',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'published_at' => Carbon::parse('2026-11-01 08:00:00', 'UTC'),
            'reading_minutes' => 2,
        ]);

        Article::create([
            'title' => 'Bài viết sau khoảng lọc',
            'slug' => 'bai-sau-loc',
            'original_url' => 'https://vnexpress.net/bai-sau-loc',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'published_at' => Carbon::parse('2026-12-13 10:00:00', 'UTC'),
            'reading_minutes' => 3,
        ]);

        $response = $this->actingAs($exporter)->get(route('admin.data.export', [
            'dataset' => 'articles',
            'format' => 'csv',
            'date_from' => '2026-12-09',
            'date_to' => '2026-12-11',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $body = $response->streamedContent();
        $this->assertStringStartsWith(ContentExporter::UTF8_BOM, $body);

        $csvBody = substr($body, strlen(ContentExporter::UTF8_BOM));
        $lines = array_values(array_filter(explode("\n", trim($csvBody)), fn ($line) => $line !== ''));
        $this->assertCount(2, $lines, 'Header + exactly 1 in-range article');

        $header = str_getcsv($lines[0], ',', '"', '');
        $this->assertSame(['id', 'title', 'source', 'category', 'published_at', 'original_url', 'reading_time'], $header);

        foreach (['email', 'password', 'token', 'remember_token', 'stripe_customer_id', 'user_id'] as $forbiddenColumn) {
            $this->assertNotContains($forbiddenColumn, $header);
        }
        $this->assertStringNotContainsString('secret-admin@example.test', $body);
        $this->assertStringNotContainsString('private-reader@example.test', $body);

        $row = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame($inRange->id, $row[0]);
        $this->assertSame('Trí tuệ nhân tạo tại Việt Nam', $row[1]);
        $this->assertSame('VnExpress – Số hóa', $row[2]);
        $this->assertSame('Công nghệ', $row[3]);
        $this->assertSame('2026-12-10T08:30:00+00:00', $row[4]);
        $this->assertSame('https://vnexpress.net/ai-viet-nam', $row[5]);
        $this->assertSame('4', $row[6]);

        // Disallowed dataset (users) must be rejected with 422.
        $this->get(route('admin.data.export', ['dataset' => 'users', 'format' => 'csv']))->assertSessionHasErrors('dataset');

        // Cassandra audit recorded the export.
        $events = array_values(array_filter(
            app(DataOperationAudit::class)->recent(20) ?? [],
            fn (array $event) => ($event['actor_id'] ?? null) === (string) $exporter->id
                && ($event['operation'] ?? null) === DataOperationAudit::OP_EXPORT,
        ));
        $this->assertNotEmpty($events);
        $this->assertSame('articles', $events[0]['target']);
        $this->assertSame('csv', $events[0]['details_decoded']['format'] ?? null);
        $this->assertSame('2026-12-09', $events[0]['details_decoded']['date_from'] ?? null);
        $this->assertSame('2026-12-11', $events[0]['details_decoded']['date_to'] ?? null);

        // Render the Data page with the recorded export audit event.
        $this->get(route('admin.data.index'))
            ->assertOk()
            ->assertSee('Xuất dữ liệu')
            ->assertSee('Bài viết');
    }

    public function test_jsonl_export_supports_sources_categories_and_stories(): void
    {
        $exporter = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_EXPORT]]);
        $category = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh', 'is_active' => true]);
        $source = Source::create([
            'name' => 'Tuổi Trẻ – Kinh doanh',
            'url' => 'https://tuoitre.vn/kinh-doanh.htm',
            'feed_url' => 'https://tuoitre.vn/rss/kinh-doanh.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'last_successful_fetch_at' => now(),
            'last_fetch_outcome' => 'success',
            'consecutive_failures' => 0,
            'last_items_found' => 20,
            'last_valid_items' => 19,
            'last_duplicate_count' => 2,
            'last_duration_ms' => 450,
        ]);
        $story = Story::create(['title' => 'Thị trường tài chính tuần này', 'status' => 'active']);
        Story::where('_id', $story->id)->update(['article_count' => 3]);

        $this->actingAs($exporter);

        $sourcesBody = $this->get(route('admin.data.export', ['dataset' => 'sources', 'format' => 'jsonl']))->assertOk()->streamedContent();
        $this->assertFalse(str_starts_with($sourcesBody, ContentExporter::UTF8_BOM));
        $sourceRow = json_decode(trim($sourcesBody), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($source->id, $sourceRow['id']);
        $this->assertSame('healthy', $sourceRow['health_status']);
        $this->assertSame(20, $sourceRow['last_items_found']);

        $categoriesBody = $this->get(route('admin.data.export', ['dataset' => 'categories', 'format' => 'jsonl']))->assertOk()->streamedContent();
        $categoryRow = json_decode(trim($categoriesBody), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('kinh-doanh', $categoryRow['slug']);

        $storiesBody = $this->get(route('admin.data.export', ['dataset' => 'stories', 'format' => 'jsonl']))->assertOk()->streamedContent();
        $storyRow = json_decode(trim($storiesBody), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($story->id, $storyRow['id']);
        $this->assertSame('active', $storyRow['status']);
        $this->assertSame(3, $storyRow['article_count']);
    }

    public function test_backup_job_writes_all_content_files_and_manifest_without_writing_to_mongodb(): void
    {
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi', 'is_active' => true]);
        $source = Source::create([
            'name' => 'VnExpress – Thế giới',
            'url' => 'https://vnexpress.net/the-gioi',
            'feed_url' => 'https://vnexpress.net/rss/the-gioi.rss',
            'category_id' => $category->id,
            'is_active' => true,
        ]);
        Article::create([
            'title' => 'Bản tin quốc tế 1',
            'slug' => 'ban-tin-quoc-te-1',
            'original_url' => 'https://vnexpress.net/quoc-te-1',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'published_at' => now(),
        ]);
        Article::create([
            'title' => 'Bản tin quốc tế 2',
            'slug' => 'ban-tin-quoc-te-2',
            'original_url' => 'https://vnexpress.net/quoc-te-2',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'published_at' => now(),
        ]);
        Story::create(['title' => 'Diễn biến quốc tế', 'status' => 'active']);

        // Monitor every MongoDB command executed by the backup job to prove it is strictly read-only.
        $monitor = new MongoWriteMonitor;
        $manager = DB::connection('mongodb')->getMongoClient()->getManager();
        $manager->addSubscriber($monitor);
        try {
            (new CreateContentBackupJob((string) $admin->id))->handle(app(ContentBackupService::class));
        } finally {
            $manager->removeSubscriber($monitor);
        }

        $this->assertSame([], $monitor->writeCommands, 'Backup job must only read MongoDB and never write to any collection.');

        $disk = Storage::disk('backups');
        $dirs = $disk->directories('');
        $this->assertCount(1, $dirs);
        $backupId = $dirs[0];

        $disk->assertExists($backupId.'/manifest.json');
        $disk->assertMissing($backupId.'/users.jsonl.gz');

        $manifest = json_decode((string) $disk->get($backupId.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($backupId, $manifest['backup_id']);
        $this->assertSame('completed', $manifest['status']);
        $this->assertSame(5, $manifest['total_documents']);
        $this->assertSame(['categories', 'sources', 'articles', 'stories'], array_keys($manifest['collections']));
        $this->assertSame(1, $manifest['collections']['categories']['documents']);
        $this->assertSame(1, $manifest['collections']['sources']['documents']);
        $this->assertSame(2, $manifest['collections']['articles']['documents']);
        $this->assertSame(1, $manifest['collections']['stories']['documents']);

        foreach (ContentBackupService::COLLECTIONS as $collection) {
            $relative = $backupId.'/'.$collection.'.jsonl.gz';
            $disk->assertExists($relative);
            $bytes = (string) $disk->get($relative);
            $this->assertSame(hash('sha256', $bytes), $manifest['collections'][$collection]['sha256']);
            $decoded = gzdecode($bytes);
            $this->assertIsString($decoded);
            $lines = array_values(array_filter(explode("\n", trim($decoded)), fn ($l) => $l !== ''));
            $this->assertCount($manifest['collections'][$collection]['documents'], $lines);
        }

        // Cassandra audit recorded backup creation.
        $events = array_values(array_filter(
            app(DataOperationAudit::class)->recent(20) ?? [],
            fn (array $event) => ($event['actor_id'] ?? null) === (string) $admin->id
                && ($event['operation'] ?? null) === DataOperationAudit::OP_BACKUP_CREATED,
        ));
        $this->assertNotEmpty($events);
        $this->assertSame($backupId, $events[0]['target']);
        $this->assertSame(5, $events[0]['details_decoded']['documents'] ?? null);
    }

    public function test_backup_download_and_delete_require_permission_and_audit_actions(): void
    {
        $backupAdmin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $exportAdmin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_EXPORT]]);
        $regularUser = User::factory()->create(['role' => Permissions::USER]);

        Category::create(['name' => 'Khoa học', 'slug' => 'khoa-hoc', 'is_active' => true]);
        $manifest = app(ContentBackupService::class)->createBackup((string) $backupAdmin->id);
        $this->assertIsArray($manifest);
        $backupId = $manifest['backup_id'];

        // Render the backups listing page with a completed backup and audit log.
        $this->actingAs($backupAdmin)->get(route('admin.data.backups.index'))
            ->assertOk()
            ->assertSee($backupId)
            ->assertSee('Hoàn tất')
            ->assertSee('Tải về')
            ->assertSee('Tạo bản sao lưu');

        $this->actingAs($regularUser)->get(route('admin.data.backups.download', $backupId))->assertForbidden();
        $this->actingAs($exportAdmin)->get(route('admin.data.backups.download', $backupId))->assertForbidden();

        $download = $this->actingAs($backupAdmin)->get(route('admin.data.backups.download', $backupId));
        $download->assertOk();
        $this->assertStringContainsString('application/zip', (string) $download->headers->get('Content-Type'));

        $file = $download->getFile();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $this->assertNotFalse($zip->locateName($backupId.'/manifest.json'));
        $this->assertNotFalse($zip->locateName($backupId.'/categories.jsonl.gz'));
        $this->assertNotFalse($zip->locateName($backupId.'/sources.jsonl.gz'));
        $this->assertNotFalse($zip->locateName($backupId.'/articles.jsonl.gz'));
        $this->assertNotFalse($zip->locateName($backupId.'/stories.jsonl.gz'));
        $this->assertFalse($zip->locateName($backupId.'/users.jsonl.gz'));
        $zip->close();
        @unlink($file->getPathname());

        // Download was audited in Cassandra.
        $downloadEvents = array_values(array_filter(
            app(DataOperationAudit::class)->recent(20) ?? [],
            fn (array $event) => ($event['actor_id'] ?? null) === (string) $backupAdmin->id
                && ($event['operation'] ?? null) === DataOperationAudit::OP_BACKUP_DOWNLOAD
                && ($event['target'] ?? null) === $backupId,
        ));
        $this->assertNotEmpty($downloadEvents);

        // Delete removes backup directory.
        $this->actingAs($backupAdmin)->delete(route('admin.data.backups.destroy', $backupId))
            ->assertRedirect(route('admin.data.backups.index'))
            ->assertSessionHas('success');
        $this->assertSame([], Storage::disk('backups')->directories(''));
    }

    public function test_second_backup_job_skips_when_redis_lock_is_held(): void
    {
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        Category::create(['name' => 'Đời sống', 'slug' => 'doi-song', 'is_active' => true]);

        $redis = Redis::connection('nosql')->client();
        $this->assertTrue($redis->set(ContentBackupService::LOCK_KEY, 'existing-worker-token', ['NX', 'EX' => 60]));

        // Running a second job directly while locked must skip cleanly without creating files or releasing the lock.
        (new CreateContentBackupJob((string) $admin->id))->handle(app(ContentBackupService::class));

        $this->assertSame([], Storage::disk('backups')->directories(''));
        $this->assertSame('existing-worker-token', $redis->get(ContentBackupService::LOCK_KEY));

        // Controller also refuses dispatching another job while locked.
        Queue::fake();
        $this->actingAs($admin)->post(route('admin.data.backups.store'))
            ->assertRedirect(route('admin.data.backups.index'))
            ->assertSessionHas('error');
        Queue::assertNothingPushed();
    }

    public function test_backup_retention_prunes_oldest_backups_beyond_configured_limit(): void
    {
        config(['data_backup.max_retained' => 2]);
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $disk = Storage::disk('backups');

        foreach (['20261210-010000', '20261211-010000'] as $olderId) {
            $disk->put($olderId.'/manifest.json', json_encode(['backup_id' => $olderId, 'status' => 'completed']));
        }

        $manifest = app(ContentBackupService::class)->createBackup((string) $admin->id);
        $this->assertIsArray($manifest);

        $remaining = $disk->directories('');
        sort($remaining);
        $this->assertCount(2, $remaining);
        $this->assertNotContains('20261210-010000', $remaining);
        $this->assertContains('20261211-010000', $remaining);
        $this->assertContains($manifest['backup_id'], $remaining);
    }

    public function test_csv_export_neutralizes_formula_injection_while_jsonl_preserves_raw_values(): void
    {
        $exporter = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_EXPORT]]);
        $category = Category::create(['name' => '@Chủ đề', 'slug' => 'chu-de-formula', 'is_active' => true]);
        $source = Source::create([
            'name' => '+Nguồn tin',
            'url' => 'https://example.test/formula',
            'feed_url' => 'https://example.test/formula/rss',
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        foreach (['=HYPERLINK("https://evil.test","click")', '-2+3', "\t=1+1"] as $index => $title) {
            Article::create([
                'title' => $title,
                'slug' => 'formula-article-'.$index,
                'original_url' => 'https://example.test/formula-'.$index,
                'source_id' => $source->id,
                'category_id' => $category->id,
                'published_at' => Carbon::parse('2026-12-12 08:00:0'.$index, 'UTC'),
                'reading_minutes' => 3,
            ]);
        }

        $csv = $this->actingAs($exporter)
            ->get(route('admin.data.export', ['dataset' => 'articles', 'format' => 'csv']))
            ->assertOk()
            ->streamedContent();

        $lines = array_values(array_filter(
            explode("\n", trim(substr($csv, strlen(ContentExporter::UTF8_BOM)))),
            fn ($line) => $line !== '',
        ));
        $this->assertCount(4, $lines);

        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), array_slice($lines, 1));
        $titles = array_column($rows, 1);
        $this->assertContains('\'=HYPERLINK("https://evil.test","click")', $titles);
        $this->assertContains('\'-2+3', $titles);
        $this->assertContains("'\t=1+1", $titles);
        $this->assertSame(['\'+Nguồn tin'], array_values(array_unique(array_column($rows, 2))));
        $this->assertSame(['\'@Chủ đề'], array_values(array_unique(array_column($rows, 3))));

        $jsonl = $this->actingAs($exporter)
            ->get(route('admin.data.export', ['dataset' => 'articles', 'format' => 'jsonl']))
            ->assertOk()
            ->streamedContent();
        $jsonRows = array_map(
            fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            array_values(array_filter(explode("\n", trim($jsonl)), fn ($line) => $line !== '')),
        );
        $this->assertContains('=HYPERLINK("https://evil.test","click")', array_column($jsonRows, 'title'));
    }

    public function test_backup_id_validation_rejects_path_traversal_and_trailing_newlines(): void
    {
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);

        foreach (['../secret', '..\\secret', '20261213-120000/..', "20261213-120000\n", 'users', '20261213-120000-ABCDEFGHI'] as $invalid) {
            $this->assertFalse(ContentBackupService::isValidId($invalid), "Expected invalid backup ID: {$invalid}");
            $this->assertFalse(app(ContentBackupService::class)->deleteBackup($invalid));
        }

        $this->actingAs($admin);
        $this->get('/admin/data/backups/..%2Fsecret/download')->assertNotFound();
        $this->delete('/admin/data/backups/..%2Fsecret')->assertNotFound();
        $this->get('/admin/data/backups/20261213-120000/download')->assertNotFound();
    }

    public function test_backup_projection_excludes_internal_or_unexpected_fields(): void
    {
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $category = Category::create(['name' => 'Pháp luật', 'slug' => 'phap-luat', 'is_active' => true]);
        $source = Source::create([
            'name' => 'Nguồn mẫu',
            'url' => 'https://example.test/source',
            'feed_url' => 'https://example.test/source/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'last_error_message' => 'Internal upstream header secret-x-api-key',
        ]);
        DB::connection('mongodb')->getMongoDB()->selectCollection('articles')->insertOne([
            '_id' => '01950000-0000-7000-8000-000000000001',
            'title' => 'Bài viết công khai',
            'slug' => 'bai-viet-cong-khai',
            'original_url' => 'https://example.test/public-article',
            'source_id' => $source->id,
            'category_id' => $category->id,
            'secret_token' => 'must-never-appear-in-backup',
            'email' => 'leak@example.test',
        ]);

        $manifest = app(ContentBackupService::class)->createBackup((string) $admin->id);
        $this->assertIsArray($manifest);
        $disk = Storage::disk('backups');

        $sourcesRaw = (string) gzdecode((string) $disk->get($manifest['backup_id'].'/sources.jsonl.gz'));
        $this->assertStringNotContainsString('last_error_message', $sourcesRaw);
        $this->assertStringNotContainsString('secret-x-api-key', $sourcesRaw);

        $articlesRaw = (string) gzdecode((string) $disk->get($manifest['backup_id'].'/articles.jsonl.gz'));
        $this->assertStringContainsString('Bài viết công khai', $articlesRaw);
        $this->assertStringNotContainsString('secret_token', $articlesRaw);
        $this->assertStringNotContainsString('must-never-appear-in-backup', $articlesRaw);
        $this->assertStringNotContainsString('leak@example.test', $articlesRaw);
    }

    public function test_backup_releases_redis_lock_when_failure_occurs(): void
    {
        $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_BACKUP]]);
        $redis = Redis::connection('nosql')->client();

        // Point backup disk to an invalid driver/config that fails during writeStream after lock acquisition.
        $originalDisk = config('data_backup.disk');
        config(['data_backup.disk' => 'nonexistent_backup_disk']);

        try {
            app(ContentBackupService::class)->createBackup((string) $admin->id);
            $this->fail('Expected backup to throw when backup disk is misconfigured.');
        } catch (\Throwable) {
            // Expected failure after lock acquisition.
        } finally {
            config(['data_backup.disk' => $originalDisk]);
        }

        $this->assertSame(0, (int) $redis->exists(ContentBackupService::LOCK_KEY), 'Redis lock must be released in finally when backup fails.');
    }

    public function test_cassandra_audit_uses_explicit_schema_without_runtime_ddl(): void
    {
        $client = app(CassandraClient::class);
        $this->assertSame('vietfeed_test', $client->keyspace());
        $client->execute('DROP TABLE IF EXISTS vietfeed_test.'.DataOperationAudit::TABLE);

        try {
            $audit = app(DataOperationAudit::class);
            $this->assertFalse($audit->record('actor-1', DataOperationAudit::OP_EXPORT, 'articles', ['format' => 'csv']));
            $this->assertNull($audit->recent(10));

            $admin = User::factory()->create(['role' => Permissions::ADMIN, 'permissions' => [Permissions::DATA_EXPORT]]);
            $this->actingAs($admin)->get(route('admin.data.index'))
                ->assertOk()
                ->assertSee('Lịch sử thao tác tạm thời chưa khả dụng.');
            $this->artisan('data:audit', ['action' => 'show'])->assertFailed();
        } finally {
            $this->artisan('data:audit', ['action' => 'schema'])->assertSuccessful();
        }
    }
}

final class MongoWriteMonitor implements CommandSubscriber
{
    /** @var list<string> */
    public array $writeCommands = [];

    private const WRITE_COMMANDS = [
        'insert',
        'update',
        'delete',
        'findAndModify',
        'bulkWrite',
        'create',
        'drop',
        'dropDatabase',
        'createIndexes',
        'dropIndexes',
        'renameCollection',
    ];

    public function commandStarted(CommandStartedEvent $event): void
    {
        if (in_array($event->getCommandName(), self::WRITE_COMMANDS, true)) {
            $this->writeCommands[] = $event->getCommandName();
        }
    }

    public function commandSucceeded(CommandSucceededEvent $event): void {}

    public function commandFailed(CommandFailedEvent $event): void {}
}
