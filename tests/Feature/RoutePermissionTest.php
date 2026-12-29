<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoutePermissionTest extends TestCase
{
    public static function protectedRoutes(): array
    {
        return [
            ['get', '/organisation', 'organisation.view'],
            ['get', '/users', 'users.view'],
            ['get', '/users/create', 'users.manage'],
            ['post', '/users', 'users.manage'],
            ['get', '/users/{id}/edit', 'users.manage'],
            ['put', '/users/{id}', 'users.manage'],
            ['delete', '/users/{id}/two-factor', 'users.manage'],
            ['get', '/roles', 'roles.manage'],
            ['post', '/roles', 'roles.manage'],
            ['put', '/roles/2', 'roles.manage'],
            ['get', '/activity/audit', 'audit.view'],
            ['get', '/activity/sign-ins', 'audit.view'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_route_needs_its_permission(string $method, string $url, string $permission): void
    {
        $url = str_replace('{id}', (string) User::factory()->create()->id, $url);
        $this->$method($url)->assertRedirect('/login');

        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user)->$method($url)->assertForbidden();

        $user->givePermissionTo($permission);
        $this->assertNotSame(403, $this->actingAs($user->fresh())->$method($url)->getStatusCode());
    }

    /** Fails when somebody adds a page and forgets to protect it. */
    public function test_every_route_is_public_on_purpose_or_requires_sign_in(): void
    {
        $public = ['/', 'up', 'login', 'locale', 'two-factor-challenge', 'storage/{path}'];
        foreach (Route::getRoutes() as $route) {
            $protected = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth'));
            $this->assertTrue($protected || in_array($route->uri(), $public), "{$route->uri()} is unprotected");
        }
    }
}
