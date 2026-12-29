<?php

namespace Tests\Feature;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    private const PASSWORD = 'test-password-123';

    public function test_sign_in_and_out_are_recorded(): void
    {
        $user = $this->departmentUser();
        $this->post('/login', ['email' => strtoupper($user->email), 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->post('/logout');
        $this->assertGuest();
        $this->assertSame(['login', 'logout'], LoginHistory::where('user_id', $user->id)->orderBy('id')->pluck('event')->all());
    }

    public function test_wrong_password_and_unknown_email_get_the_same_answer_and_are_recorded(): void
    {
        $user = $this->departmentUser();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
        $this->assertSame(2, LoginHistory::where('event', 'failed')->count());
        $this->assertSame(1, LoginHistory::where('event', 'failed')->where('user_id', $user->id)->count());
    }

    public function test_inactive_user_cannot_sign_in_and_loses_an_open_session(): void
    {
        $user = $this->departmentUser();
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $user->forceFill(['is_active' => false])->save();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_repeated_attempts_are_throttled(): void
    {
        $user = $this->departmentUser();
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_two_factor_code_is_required_and_checked(): void
    {
        $user = $this->admin();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertSame(1, LoginHistory::where('event', 'failed_2fa')->count());

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp('ABCDEFGHIJKLMNOP')])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_administrator_without_two_factor_is_held_on_the_account_page(): void
    {
        $user = User::factory()->create()->assignRole('administration');
        foreach (['/dashboard', '/users', '/roles', '/activity/audit'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/account');
        }
        $this->actingAs($user)->get('/account')->assertOk();
        $this->actingAs($user)->post('/users', [])->assertRedirect('/account');
    }

    public function test_temporary_password_must_be_replaced(): void
    {
        $user = $this->departmentUser();
        $user->forceFill(['must_change_password' => true])->save();
        $this->actingAs($user)->get('/dashboard')->assertRedirect('/account');

        $weak = ['current_password' => self::PASSWORD, 'password' => 'short1', 'password_confirmation' => 'short1'];
        $this->put('/user/password', $weak)->assertSessionHasErrors('password');
        $same = ['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->put('/user/password', $same)->assertSessionHasErrors('password');

        $good = ['current_password' => self::PASSWORD, 'password' => 'another-good-456', 'password_confirmation' => 'another-good-456'];
        $this->put('/user/password', $good)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('another-good-456', $user->refresh()->password));
        $this->get('/dashboard')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_changed', 'user_id' => $user->id]);
    }

    public function test_user_can_end_other_sessions(): void
    {
        $user = $this->departmentUser();
        DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($user)->delete('/account/sessions', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('sessions', ['id' => 'elsewhere']);
        $this->delete('/account/sessions', ['current_password' => self::PASSWORD])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'elsewhere']);
    }

    public function test_there_is_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
    }
}
