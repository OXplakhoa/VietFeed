<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\CommandException;

return new class extends Migration
{
    public function up(): void
    {
        // Newest first per reader: ids are UUIDv7, so they sort by time.
        DB::connection('mongodb')->getCollection('study_clippings')->createIndex(['user_id' => 1, '_id' => -1], ['name' => 'user_id_1__id_-1']);
    }

    public function down(): void
    {
        try {
            DB::connection('mongodb')->getCollection('study_clippings')->dropIndex('user_id_1__id_-1');
        } catch (CommandException $e) {
            if (! in_array($e->getCode(), [26, 27], true)) { // NamespaceNotFound, IndexNotFound
                throw $e;
            }
        }
    }
};
