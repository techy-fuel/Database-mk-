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
            ['get', '/setup/cities', 'organisation.manage'],
            ['post', '/setup/cities', 'organisation.manage'],
            ['put', '/setup/cities/1', 'organisation.manage'],
            ['get', '/people', 'people.view'],
            ['get', '/people/1', 'people.view'],
            ['get', '/people/1/photo', 'people.view'],
            ['post', '/saved-filters', 'people.view'],
            ['delete', '/saved-filters/1', 'people.view'],
            ['get', '/people/create', 'people.view', 'people.manage'],
            ['post', '/people', 'people.view', 'people.manage'],
            ['get', '/people/1/edit', 'people.view', 'people.manage'],
            ['put', '/people/1', 'people.view', 'people.manage'],
            ['post', '/people/1/photo', 'people.view', 'people.manage'],
            ['delete', '/people/1/photo', 'people.view', 'people.manage'],
            ['post', '/people/1/students', 'people.view', 'people.manage'],
            ['put', '/people/1/students/1', 'people.view', 'people.manage'],
            ['post', '/people/1/students/1/move', 'people.view', 'people.manage'],
            ['put', '/people/1/students/1/status', 'people.view', 'people.manage'],
            ['post', '/people/1/employment', 'people.view', 'people.manage'],
            ['put', '/people/1/employment/1', 'people.view', 'people.manage'],
            ['post', '/people/1/associations', 'people.view', 'people.manage'],
            ['put', '/people/1/associations/1', 'people.view', 'people.manage'],
            ['get', '/alumni', 'people.view'],
            ['post', '/people/1/graduations', 'people.view', 'people.manage'],
            ['put', '/people/1/graduations/1', 'people.view', 'people.manage'],
            ['delete', '/people/1/graduations/1', 'people.view', 'people.manage'],
            ['put', '/people/1/alumni', 'people.view', 'people.manage'],
            ['post', '/people/1/engagements', 'people.view', 'people.manage'],
            ['delete', '/people/1/engagements/1', 'people.view', 'people.manage'],
            ['get', '/events', 'events.view'],
            ['get', '/events/1', 'events.view'],
            ['post', '/events', 'events.view', 'events.manage'],
            ['put', '/events/1', 'events.view', 'events.manage'],
            ['post', '/events/1/registrations', 'events.view', 'events.manage', 'people.view'],
            ['put', '/events/1/registrations/1', 'events.view', 'events.manage', 'people.view'],
            ['delete', '/events/1/registrations/1', 'events.view', 'events.manage', 'people.view'],
            ['delete', '/people/1', 'people.view', 'people.archive'],
            ['put', '/people/1/restore', 'people.view', 'people.archive'],
            ['get', '/people/export', 'people.view', 'people.export'],
            ['get', '/imports', 'people.view', 'imports.create'],
            ['post', '/imports', 'people.view', 'imports.create'],
            ['get', '/imports/1', 'people.view', 'imports.create'],
            ['post', '/imports/1/check', 'people.view', 'imports.create'],
            ['put', '/imports/1/rows/1', 'people.view', 'imports.create'],
            ['put', '/imports/1/rows/1/decision', 'people.view', 'imports.create'],
            ['post', '/imports/1/submit', 'people.view', 'imports.create'],
            ['get', '/imports/1/report', 'people.view', 'imports.create'],
            ['delete', '/imports/1', 'people.view', 'imports.create'],
            ['post', '/imports/1/approve', 'people.view', 'imports.create', 'imports.approve'],
            ['get', '/duplicates', 'people.view', 'people.merge'],
            ['post', '/duplicates/scan', 'people.view', 'people.merge'],
            ['post', '/duplicates/1/merge', 'people.view', 'people.merge'],
            ['post', '/duplicates/1/dismiss', 'people.view', 'people.merge'],
            ['post', '/merges/1/undo', 'people.view', 'people.merge'],
            ['post', '/people/1/consents', 'people.view', 'people.manage'],
            ['get', '/messaging/campaigns', 'campaigns.manage'],
            ['post', '/messaging/campaigns', 'campaigns.manage'],
            ['get', '/messaging/campaigns/1', 'campaigns.manage'],
            ['put', '/messaging/campaigns/1', 'campaigns.manage'],
            ['delete', '/messaging/campaigns/1', 'campaigns.manage'],
            ['post', '/messaging/campaigns/1/submit', 'campaigns.manage'],
            ['post', '/messaging/campaigns/1/cancel', 'campaigns.manage'],
            ['get', '/messaging/audiences', 'campaigns.manage'],
            ['post', '/messaging/audiences', 'campaigns.manage'],
            ['put', '/messaging/audiences/1', 'campaigns.manage'],
            ['get', '/messaging/templates', 'campaigns.manage'],
            ['post', '/messaging/templates', 'campaigns.manage'],
            ['put', '/messaging/templates/1', 'campaigns.manage'],
            ['post', '/messaging/campaigns/1/approve', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/campaigns/1/return', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/campaigns/1/resume', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/campaigns/1/retry', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/audiences/1/approve', 'campaigns.manage', 'campaigns.approve', 'people.view'],
            ['post', '/messaging/templates/1/provider', 'campaigns.manage', 'campaigns.approve'],
            ['get', '/messaging/opt-outs', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/opt-outs', 'campaigns.manage', 'campaigns.approve'],
            ['delete', '/messaging/opt-outs/1', 'campaigns.manage', 'campaigns.approve'],
            ['get', '/messaging/settings', 'campaigns.manage', 'campaigns.approve'],
            ['post', '/messaging/settings/email/check', 'campaigns.manage', 'campaigns.approve'],
            ['get', '/reports/people', 'people.view', 'reports.view'],
            ['get', '/reports/people/export', 'people.view', 'reports.view'],
            ['get', '/reports/campaigns', 'campaigns.manage'],
            ['get', '/reports/campaigns/export', 'campaigns.manage'],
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
    public function test_route_needs_its_permission(string $method, string $url, string ...$permissions): void
    {
        $url = str_replace('{id}', (string) User::factory()->create()->id, $url);
        $this->$method($url)->assertRedirect('/login');

        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user)->$method($url)->assertForbidden();

        // The last permission is the one being tested: the others alone must not be enough.
        foreach ($permissions as $permission) {
            $this->actingAs($user->fresh())->$method($url)->assertForbidden();
            $user->givePermissionTo($permission);
        }
        $this->assertNotSame(403, $this->actingAs($user->fresh())->$method($url)->getStatusCode());
    }

    /** Fails when somebody adds a page and forgets to protect it. */
    public function test_every_route_is_public_on_purpose_or_requires_sign_in(): void
    {
        $public = ['/', 'up', 'login', 'locale', 'two-factor-challenge', 'storage/{path}',
            // These prove themselves with a signature; see MessagingTest.
            'unsubscribe/{recipient}', 'webhooks/whatsapp'];
        foreach (Route::getRoutes() as $route) {
            $protected = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth'));
            $this->assertTrue($protected || in_array($route->uri(), $public), "{$route->uri()} is unprotected");
        }
    }
}
