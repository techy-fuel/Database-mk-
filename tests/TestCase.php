<?php

namespace Tests;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Person;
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

    protected function department(string $code): Department
    {
        return Department::firstWhere('code', $code);
    }

    protected function markaz(): Branch
    {
        return Branch::firstWhere('code', 'markaz');
    }

    /** Creates a person through the real form. All names in tests are invented. */
    protected function addPerson(User $actor, array $change = []): Person
    {
        $this->actingAs($actor)->post('/people', $this->personForm($change))->assertRedirect()->assertSessionHasNoErrors();

        return Person::latest('id')->first();
    }

    protected function personForm(array $change = []): array
    {
        return [
            'full_name' => 'احمد علی', 'father_name' => 'محمود', 'contacts' => [], 'guardians' => [],
            'record' => 'student', 'department_id' => $this->department('darul-ifta')->id, 'branch_id' => $this->markaz()->id,
            'starts_on' => '2026-01-10', ...$change,
        ];
    }

    /** @param list<array{department_id?: int, branch_id?: int}> $scopes */
    protected function departmentUser(array $scopes = []): User
    {
        $user = User::factory()->create()->assignRole('department_user');
        $user->scopes()->createMany($scopes);

        return $user;
    }
}
