<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use MongoDB\Laravel\Eloquent\Model;

class StudyWord extends Model
{
    use HasUuids;

    protected $connection = 'mongodb';

    protected $collection = 'study_words';

    protected $primaryKey = '_id';

    protected $fillable = [
        'user_id',
        'item_id',
        'article_id',
        'lang',
        'headword',
        'reading',
        'meaning',
        'sentence',
    ];

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, ['user_id', 'item_id', 'article_id'], true) && $value !== null) {
            $value = (string) $value;
        }

        return parent::setAttribute($key, $value);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', '_id');
    }

    public function item()
    {
        return $this->belongsTo(StudyItem::class, 'item_id', '_id');
    }

    public function article()
    {
        return $this->belongsTo(Article::class, 'article_id', '_id');
    }
}
