<?php

namespace Tests\Feature;

use App\Support\Backup\BackupFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** What replaces root access and permanent programs on shared hosting. The whole restore is tested by tests/restore-drill.sh. */
class SharedHostingTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().'/'.uniqid('backup', true);
    }

    protected function tearDown(): void
    {
        is_file($this->file) && unlink($this->file);
        parent::tearDown();
    }

    public function test_a_backup_opens_only_with_its_key_and_only_undamaged(): void
    {
        [$private, $public] = BackupFile::newKeys();
        $frames = [['Q', "INSERT INTO x VALUES ('احمد')"], ['F', 'private/a'], ['D', random_bytes(5000)], ['D', '']];
        BackupFile::write($this->file, $public, $frames);
        $this->assertSame($frames, iterator_to_array(BackupFile::read($this->file, $private), false));
        $this->assertSame(0600, fileperms($this->file) & 0777);
        $good = file_get_contents($this->file);
        $this->assertStringNotContainsString('INSERT', $good);

        $refused = function (string $content, string $key) {
            file_put_contents($this->file, $content);
            try {
                iterator_to_array(BackupFile::read($this->file, $key), false);
            } catch (RuntimeException $e) {
                return $e->getMessage();
            }

            return null;
        };
        $this->assertStringContainsString('private key', $refused($good, BackupFile::newKeys()[0]));
        $this->assertStringContainsString('private key', $refused($good, 'nonsense'));
        $changed = $good;
        $changed[2000] = $changed[2000] === 'a' ? 'b' : 'a';
        $this->assertStringContainsString('damaged', $refused($changed, $private));
        // Cut off exactly after a complete part, too: the last part is the 4 bytes of length and the closing mark.
        foreach ([1, 30, 3000] as $missing) {
            $this->assertStringContainsString('damaged', $refused(substr($good, 0, -$missing), $private));
        }
        $this->assertStringContainsString('not a backup', $refused(str_repeat('x', 500), $private));
        $this->assertNull($refused($good, $private));
    }

    public function test_no_backup_without_a_key(): void
    {
        $this->expectExceptionMessage('BACKUP_PUBLIC_KEY');
        BackupFile::write($this->file, '', []);
    }

    public function test_cron_does_waiting_work_and_records_failures_once(): void
    {
        config(['queue.default' => 'database', 'backup.public_key' => null]);
        dispatch(new CronJob);
        dispatch(new CronJob(fail: true));
        dispatch(new CronJob)->delay(3600);
        $this->artisan('app:cron')->assertSuccessful();
        $this->assertSame(1, Cache::get('cron-job'));
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_only_one_cron_works_at_a_time(): void
    {
        config(['queue.default' => 'database', 'backup.public_key' => null]);
        dispatch(new CronJob);
        $lock = fopen(storage_path('framework/cron.lock'), 'c');
        flock($lock, LOCK_EX);
        $this->artisan('app:cron')->assertSuccessful();
        $this->assertSame(1, DB::table('jobs')->count());
        fclose($lock);
        $this->artisan('app:cron')->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count());
    }
}

class CronJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly bool $fail = false) {}

    public function handle(): void
    {
        if ($this->fail) {
            throw new RuntimeException('Failed on purpose');
        }
        Cache::put('cron-job', Cache::get('cron-job', 0) + 1);
    }
}
