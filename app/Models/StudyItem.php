<?php

namespace App\Models;

use App\Support\StudyText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Facades\Auth;
use MongoDB\Laravel\Eloquent\Model;

class StudyItem extends Model
{
    use HasUuids;

    public const ORIGIN_FETCH = 'fetch';

    public const ORIGIN_CAPTURE = 'capture';

    public const ORIGIN_PASTE = 'paste';

    public const STATUS_READY = 'ready';

    public const STATUS_FETCHING = 'fetching';

    public const STATUS_FAILED = 'failed';

    protected $connection = 'mongodb';

    protected $collection = 'study_items';

    protected $primaryKey = '_id';

    protected $attributes = [
        'paragraphs' => [],
    ];

    protected $fillable = [
        'user_id',
        'article_id',
        'source_url',
        'title',
        'lang',
        'paragraphs',
        'origin',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'paragraphs' => 'array',
        ];
    }

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, ['user_id', 'article_id'], true) && $value !== null) {
            $value = (string) $value;
        }

        return parent::setAttribute($key, $value);
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        return static::where($field ?? $this->getRouteKeyName(), (string) $value)
            ->where('user_id', (string) $userId)
            ->first();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', '_id');
    }

    public function article()
    {
        return $this->belongsTo(Article::class, 'article_id', '_id');
    }

    public function sourceHost(): ?string
    {
        return StudyText::hostOf($this->source_url);
    }

    public function isAllowlistedHost(): bool
    {
        return StudyText::allowedFetchHost($this->source_url) !== null;
    }

    public function needsCaptureFromSource(): bool
    {
        return $this->article_id !== null
            && $this->origin === self::ORIGIN_PASTE
            && $this->source_url !== null
            && ! $this->isAllowlistedHost();
    }

    public function studyUrl(?Article $article = null): string
    {
        $resolved = $article ?? ($this->article_id !== null ? $this->article : null);

        if ($resolved !== null && filled($resolved->slug)) {
            return route('articles.show', $resolved->slug).'#hoc';
        }

        return route('study.show', $this);
    }

    public function originLabel(): string
    {
        return match ($this->origin) {
            self::ORIGIN_FETCH => __('Tải từ bài gốc'),
            self::ORIGIN_CAPTURE => __('Gửi từ trình duyệt'),
            default => __('Dán thủ công'),
        };
    }
}
