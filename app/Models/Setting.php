<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const CACHE_KEY = 'settings.all';

    /**
     * Values are encrypted at rest — every setting is admin-only and several
     * hold real secrets (OAuth client secrets, mail password, reCAPTCHA
     * secret key), so encrypting uniformly means no key can be forgotten.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::allCached()->get($key, $default);
    }

    /**
     * The attempts parameter makes Laravel retry the write on a transient
     * concurrency error (a deadlock on MySQL/Postgres, or SQLite's
     * single-writer "database is locked") instead of the save just
     * failing — the same write is safe to retry since updateOrCreate() is
     * idempotent for a given key/value pair.
     */
    public static function set(string $key, ?string $value): void
    {
        DB::transaction(
            fn () => static::query()->updateOrCreate(['key' => $key], ['value' => $value]),
            attempts: 5,
        );

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Every setting, keyed by `key`, decrypted, cached forever (there are a
     * handful of rows and every request needs them — see
     * SettingsServiceProvider). Invalidated in set() above.
     *
     * @return Collection<string, string|null>
     */
    public static function allCached(): Collection
    {
        try {
            // A plain array, not a Collection: cache.serializable_classes is
            // false, so a cached Collection comes back unusable and every
            // call would silently fall through to the database.
            return collect(Cache::rememberForever(
                self::CACHE_KEY,
                fn () => static::query()->get()->pluck('value', 'key')->all(),
            ));
        } catch (Throwable) {
            // A corrupt cache entry (e.g. from a killed request mid-write)
            // must never take every page down — drop it and read straight
            // from the database instead of trusting whatever's cached.
            Cache::forget(self::CACHE_KEY);

            return static::query()->get()->pluck('value', 'key');
        }
    }
}
