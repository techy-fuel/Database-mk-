<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFile;
use Illuminate\Console\Command;

class CreateBackupKey extends Command
{
    protected $signature = 'app:backup-key';

    protected $description = 'Make a new pair of keys for backups. Nothing is stored';

    public function handle(): int
    {
        [$private, $public] = BackupFile::newKeys();
        $this->line('PRIVATE KEY. Write it down now, in two safe places, not on this server. It is never shown again,');
        $this->line('and without it no backup can ever be opened:');
        $this->newLine();
        $this->line($private);
        $this->newLine();
        $this->line('Put this line into .env, then run "php artisan optimize":');
        $this->newLine();
        $this->line("BACKUP_PUBLIC_KEY=$public");

        return self::SUCCESS;
    }
}
