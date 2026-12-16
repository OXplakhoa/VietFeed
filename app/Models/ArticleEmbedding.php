<?php

namespace App\Models;

use MongoDB\BSON\Binary;
use MongoDB\Laravel\Eloquent\Model;

class ArticleEmbedding extends Model
{
    protected $connection = 'mongodb';

    protected $collection = 'article_embeddings';

    protected $primaryKey = '_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        '_id',
        'model',
        'dim',
        'content_hash',
        'vector_bin',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'dim' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    public function vectorBytes(): ?string
    {
        $raw = $this->vector_bin;
        if ($raw instanceof Binary) {
            return $raw->getData();
        }

        return is_string($raw) ? $raw : null;
    }
}
