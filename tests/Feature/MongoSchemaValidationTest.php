<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\BulkWriteException;
use Tests\TestCase;

class MongoSchemaValidationTest extends TestCase
{
    public function test_categories_and_sources_enforce_json_schema_validation(): void
    {
        $category = Category::create([
            'name' => 'Khoa học',
            'slug' => 'khoa-hoc',
            'is_active' => true,
        ]);

        $this->assertTrue(Category::where('_id', $category->id)->exists());

        $source = Source::create([
            'name' => 'Nguồn Khoa học',
            'url' => 'https://example.test',
            'feed_url' => 'https://example.test/khoa-hoc.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 4,
        ]);

        $this->assertTrue(Source::where('_id', $source->id)->exists());

        try {
            DB::connection('mongodb')->getCollection('categories')->insertOne([
                '_id' => 'invalid-category-missing-slug',
                'name' => 'Thiếu slug',
                'is_active' => true,
            ]);
            $this->fail('MongoDB should reject a category document missing the required slug field.');
        } catch (BulkWriteException $e) {
            $this->assertSame(121, $e->getCode());
        }

        try {
            DB::connection('mongodb')->getCollection('sources')->insertOne([
                '_id' => 'invalid-source-missing-feed-url',
                'name' => 'Thiếu feed_url',
                'is_active' => true,
            ]);
            $this->fail('MongoDB should reject a source document missing the required feed_url field.');
        } catch (BulkWriteException $e) {
            $this->assertSame(121, $e->getCode());
        }
    }
}
