<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

class RecordSecurityEvents
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, function (Login $e) {
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            $this->write('login', $e->user, $e->user->email);
        });
        $events->listen(Logout::class, fn (Logout $e) => $e->user && $this->write('logout', $e->user, $e->user->email));
        $events->listen(Failed::class, function (Failed $e) {
            $email = Str::lower(mb_substr((string) ($e->credentials['email'] ?? ''), 0, 255));
            $this->write('failed', User::where('email', $email)->first(), $email);
        });
        $events->listen(TwoFactorAuthenticationFailed::class, fn ($e) => $this->write('failed_2fa', $e->user, $e->user->email));

        $events->listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => AuditLog::record('user.two_factor_enabled', $e->user));
        $events->listen(TwoFactorAuthenticationDisabled::class, fn ($e) => AuditLog::record('user.two_factor_disabled', $e->user));
        $events->listen(RecoveryCodesGenerated::class, fn ($e) => AuditLog::record('user.recovery_codes_generated', $e->user));
    }

    private function write(string $event, ?User $user, ?string $email): void
    {
        LoginHistory::create([
            'user_id' => $user?->id,
            'email_attempted' => $email,
            'event' => $event,
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500) ?: null,
            'occurred_at' => now(),
        ]);
    }
}
