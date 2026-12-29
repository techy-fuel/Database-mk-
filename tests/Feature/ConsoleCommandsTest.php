<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    public function test_create_admin(): void
    {
        $ask = fn (string $password) => $this->artisan('app:create-admin')
            ->expectsQuestion('Full name', 'First Admin')
            ->expectsQuestion('Email address', 'First@Example.com')
            ->expectsQuestion('Password (at least 12 characters, with letters and numbers)', $password)
            ->expectsQuestion('Repeat the password', $password);

        $ask('weak')->assertFailed();
        $this->assertSame(0, User::count());
        $ask('strong-enough-1')->assertSuccessful();
        $this->assertTrue(User::where('email', 'first@example.com')->firstOrFail()->hasRole('administration'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'user_id' => null]);
    }

    public function test_recover_account(): void
    {
        $user = $this->admin();
        $this->artisan('app:recover-account')
            ->expectsQuestion('Email address', $user->email)
            ->expectsQuestion('Temporary password', 'temporary-pass-9')
            ->expectsConfirmation("Reset the password and two-factor for {$user->name}?", 'yes')
            ->assertSuccessful();
        $user->refresh();
        $this->assertTrue($user->must_change_password);
        $this->assertNull($user->two_factor_secret);
    }
}
