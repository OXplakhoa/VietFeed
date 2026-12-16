<?php

namespace Tests\Integration;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Search\EmbeddingService;
use App\Search\Float16;
use App\Search\RedisSearchEngine;
use App\Search\RedisSearchIndex;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Opt-in integration suite for Redis 8.4 Query Engine on DB 0 with a unique prefix.
 * Cleans up strictly via FT.DROPINDEX ... DD (never FLUSHDB/FLUSHALL).
 */
class RedisSearchTest extends TestCase
{
    private string $alias = '';

    private string $prefix = '';

    /** @var list<string> */
    private array $indexesToDrop = [];

    protected function setUp(): void
    {
        parent::setUp();

        $run = str_replace('-', '', (string) Str::uuid7());
        $this->alias = 'vf_articles_test_'.$run;
        $this->prefix = 'vf:s:test:'.$run.':doc:';

        config([
            'search.driver' => 'redis',
            'search.redis.connection' => 'search',
            'search.redis.index_alias' => $this->alias,
            'search.redis.key_prefix' => $this->prefix,
            'search.redis.retention_days' => 30,
            'ai.gemini.embedding_dim' => 768,
        ]);

        $client = app(RedisSearchIndex::class)->client();
        $this->assertSame(0, $client->getDbNum(), 'Redis Query Engine integration test must run on DB 0.');
    }

    protected function tearDown(): void
    {
        $index = app(RedisSearchIndex::class);
        foreach (array_unique($this->indexesToDrop) as $idx) {
            try {
                $index->dropIndex($idx, deleteDocs: true);
            } catch (\Throwable) {
                // Best-effort cleanup of test-scoped index.
            }
        }

        // Remove any remaining test-prefixed keys via SCAN (never FLUSHDB).
        try {
            $client = $index->client();
            $client->del($index->ensureLockKey());
            $it = null;
            do {
                $keys = $client->scan($it, $this->prefix.'*', 100);
                if (is_array($keys) && $keys !== []) {
                    $client->del($keys);
                }
            } while ($it > 0);
        } catch (\Throwable) {
            // Ignore cleanup errors if Redis is unreachable.
        }

        parent::tearDown();
    }

    /** @return list<float> */
    private function unitVector(int $primaryDim, float $secondaryWeight = 0.0, int $secondaryDim = 1): array
    {
        $vec = array_fill(0, 768, 0.0);
        $vec[$primaryDim] = 1.0;
        if ($secondaryWeight > 0.0) {
            $vec[$secondaryDim] = $secondaryWeight;
            $norm = sqrt(1.0 + ($secondaryWeight * $secondaryWeight));
            $vec[$primaryDim] /= $norm;
            $vec[$secondaryDim] /= $norm;
        }

        return $vec;
    }

