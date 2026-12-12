<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\CommandException;

/**
 * Article page by slug (AP-01) and category page newest-first (AP-02) scanned the whole
 * collection. ESR order for AP-02: equality on category_id, then the published_at sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        $articles = DB::connection('mongodb')->getCollection('articles');
        $articles->createIndex(['slug' => 1], ['name' => 'slug_1']);
        $articles->createIndex(['category_id' => 1, 'published_at' => -1], ['name' => 'category_id_1_published_at_-1']);
    }

    public function down(): void
    {
        foreach (['slug_1', 'category_id_1_published_at_-1'] as $index) {
            try {
                DB::connection('mongodb')->getCollection('articles')->dropIndex($index);
            } catch (CommandException $e) {
                if (! in_array($e->getCode(), [26, 27], true)) { // NamespaceNotFound, IndexNotFound
                    throw $e;
                }
            }
        }
    }
};
