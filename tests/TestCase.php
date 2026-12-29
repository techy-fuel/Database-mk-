<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function admin(): User
    {
        return User::factory()->withTwoFactor()->create()->assignRole('administration');
    }

    /** @param list<array{department_id?: int, branch_id?: int}> $scopes */
    protected function departmentUser(array $scopes = []): User
    {
        $user = User::factory()->create()->assignRole('department_user');
        $user->scopes()->createMany($scopes);

        return $user;
    }
}
