<?php
/**
 * Author: ragul-onemodo
 * Created: 2026-12-01 13:29:01 (Asia/Calcutta, UTC+05:30)
 */

namespace App\Support;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Versioned cache for the per-user navigation menus and permission lists
 * shared on every Inertia page. Any change to roles, permissions, role
 * assignments or menus calls bump(), which changes every cache key and the
 * Inertia "once" prop keys, so servers and open browser tabs refetch.
 */
class NavigationCache
{
    /** Safety net for writes that bypass model events (raw SQL installers). */
    public const TTL_SECONDS = 1800;

    private const VERSION_KEY = 'navigation_cache_version';

    private const WATCHED_TABLES = [
        'mm_menus',
        'mm_roles',
        'mm_permissions',
        'mm_role_has_permissions',
        'mm_model_has_permissions',
        'mm_model_has_roles',
        'mm_entity_users',
    ];

    public static function version(): string
    {
        return Cache::rememberForever(self::VERSION_KEY, fn () => (string) Str::uuid());
    }

    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, (string) Str::uuid());
    }

    /** Key identifying one user's navigation context at the current version. */
    public static function contextKey(array $context): string
    {
        return substr(md5(self::version().'|'.json_encode($context)), 0, 16);
    }

    public static function remember(string $name, string $contextKey, callable $callback): mixed
    {
        return Cache::remember("navigation:{$name}:{$contextKey}", self::TTL_SECONDS, $callback);
    }

    /**
     * Bump the version after any write to a table that shapes menus or permissions.
     * Watching queries also catches Spatie pivot syncs and raw-SQL module installers,
     * which fire no model events.
     */
    public static function onQuery(QueryExecuted $event): void
    {
        if (! preg_match('/^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+from|truncate(?:\s+table)?)\s+[`"\[]?([a-z_][a-z0-9_]*)/i', $event->sql, $match)
            || ! in_array(strtolower($match[1]), self::WATCHED_TABLES, true)) {
            return;
        }

        // A rollback discards the callback, leaving the current version valid.
        if ($event->connection->transactionLevel() > 0) {
            $event->connection->afterCommit(fn () => self::bump());
        } else {
            self::bump();
        }
    }
}
