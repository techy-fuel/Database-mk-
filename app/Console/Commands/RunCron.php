<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * For servers where no program may run permanently: a cron job calls this every minute.
 * It does what waits in the queue and once a night the backup, without starting other programs.
 */
class RunCron extends Command
{
    private const SECONDS = 50;

    protected $signature = 'app:cron';

    protected $description = 'Do waiting background work and the nightly backup. For shared hosting, every minute by cron';

    public function handle(): int
    {
        // A long import may outlast the minute. The lock disappears by itself if the process is killed.
        $lock = fopen(storage_path('framework/cron.lock'), 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB) || app()->isDownForMaintenance()) {
            return self::SUCCESS;
        }
        $end = time() + self::SECONDS;
        $this->backup();

        // "queue:work" would normally keep the list of failed tasks. It is not used here, because it needs
        // process functions that shared hosting may switch off.
        Event::listen(fn (JobFailed $e) => app('queue.failer')->log($e->connectionName, $e->job->getQueue(), $e->job->getRawBody(), $e->exception));
        /** @var Worker $worker */
        $worker = app('queue.worker');
        $worker->setCache(Cache::store());
        while (time() < $end && $this->waiting()) {
            $worker->runNextJob('database', 'default', new WorkerOptions(sleep: 0, maxTries: 1));
        }

        return self::SUCCESS;
    }

    private function waiting(): bool
    {
        $retry = now()->subSeconds(config('queue.connections.database.retry_after'))->timestamp;

        return DB::table('jobs')->where('queue', 'default')->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereNull('reserved_at')->where('available_at', '<=', time()))->orWhere('reserved_at', '<=', $retry))->exists();
    }

    private function backup(): void
    {
        $mark = storage_path('app/last-backup');
        $due = today()->addHours(config('backup.hour'));
        // One attempt an hour, so that a full disk does not fill the log as well.
        if (! config('backup.public_key') || now()->lt($due) || (is_file($mark) && filemtime($mark) >= $due->timestamp) || ! Cache::add('backup-tried', true, 3600)) {
            return;
        }
        try {
            $this->call('app:backup');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
