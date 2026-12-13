<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\CommandException;

/**
 * Enforce MongoDB $jsonSchema validation on `categories` and `sources`.
 *
 * Uses validationLevel=moderate so existing documents are only checked when updated,
 * while every new insert and update to valid documents must satisfy the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->applyValidator('categories', [
            'bsonType' => 'object',
            'required' => ['name', 'slug', 'is_active'],
            'properties' => [
                '_id' => ['bsonType' => ['string', 'objectId']],
                'name' => ['bsonType' => 'string', 'minLength' => 1],
                'slug' => ['bsonType' => 'string', 'minLength' => 1],
                'is_active' => ['bsonType' => 'bool'],
                'created_at' => ['bsonType' => ['date', 'null']],
                'updated_at' => ['bsonType' => ['date', 'null']],
            ],
        ]);

        $this->applyValidator('sources', [
            'bsonType' => 'object',
            'required' => ['name', 'feed_url', 'is_active'],
            'properties' => [
                '_id' => ['bsonType' => ['string', 'objectId']],
                'name' => ['bsonType' => 'string', 'minLength' => 1],
                'url' => ['bsonType' => ['string', 'null']],
                'feed_url' => ['bsonType' => 'string', 'minLength' => 1],
                'logo_url' => ['bsonType' => ['string', 'null']],
                'category_id' => ['bsonType' => ['string', 'null']],
                'is_active' => ['bsonType' => 'bool'],
                'prestige' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 1, 'maximum' => 5],
                'edition' => ['bsonType' => ['string', 'null']],
                'consecutive_failures' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 0],
                'last_fetched_at' => ['bsonType' => ['date', 'null']],
                'last_fetch_outcome' => ['bsonType' => ['string', 'null']],
                'last_error_type' => ['bsonType' => ['string', 'null']],
                'last_error_message' => ['bsonType' => ['string', 'null']],
                'last_successful_fetch_at' => ['bsonType' => ['date', 'null']],
                'last_failed_fetch_at' => ['bsonType' => ['date', 'null']],
                'last_items_found' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 0],
                'last_valid_items' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 0],
                'last_duplicate_count' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 0],
                'last_duration_ms' => ['bsonType' => ['int', 'long', 'null'], 'minimum' => 0],
                'created_at' => ['bsonType' => ['date', 'null']],
                'updated_at' => ['bsonType' => ['date', 'null']],
            ],
        ]);
    }

    public function down(): void
    {
        $this->removeValidator('categories');
        $this->removeValidator('sources');
    }

    /** @param array<string, mixed> $schema */
    private function applyValidator(string $collection, array $schema): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        try {
            $db->createCollection($collection);
        } catch (CommandException $e) {
            if ($e->getCode() !== 48) { // NamespaceExists
                throw $e;
            }
        }

        $db->command([
            'collMod' => $collection,
            'validator' => ['$jsonSchema' => $schema],
            'validationLevel' => 'moderate',
            'validationAction' => 'error',
        ]);
    }

    private function removeValidator(string $collection): void
    {
        try {
            DB::connection('mongodb')->getMongoDB()->command([
                'collMod' => $collection,
                'validator' => (object) [],
                'validationLevel' => 'off',
                'validationAction' => 'warn',
            ]);
        } catch (CommandException $e) {
            if ($e->getCode() !== 26) { // NamespaceNotFound
                throw $e;
            }
        }
    }
};
