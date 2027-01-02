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

    /** Only the feed's short description, stored when the publisher's page cannot be fetched. */
    public const ORIGIN_EXCERPT = 'excerpt';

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
            && $this->source_url !== null
            && ! $this->isAllowlistedHost()
            && $this->isExcerpt();
    }

    public function isExcerpt(): bool
    {
        if ($this->origin !== self::ORIGIN_PASTE || $this->article_id === null) {
            return $this->origin === self::ORIGIN_EXCERPT;
        }

        // Excerpts were once stored as `paste` too; those still hold exactly the article's own description.
        $article = $this->article;

        return $article !== null && $this->paragraphs === self::excerptOf($article);
    }

    /** Ready text the reader brought themselves, by capture or by paste: nothing automatic may replace it. */
    public function hasReaderText(): bool
    {
        return $this->status === self::STATUS_READY
            && ($this->origin === self::ORIGIN_CAPTURE
                || ($this->origin === self::ORIGIN_PASTE && ! $this->isExcerpt()));
    }

    /** @return array<int, string> */
    public static function excerptOf(Article $article): array
    {
        return StudyText::clean((string) ($article->description ?? ''))
            ?: StudyText::clean(StudyText::cleanTitle($article->title, __('Bài học')));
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
            self::ORIGIN_EXCERPT => __('Tóm tắt'),
            default => __('Dán thủ công'),
        };
    }
}
