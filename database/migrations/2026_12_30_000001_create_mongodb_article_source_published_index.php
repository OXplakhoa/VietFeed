<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The newsstand on /hoc reads the newest articles of a few sources. */
return new class extends Migration
{
    private const NAME = 'source_id_1_published_at_-1';

    public function up(): void
    {
        DB::connection('mongodb')->getCollection('articles')
            ->createIndex(['source_id' => 1, 'published_at' => -1], ['name' => self::NAME]);
    }

    public function down(): void
    {
        DB::connection('mongodb')->getCollection('articles')->dropIndex(self::NAME);
    }
};
