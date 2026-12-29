<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdministrator extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Create an administrator account (details are asked for, never passed as arguments)';

    public function handle(): int
    {
        $data = [
            'name' => text('Full name', required: true),
            'email' => Str::lower(text('Email address', required: true)),
            'password' => password('Password (at least 12 characters, with letters and numbers)', required: true),
            'password_confirmation' => password('Repeat the password', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['max:255'],
            'email' => ['email', 'max:255', 'unique:users'],
            'password' => ['confirmed', Password::defaults()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->assignRole(Permissions::ADMINISTRATION);
            AuditLog::record('user.created', $user, null, ['name' => $user->name, 'roles' => [Permissions::ADMINISTRATION], 'source' => 'console']);
        });
        $this->info('Administrator created. Two-factor authentication will be set up at first sign-in.');

        return self::SUCCESS;
    }
}