    public function test_bm25_vietnamese_japanese_edition_filter_alias_swap_and_delete(): void
    {
        $index = app(RedisSearchIndex::class);
        $v1 = $index->ensureIndex();
        $this->indexesToDrop[] = $v1;

        $info = $index->info($this->alias);
        $this->assertIsArray($info);
        $this->assertSame($v1, $info['index_name'] ?? null);

        $cat = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh-int']);
        $vn = Source::create([
            'name' => 'VN', 'url' => 'https://vn.test', 'feed_url' => 'https://vn.test/rss',
            'category_id' => $cat->id, 'is_active' => true, 'edition' => Edition::VIET_NAM,
        ]);
        $jp = Source::create([
            'name' => 'JP', 'url' => 'https://jp.test', 'feed_url' => 'https://jp.test/rss',
            'category_id' => $cat->id, 'is_active' => true, 'edition' => Edition::NHAT_BAN,
        ]);

        $a1 = Article::create([
            'source_id' => $vn->id, 'category_id' => $cat->id, 'title' => 'Giá xăng dầu đồng loạt giảm',
            'slug' => 'int-a1', 'description' => 'Thị trường xăng dầu hôm nay',
            'original_url' => 'https://vn.test/1', 'published_at' => now()->subHour(),
        ])->load('source');

        $a2 = Article::create([
            'source_id' => $vn->id, 'category_id' => $cat->id, 'title' => 'Tỷ giá ngoại tệ sáng nay',
            'slug' => 'int-a2', 'description' => 'Ngân hàng công bố tỷ giá',
            'original_url' => 'https://vn.test/2', 'published_at' => now()->subHours(2),
        ])->load('source');

        $a3 = Article::create([
            'source_id' => $jp->id, 'category_id' => $cat->id, 'title' => '自動運転の最新ニュース',
            'slug' => 'int-a3', 'description' => 'Giá xăng tại Tokyo',
            'original_url' => 'https://jp.test/3', 'published_at' => now(),
        ])->load('source');

        $index->upsertArticle($a1, Float16::pack($this->unitVector(0)));
        $index->upsertArticle($a2, Float16::pack($this->unitVector(1)));
        $index->upsertArticle($a3, Float16::pack($this->unitVector(0, 0.2)));

        $engine = app(RedisSearchEngine::class);

        // Unaccented Vietnamese query ranks matching document first in Viet Nam edition only.
        $vnRes = $engine->search('gia xang dau', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotNull($vnRes);
        $vnIds = array_column($vnRes['results'], 'doc_id');
        $this->assertSame($a1->id, $vnIds[0] ?? null);
        $this->assertNotContains($a3->id, $vnIds);

        // Long natural-language Vietnamese query ranks matching document first via OR + stopwords.
        $longRes = $engine->search('vì sao giá xăng dầu hôm nay tăng mạnh', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotNull($longRes);
        $this->assertSame($a1->id, $longRes['results'][0]['doc_id'] ?? null);

        // Japanese kanji bigram query matches Japan edition document.
        $jpRes = $engine->search('自動運転', 'bm25', 10, Edition::NHAT_BAN);
        $this->assertNotNull($jpRes);
        $this->assertSame([$a3->id], array_column($jpRes['results'], 'doc_id'));

        // Related KNN (with vectors) returns a2 before nothing, excluding a1 and other editions.
        $rel = $engine->related($a1, 5);
        $this->assertNotNull($rel);
        $this->assertSame([$a2->id], array_column($rel['results'], 'doc_id'));

        // Zero-downtime alias swap preserves existing docs when dropping v1 without DD.
        $v2 = $this->alias.'_v2';
        $this->indexesToDrop[] = $v2;
        $index->createIndex($v2);

        $deadline = microtime(true) + 3.0;
        do {
            $v2Info = $index->info($v2);
            if (is_array($v2Info) && (int) ($v2Info['indexing'] ?? 0) === 0 && (int) ($v2Info['num_docs'] ?? 0) >= 3) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        $index->aliasUpdate($v2);
        $index->dropIndex($v1, deleteDocs: false);

        $afterSwap = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertSame($a1->id, $afterSwap['results'][0]['doc_id'] ?? null);

        // Deleting doc removes it from results immediately.
        $index->deleteArticle($a1->id);
        $afterDel = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotContains($a1->id, array_column($afterDel['results'], 'doc_id'));
        $this->assertSame([], $engine->search('xang dau', 'bm25', 10, Edition::VIET_NAM)['results']);
    }

    public function test_ft_hybrid_rrf_fuses_lexical_and_synthetic_vectors_and_bm25_related_fallback(): void
    {
        $index = app(RedisSearchIndex::class);
        $v1 = $index->ensureIndex();
        $this->indexesToDrop[] = $v1;

        $cat = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe-int']);
        $vn = Source::create([
            'name' => 'VN Tech', 'url' => 'https://vntech.test', 'feed_url' => 'https://vntech.test/rss',
            'category_id' => $cat->id, 'is_active' => true, 'edition' => Edition::VIET_NAM,
        ]);

        $lexHit = Article::create([
            'source_id' => $vn->id, 'category_id' => $cat->id, 'title' => 'Trí tuệ nhân tạo tại Việt Nam',
            'slug' => 'int-lex', 'description' => 'Ứng dụng trí tuệ nhân tạo trong giáo dục',
            'original_url' => 'https://vntech.test/1', 'published_at' => now()->subMinutes(10),
        ])->load('source');

        $vecHit = Article::create([
            'source_id' => $vn->id, 'category_id' => $cat->id, 'title' => 'Mô hình ngôn ngữ thế hệ mới',
            'slug' => 'int-vec', 'description' => 'Nghiên cứu trí tuệ nhân tạo và học sâu',
            'original_url' => 'https://vntech.test/2', 'published_at' => now()->subMinutes(5),
        ])->load('source');

        $index->upsertArticle($lexHit, Float16::pack($this->unitVector(5, 0.3, 0)));
        $index->upsertArticle($vecHit, Float16::pack($this->unitVector(0)));

        $queryBin = Float16::pack($this->unitVector(0));
        $fakeEmbeddings = new class($queryBin) extends EmbeddingService
        {
            public function __construct(private string $queryBin) {}

            public function enabled(): bool
            {
                return true;
            }

            public function embedQuery(string $query): ?string
            {
                return $this->queryBin;
            }
        };

        $engine = new RedisSearchEngine($index, $fakeEmbeddings);
        $hybridRes = $engine->search('trí tuệ nhân tạo', 'hybrid', 10, Edition::VIET_NAM);
        $this->assertNotNull($hybridRes);
        $docIds = array_column($hybridRes['results'], 'doc_id');
        $this->assertContains($lexHit->id, $docIds);
        $this->assertContains($vecHit->id, $docIds);

        // Without vectors on docs, related() falls back to BM25 on distinctive terms.
        $index->upsertArticle($lexHit, null);
        $index->upsertArticle($vecHit, null);
        $bm25Related = $engine->related($lexHit, 5);
        $this->assertNotNull($bm25Related);
        $this->assertSame([$vecHit->id], array_column($bm25Related['results'], 'doc_id'));
    }

    public function test_flushdb_on_db15_drops_index_and_self_heal_and_search_ensure_recover_existing_docs(): void
    {
        if ((int) config('database.redis.search.port') !== 6390 || (int) config('database.redis.cache.port') !== 6390) {
            $this->markTestSkipped('FLUSHDB self-heal integration test only runs against throwaway Redis on port 6390.');
        }

        $index = app(RedisSearchIndex::class);
        $v1 = $index->ensureIndex();
        $this->indexesToDrop[] = $v1;

        $cat = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh-heal']);
        $vn = Source::create([
            'name' => 'VN Heal', 'url' => 'https://vnheal.test', 'feed_url' => 'https://vnheal.test/rss',
            'category_id' => $cat->id, 'is_active' => true, 'edition' => Edition::VIET_NAM,
        ]);
        $article = Article::create([
            'source_id' => $vn->id, 'category_id' => $cat->id, 'title' => 'Giá xăng dầu chiều nay điều chỉnh',
            'slug' => 'int-heal-1', 'description' => 'Thị trường xăng dầu trong nước',
            'original_url' => 'https://vnheal.test/1', 'published_at' => now()->subMinutes(15),
        ])->load('source');

        $index->upsertArticle($article, null);
        $engine = app(RedisSearchEngine::class);

        $before = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotNull($before);
        $this->assertSame($article->id, $before['results'][0]['doc_id'] ?? null);

        // Guarded FLUSHDB on DB 15 of throwaway port 6390 drops Query Engine indexes on DB 0 while hashes survive.
        $cacheClient = Redis::connection('cache')->client();
        $this->assertSame(15, $cacheClient->getDbNum());
        $this->assertSame(6390, (int) config('database.redis.cache.port'));
        $cacheClient->flushDB();

        $this->assertNull($index->info($this->alias));
        $this->assertSame(1, $index->client()->exists($index->docKey($article->id)));

        // First request hits missing index -> triggers locked self-heal and falls back cleanly (null -> LIKE).
        $first = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNull($first);

        $healed = $index->currentIndexName();
        $this->assertNotNull($healed);
        $this->indexesToDrop[] = $healed;

        $deadline = microtime(true) + 3.0;
        do {
            $info = $index->info($healed);
            if (is_array($info) && (int) ($info['indexing'] ?? 0) === 0 && (int) ($info['num_docs'] ?? 0) >= 1) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        $second = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotNull($second);
        $this->assertSame($article->id, $second['results'][0]['doc_id'] ?? null);

        // search:ensure is a no-op when index is already present.
        $this->artisan('search:ensure')->assertSuccessful();
        $this->assertSame($healed, $index->currentIndexName());

        // Drop index without DD (hashes remain), verify lock prevents concurrent race, then recover via search:ensure.
        $index->dropIndex($healed, deleteDocs: false);
        $this->assertNull($index->info($this->alias));

        $index->client()->set($index->ensureLockKey(), 'other-worker', ['ex' => 10]);
        $locked = $index->ensureIndexIfMissing();
        $this->assertSame('locked', $locked['status']);
        $this->assertNull($index->info($this->alias));
        $index->client()->del($index->ensureLockKey());

        $this->artisan('search:ensure')->assertSuccessful();
        $ensured = $index->currentIndexName();
        $this->assertNotNull($ensured);
        $this->indexesToDrop[] = $ensured;

        $deadline = microtime(true) + 3.0;
        do {
            $info = $index->info($ensured);
            if (is_array($info) && (int) ($info['indexing'] ?? 0) === 0 && (int) ($info['num_docs'] ?? 0) >= 1) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        $afterEnsure = $engine->search('gia xang', 'bm25', 10, Edition::VIET_NAM);
        $this->assertNotNull($afterEnsure);
        $this->assertSame($article->id, $afterEnsure['results'][0]['doc_id'] ?? null);
    }
}
