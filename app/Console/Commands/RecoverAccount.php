<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class RecoverAccount extends Command
{
    protected $signature = 'app:recover-account';

    protected $description = 'Set a temporary password and clear two-factor for a locked-out user';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(text('Email address', required: true)))->first();
        if (! $user) {
            $this->error('No such user.');

            return self::FAILURE;
        }

        $password = password('Temporary password', required: true);
        $validator = Validator::make(['password' => $password], ['password' => [Password::defaults()]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        if (! confirm("Reset the password and two-factor for {$user->name}?", default: false)) {
            return self::FAILURE;
        }

        $user->forceFill([
            'password' => $password, 'must_change_password' => true, 'two_factor_secret' => null,
            'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();
        $user->endSessions();
        AuditLog::record('user.recovered_from_console', $user);
        $this->info('Done. The user must choose a new password at next sign-in.');

        return self::SUCCESS;
    }
}
