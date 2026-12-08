<?php

namespace App\Models;

use App\Content\Edition;
use App\Models\Concerns\NormalizesConfigTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;
use MongoDB\Laravel\Eloquent\Model;

class Source extends Model
{
    use NormalizesConfigTypes;

    protected $connection = 'mongodb';

    protected $primaryKey = '_id';

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->_id ??= (string) Str::uuid7());
    }

    protected function newRelatedInstance($class)
    {
        return new $class;
    }

    protected $attributes = ['is_active' => true, 'prestige' => 3, 'consecutive_failures' => 0];

    protected $fillable = [
        'name',
        'url',
        'feed_url',
        'logo_url',
        'category_id',
        'is_active',
        'prestige',
        'edition',
        'last_fetched_at',
        'last_fetch_outcome',
        'last_error_type',
        'last_error_message',
        'last_successful_fetch_at',
        'last_failed_fetch_at',
        'consecutive_failures',
        'last_items_found',
        'last_valid_items',
        'last_duplicate_count',
        'last_duration_ms',
    ];

    protected $appends = ['health_status'];

    protected function integerWriteAttributes(): array
    {
        return ['prestige', 'consecutive_failures', 'last_items_found', 'last_valid_items', 'last_duplicate_count', 'last_duration_ms'];
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_fetched_at' => 'datetime',
            'last_successful_fetch_at' => 'datetime',
            'last_failed_fetch_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Sources of one edition. Older Vietnamese rows have no `edition` field, so Việt Nam excludes non-VN editions.
     */
    public function scopeOfEdition(Builder $query, string $edition): Builder
    {
        return $edition === Edition::VIET_NAM
            ? $query->whereNotIn('edition', [Edition::QUOC_TE, Edition::NHAT_BAN])
            : $query->where('edition', $edition);
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', '_id');
    }

    public function articles()
    {
        return $this->hasMany(Article::class, 'source_id', '_id');
    }

    public static function publisherOf(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return '';
        }

        return trim(explode(' – ', $trimmed, 2)[0]);
    }

    protected function publisher(): Attribute
    {
        return Attribute::make(
            get: fn () => self::publisherOf((string) ($this->name ?? '')),
        );
    }

    public function getHealthStatusAttribute(): string
    {
        if (! $this->is_active) {
            return 'disabled';
        }

        if (! $this->last_successful_fetch_at && ! $this->last_failed_fetch_at) {
            return 'never_fetched';
        }

        if (($this->consecutive_failures ?? 0) >= config('source_health.critical_after_failures', 3)) {
            return 'critical';
        }

        if (($this->consecutive_failures ?? 0) > 0) {
            return 'failed';
        }

        if ($this->last_successful_fetch_at?->lt(now()->subHours(config('source_health.stale_after_hours', 6)))) {
            return 'stale';
        }

        if ($this->last_fetch_outcome === 'warning' || $this->hasWarningMetrics()) {
            return 'warning';
        }

        return 'healthy';
    }

    public function hasWarningMetrics(): bool
    {
        if (($this->last_items_found ?? 0) === 0) {
            return true;
        }

        $warning = config('source_health.warning');
        $validRate = $this->last_items_found > 0 ? ($this->last_valid_items ?? 0) / $this->last_items_found : 0;
        $duplicateRate = ($this->last_valid_items ?? 0) > 0 ? ($this->last_duplicate_count ?? 0) / $this->last_valid_items : 0;

        return $validRate < ($warning['valid_item_rate_below'] ?? 0.8)
            || $duplicateRate > ($warning['duplicate_rate_above'] ?? 0.9)
            || ($this->last_duration_ms ?? 0) > ($warning['slow_duration_ms_above'] ?? 10000);
    }
}
