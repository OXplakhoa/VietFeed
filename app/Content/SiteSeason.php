<?php

namespace App\Content;

use App\Authorization\AdminRoutes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use Throwable;

/** The season the public site is dressed for. Null is the normal look. */
final class SiteSeason
{
    public const TET = 'tet';

    /** The normal look, as written in forms, the preview link and the cache. */
    public const NONE = 'none';

    public const LABELS = [
        self::NONE => 'Giao diện thường',
        self::TET => 'Tết',
    ];

    public const COLLECTION = 'site_settings';

    private const ID = 'season';

    private const CACHE_KEY = 'site:season:v1';

    private const CACHE_SECONDS = 3600;

    /** What this visitor sees: an admin's ?season= preview, otherwise the saved season. */
    public function current(): ?string
    {
        try {
            $preview = request()->query('season');
            // Check the query first, so ordinary visits never load the user here.
            if (is_string($preview) && isset(self::LABELS[$preview]) && AdminRoutes::allows('admin.season.index')) {
                return self::known($preview);
            }
        } catch (Throwable) {
            // No preview when the account cannot be read.
        }

        return $this->saved();
    }

    /** The season switched on for everyone. */
    public function saved(): ?string
    {
        // Kept on the request itself, so it can never outlive it.
        $memo = request()->attributes;
        if (! $memo->has(self::CACHE_KEY)) {
            try {
                $season = self::known(Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS,
                    fn () => self::known($this->collection()->findOne(['_id' => self::ID])['season'] ?? null) ?? self::NONE));
            } catch (Throwable) {
                $season = null; // Decoration must never break a page.
            }
            $memo->set(self::CACHE_KEY, $season);
        }

        return $memo->get(self::CACHE_KEY);
    }

    public function set(?string $season, string $actorId): void
    {
        if ($season !== null && self::known($season) === null) {
            throw new InvalidArgumentException("Unknown season [$season].");
        }

        $this->collection()->updateOne(
            ['_id' => self::ID],
            ['$set' => ['season' => $season, 'updated_by' => $actorId, 'updated_at' => new UTCDateTime(now())]],
            ['upsert' => true],
        );
        request()->attributes->remove(self::CACHE_KEY);
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // The choice is saved; a cache outage only delays it.
        }
    }

    private static function known(mixed $season): ?string
    {
        return $season === self::TET ? $season : null;
    }

    private function collection(): Collection
    {
        return DB::connection('mongodb')->getCollection(self::COLLECTION);
    }
}
