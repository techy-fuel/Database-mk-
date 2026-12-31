<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What can go wrong on the server without anybody noticing. Returns codes; texts are in the language files. */
final class ServerHealth
{
    /** Backups run every night; a few hours of delay are allowed. */
    private const BACKUP_HOURS = 30;

    /** Problems that appear while the system is in use. @return list<string> */
    public static function problems(): array
    {
        $mark = storage_path('app/last-backup');
        $time = is_file($mark) ? (int) file_get_contents($mark) : 0;
        // A long import keeps the worker busy, so waiting jobs count only when nothing is being worked on.
        $stuck = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(10)->timestamp)->exists()
            && DB::table('jobs')->whereNotNull('reserved_at')->where('reserved_at', '>', now()->subMinutes(35)->timestamp)->doesntExist();

        return array_keys(array_filter([
            'backup' => $time < now()->subHours(self::BACKUP_HOURS)->timestamp,
            'worker' => $stuck,
            'failed_jobs' => DB::table('failed_jobs')->exists(),
            'disk' => self::diskIsFull(),
        ]));
    }

    /** Shared hosting may switch this function off, and it knows nothing of the space bought. */
    private static function diskIsFull(): bool
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;

        return $free !== false && $free < 1024 ** 3;
    }

    /** Settings that must be right before real data is entered. @return list<string> */
    public static function settings(): array
    {
        $env = base_path('.env');

        return array_keys(array_filter([
            'environment' => ! app()->isProduction(),
            'debug' => (bool) config('app.debug'),
            'https' => ! str_starts_with((string) config('app.url'), 'https://'),
            'cookie' => ! config('session.secure') || ! config('session.encrypt'),
            'two_factor' => ! config('security.require_two_factor'),
            'log_level' => in_array(config('logging.channels.daily.level'), ['debug', 'info']),
            'env_file' => is_file($env) && (fileperms($env) & 0o007) !== 0,
            'storage' => ! is_writable(storage_path('app/private')) || ! is_writable(storage_path('logs')),
            'migrations' => count(glob(database_path('migrations/*.php'))) !== DB::table('migrations')->count(),
            'build' => ! is_file(public_path('build/manifest.json')),
            'administrator' => User::role(Permissions::ADMINISTRATION)->where('is_active', true)->whereNotNull('two_factor_confirmed_at')->doesntExist(),
        ]));
    }
}
