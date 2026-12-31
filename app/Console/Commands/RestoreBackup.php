<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFile;
use App\Support\Backup\Database;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class RestoreBackup extends Command
{
    protected $signature = 'app:restore {file : The .backup file} {--check : Only test whether the backup can be opened}';

    protected $description = 'Restore a backup into an empty database and an installation without uploads. Overwrites nothing';

    public function handle(): int
    {
        $key = (string) $this->secret('Private key');
        try {
            // Read to the end first, so that a damaged file changes nothing.
            $count = ['Q' => 0, 'F' => 0];
            foreach (BackupFile::read($this->argument('file'), $key) as [$type]) {
                $type === 'D' || $count[$type]++;
            }
            $this->info("The backup is complete: {$count['Q']} database steps, {$count['F']} files.");
            if ($this->option('check')) {
                return self::SUCCESS;
            }
            if (Database::tables() !== []) {
                throw new RuntimeException('The database is not empty. Nothing was changed.');
            }
            if ($this->hasUploads() || is_file(base_path('.env.restored'))) {
                throw new RuntimeException('This installation already holds uploaded files or .env.restored. Nothing was changed.');
            }
            Database::load(fn ($run) => $this->restore($key, $run));
        } catch (RuntimeException|\ErrorException $e) {
            // PDOException is one too, and quotes no values here beyond what this person is restoring.
            $this->error($e->getMessage());
            $this->line('Before trying again, use a new empty database and a fresh copy of the application.');

            return self::FAILURE;
        }
        $this->info('Restored. The old settings are in .env.restored: at least APP_KEY must be taken from there.');

        return self::SUCCESS;
    }

    private function restore(string $key, callable $run): void
    {
        $file = null;
        foreach (BackupFile::read($this->argument('file'), $key) as [$type, $text]) {
            if ($type === 'Q') {
                $run($text);
            } elseif ($type === 'F') {
                $file && fclose($file);
                $path = $text === '.env' ? base_path('.env.restored') : storage_path('app/'.$text);
                if (str_contains($text, '..') || ($text !== '.env' && ! str_starts_with($text, 'private/'))) {
                    throw new RuntimeException("Unexpected file in the backup: $text");
                }
                is_dir(dirname($path)) || mkdir(dirname($path), 0700, true);
                $file = fopen($path, 'xb') ?: throw new RuntimeException("Cannot write $path");
                chmod($path, 0600);
            } elseif (fwrite($file, $text) !== strlen($text)) {
                throw new RuntimeException('A file could not be written completely. Is the disk full?');
            }
        }
        $file && fclose($file);
    }

    private function hasUploads(): bool
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(storage_path('app/private'), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getFilename() !== '.gitignore') {
                return true;
            }
        }

        return false;
    }
}
