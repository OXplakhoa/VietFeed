<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Facades\Auth;
use MongoDB\Laravel\Eloquent\Model;

/**
 * One sentence a reader cut out of a newspaper, with their highlights and underlines.
 * The paper's name and link are copied from the article, so the way back survives the article itself.
 */
class StudyClipping extends Model
{
    use HasUuids;

    public const HIGHLIGHT = 'mark';

    public const UNDERLINE = 'u';

    protected $connection = 'mongodb';

    protected $collection = 'study_clippings';

    protected $primaryKey = '_id';

    protected $attributes = ['marks' => []];

    protected $fillable = ['user_id', 'article_id', 'lang', 'text', 'source_name', 'source_url', 'marks'];

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    /** Someone else's clipping does not exist for this reader. */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return Auth::check()
            ? static::where('_id', (string) $value)->where('user_id', (string) Auth::id())->first()
            : null;
    }
}
