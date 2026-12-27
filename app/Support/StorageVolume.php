<?php

namespace App\Support;

/**
 * storage/app must be a volume in production (ADR 0008). Without one every release starts with an empty folder, and all
 * photos, documents and local backups are gone: it happened on 2026-12-27.
 */
final class StorageVolume
{
    /** What the kernel says is mounted; tests put a file of their own. */
    public static string $mounts = '/proc/mounts';

    /** Production without a volume, unless SARH_STORAGE_VOLUME=false says that it is meant so. */
    public static function isMissing(): bool
    {
        return app()->environment('production') && config('sarh.storage_volume') && ! self::isMounted();
    }

    public static function isMounted(): bool
    {
        $mounts = @file_get_contents(self::$mounts);

        // Not Linux: nothing to say.
        return $mounts === false || self::holds($mounts, (string) realpath(storage_path('app')));
    }

    /** Whether the folder, or one it is in, is a mount of its own; "/" is the container itself. */
    public static function holds(string $mounts, string $path): bool
    {
        foreach (explode("\n", $mounts) as $line) {
            $point = explode(' ', $line)[1] ?? '/';

            if ($point !== '/' && str_starts_with($path.'/', $point.'/')) {
                return true;
            }
        }

        return false;
    }
}
