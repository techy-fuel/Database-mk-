<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Account', [
            'profile' => $user->only('name', 'email'),
            'mustChangePassword' => $user->must_change_password,
            'twoFactor' => [
                'required' => $user->mustUseTwoFactor(),
                'enabled' => $user->hasEnabledTwoFactorAuthentication(),
                'pending' => $user->two_factor_secret !== null && ! $user->hasEnabledTwoFactorAuthentication(),
            ],
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')
                ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                ->map(fn ($s) => [
                    'current' => $s->id === $request->session()->getId(),
                    'ip' => $s->ip_address,
                    'agent' => $s->user_agent,
                    'lastActive' => date(DATE_ATOM, $s->last_activity),
                ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'current_password' => ['required', 'current_password:web'],
        ]);
        unset($data['current_password']);

        $old = $user->only('name', 'email');
        $user->update($data);
        if ($user->wasChanged(['name', 'email'])) {
            AuditLog::record('user.updated', $user, $old, $user->only('name', 'email'));
        }

        return back()->with('success', 'saved');
    }

    public function endOtherSessions(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password:web']]);
        $request->user()->endSessions($request->session()->getId());
        AuditLog::record('user.sessions_ended', $request->user());

        return back()->with('success', 'sessionsEnded');
    }

    public function locale(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(array_keys(config('security.locales')))]]);
        $request->session()->put('locale', $data['locale']);
        $request->user()?->update($data);

        return back();
    }
}
