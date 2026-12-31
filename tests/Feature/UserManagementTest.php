<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private function payload(array $override = []): array
    {
        return [
            'name' => 'Sample User', 'email' => 'sample@example.com', 'password' => 'temporary-pass-1',
            'is_active' => true, 'roles' => ['department_user'],
            'scopes' => [['department_id' => Department::first()->id, 'branch_id' => null]], ...$override,
        ];
    }

    public function test_create_stores_access_and_audits_without_the_password(): void
    {
        $this->actingAs($this->admin())->post('/users', $this->payload())->assertRedirect('/users');
        $user = User::where('email', 'sample@example.com')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('department_user'));
        $this->assertCount(1, $user->scopes);

        $entry = AuditLog::where('action', 'user.created')->firstOrFail();
        $this->assertSame(['department_user'], $entry->new_values['roles']);
        $this->assertStringNotContainsString('password', json_encode($entry->new_values));
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin());
        $this->post('/users', $this->payload(['email' => 'nope']))->assertSessionHasErrors('email');
        $this->post('/users', $this->payload(['email' => auth()->user()->email]))->assertSessionHasErrors('email');
        $this->post('/users', $this->payload(['password' => 'short']))->assertSessionHasErrors('password');
        $this->post('/users', $this->payload(['roles' => []]))->assertSessionHasErrors('roles');
        $this->post('/users', $this->payload(['roles' => ['made-up']]))->assertSessionHasErrors('roles.0');
        $this->post('/users', $this->payload(['scopes' => [['department_id' => null, 'branch_id' => null]]]))->assertSessionHasErrors('scopes');
        $this->post('/users', $this->payload(['scopes' => [['department_id' => 99999, 'branch_id' => null]]]))->assertSessionHasErrors('scopes.0.department_id');
        $this->assertDatabaseMissing('users', ['email' => 'sample@example.com']);
    }

    public function test_update_changes_access_and_records_old_and_new(): void
    {
        $user = $this->departmentUser([['department_id' => Department::first()->id]]);
        $branch = Branch::first()->id;
        $this->actingAs($this->admin())->put("/users/{$user->id}", $this->payload([
            'email' => $user->email, 'password' => null, 'roles' => ['media_team'], 'scopes' => [['department_id' => null, 'branch_id' => $branch]],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['media_team'], $user->refresh()->roles->pluck('name')->all());
        $entry = AuditLog::where('action', 'user.updated')->firstOrFail();
        $this->assertSame(['department_user'], $entry->old_values['roles']);
        $this->assertSame(['media_team'], $entry->new_values['roles']);
        $this->assertSame($branch, $entry->new_values['scopes'][0]['branch_id']);
    }

    public function test_deactivating_ends_open_sessions(): void
    {
        $user = $this->departmentUser();
        DB::table('sessions')->insert(['id' => 'open', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->admin())->put("/users/{$user->id}", $this->payload(['email' => $user->email, 'password' => null, 'is_active' => false]));
        $this->assertFalse($user->refresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['id' => 'open']);
    }

    public function test_nobody_can_change_their_own_access(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put("/users/{$admin->id}", $this->payload(['is_active' => false]))->assertForbidden();
        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_a_lesser_manager_cannot_touch_or_create_an_administrator(): void
    {
        Role::create(['name' => 'office', 'guard_name' => 'web'])->givePermissionTo(['users.view', 'users.manage', 'organisation.view', 'people.view', 'people.manage', 'events.view', 'reports.view']);
        $manager = User::factory()->withTwoFactor()->create()->assignRole('office');
        $manager->scopes()->create(['department_id' => Department::first()->id]);
        $admin = $this->admin();

        $this->actingAs($manager)->put("/users/{$admin->id}", $this->payload(['password' => 'stolen-password-1']))->assertForbidden();
        $this->actingAs($manager)->delete("/users/{$admin->id}/two-factor")->assertForbidden();
        $this->actingAs($manager)->post('/users', $this->payload(['roles' => ['administration']]))->assertSessionHasErrors('roles.0');
        $this->actingAs($manager)->post('/users', $this->payload())->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_list_searches_filters_sorts_and_paginates(): void
    {
        $this->actingAs($this->admin());
        User::factory()->count(24)->create();
        User::factory()->create(['name' => 'Zubair 100%', 'is_active' => false]);

        $this->get('/users')->assertInertia(fn (Page $p) => $p->has('users.data', 20)->where('users.total', 26));
        $this->get('/users?page=2')->assertInertia(fn (Page $p) => $p->has('users.data', 6));
        $this->get('/users?search='.urlencode('100%'))->assertInertia(fn (Page $p) => $p->where('users.total', 1));
        $this->get('/users?search='.urlencode('%'))->assertInertia(fn (Page $p) => $p->where('users.total', 1));
        $this->get('/users?status=inactive')->assertInertia(fn (Page $p) => $p->where('users.total', 1));
        $this->get('/users?role=administration')->assertInertia(fn (Page $p) => $p->where('users.total', 1));
        $this->get('/users?sort=name&direction=desc')->assertInertia(fn (Page $p) => $p->where('users.data.0.name', 'Zubair 100%'));
        $this->get('/users?sort=password')->assertSessionHasErrors('sort');
    }

    public function test_secrets_never_reach_the_browser(): void
    {
        $user = $this->departmentUser();
        $body = $this->actingAs($this->admin())->get("/users/{$user->id}/edit")->getContent().$this->get('/users')->getContent();
        foreach (['two_factor_secret', 'remember_token', $user->password] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_role_permissions_change_and_administration_is_locked(): void
    {
        $this->actingAs($this->admin());
        $role = Role::findByName('department_user');
        $this->put("/roles/{$role->id}", ['permissions' => ['organisation.view', 'users.view']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($role->refresh()->hasPermissionTo('users.view'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_changed', 'auditable_id' => $role->id]);
        $this->put("/roles/{$role->id}", ['permissions' => ['made.up']])->assertSessionHasErrors('permissions.0');

        $locked = Role::findByName('administration');
        $this->put("/roles/{$locked->id}", ['permissions' => []])->assertForbidden();
        $this->assertNotEmpty($locked->refresh()->permissions);
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        $entry = AuditLog::record('test');
        try {
            $entry->update(['action' => 'x']);
            $this->fail('Update was allowed.');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_reseeding_keeps_the_institutions_changes(): void
    {
        Role::findByName('department_user')->syncPermissions([]);
        Department::first()->update(['name_ur' => 'تبدیل شدہ']);
        $this->seed();
        $this->assertCount(0, Role::findByName('department_user')->permissions);
        $this->assertSame('تبدیل شدہ', Department::first()->name_ur);
        $this->assertSame(22, Department::count());
        $this->assertSame(0, User::count());
    }
}
