<?php

namespace App\Console\Commands;

use App\Support\ServerHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDOException;

class CheckServer extends Command
{
    protected $signature = 'app:check';

    protected $description = 'Check whether this server is ready for real data and still healthy';

    public function handle(): int
    {
        try {
            DB::connection()->getPdo();
        } catch (PDOException) {
            $this->error(__('messages.health_database'));

            return self::FAILURE;
        }
        $problems = [...ServerHealth::settings(), ...ServerHealth::problems()];
        foreach ($problems as $problem) {
            $this->error(__("messages.health_$problem"));
        }
        if ($problems === []) {
            $this->info('No problems found.');
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
