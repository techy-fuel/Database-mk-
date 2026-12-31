<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFile;
use App\Support\Backup\Database;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class CreateBackup extends Command
{
    public const NAME = '/^maahad-\d{4}-\d\d-\d\d_\d{6}\.backup$/';

    protected $signature = 'app:backup';

    protected $description = 'Write an encrypted backup of the database, uploaded files and .env';

    public function handle(): int
    {
        $folder = config('backup.directory');
        is_dir($folder) || mkdir($folder, 0700, true);
        $path = $folder.'/maahad-'.now()->format('Y-m-d_His').'.backup';
        try {
            BackupFile::write("$path.partial", (string) config('backup.public_key'), $this->frames());
            rename("$path.partial", $path) || throw new RuntimeException('The backup could not be renamed.');
        } finally {
            is_file("$path.partial") && unlink("$path.partial");
        }
        file_put_contents(storage_path('app/last-backup'), time());

        // Old ones go only after a new one has succeeded, and only files this command has made.
        foreach (scandir($folder) as $name) {
            if (preg_match(self::NAME, $name) && filemtime("$folder/$name") < now()->subDays(max(1, config('backup.keep_days')))->timestamp) {
                unlink("$folder/$name");
            }
        }
        $this->info("Backup written: $path (".round(filesize($path) / 1e6, 1).' MB)');

        return self::SUCCESS;
    }

    private function frames(): iterable
    {
        // The database first: files it mentions then already exist when they are copied.
        yield from Database::dump();
        yield from BackupFile::file(base_path('.env'), '.env');
        $root = storage_path('app/private');
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && ! $file->isLink() && $file->getFilename() !== '.gitignore') {
                yield from BackupFile::file($file->getPathname(), 'private/'.substr($file->getPathname(), strlen($root) + 1));
            }
        }
    }
}
