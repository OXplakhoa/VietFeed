<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\CommandException;

return new class extends Migration
{
    public function up(): void
    {
        $mongo = DB::connection('mongodb');
        $mongo->getCollection('study_lookups')->createIndex(['key' => 1], ['unique' => true]);
        $mongo->getCollection('study_words')->createIndex(['user_id' => 1, 'lang' => 1, 'headword' => 1], ['unique' => true]);
        $mongo->getCollection('study_words')->createIndex(['user_id' => 1, 'item_id' => 1]);
    }

    public function down(): void
    {
        $this->dropIndex('study_lookups', 'key_1');
        $this->dropIndex('study_words', 'user_id_1_lang_1_headword_1');
        $this->dropIndex('study_words', 'user_id_1_item_id_1');
    }

    private function dropIndex(string $collection, ?string $index): void
    {
        try {
            $index === null
                ? DB::connection('mongodb')->getCollection($collection)->dropIndexes()
                : DB::connection('mongodb')->getCollection($collection)->dropIndex($index);
        } catch (CommandException $e) {
            if (! in_array($e->getCode(), [26, 27], true)) { // NamespaceNotFound, IndexNotFound
                throw $e;
            }
        }
    }
};
