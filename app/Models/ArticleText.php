<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class ArticleText extends Model
{
    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNSUPPORTED = 'unsupported';

    protected $connection = 'mongodb';

    protected $collection = 'article_texts';

    protected $primaryKey = '_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $attributes = [
        'paragraphs' => [],
        'chars' => 0,
        'attempts' => 0,
    ];

    protected $fillable = [
        '_id',
        'paragraphs',
        'status',
        'host',
        'chars',
        'fetched_at',
        'attempts',
        'author',
        'translator',
        'original_url',
        'license',
        'license_url',
        'changed',
    ];

    protected function casts(): array
    {
        return [
            'chars' => 'integer',
            'fetched_at' => 'datetime',
            'attempts' => 'integer',
            'changed' => 'boolean',
        ];
    }

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    public function article()
    {
        return $this->belongsTo(Article::class, '_id', '_id');
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY && ! empty($this->paragraphs);
    }
}
