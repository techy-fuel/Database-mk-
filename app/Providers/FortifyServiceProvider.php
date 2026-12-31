<?php

namespace App\Providers;

use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        // A deactivated account gets the same answer as a wrong password.
        Fortify::authenticateUsing(function (Request $request) {
            $email = Str::lower((string) $request->input('email'));
            $user = User::where('email', $email)->first();
            // MySQL takes "á" for "a". Only the exact address counts, or each spelling would get its own attempts.
            $user = $user?->email === $email ? $user : null;
            // An unknown address takes as long as a known one, so the time does not reveal who has an account.
            $matches = Hash::check((string) $request->input('password'), $user->password ?? self::unknown());

            return $user && $matches && $user->is_active ? $user : null;
        });

        Fortify::loginView(fn () => Inertia::render('Auth/Login'));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactorChallenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword'));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::transliterate(Str::lower((string) $request->input('email'))).'|'.$request->ip()),
            Limit::perMinute(30)->by('ip|'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by((string) $request->session()->get('login.id')));
    }

    /** The hash of a password nobody knows, made with the current settings. */
    private static function unknown(): string
    {
        return Cache::rememberForever('unknown-password-'.config('hashing.bcrypt.rounds', 12), fn () => Hash::make(Str::random(40)));
    }
}
