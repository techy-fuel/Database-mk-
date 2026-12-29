<?php

namespace App\Models;

use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, SoftDeletes, TwoFactorAuthenticatable;

    protected $attributes = [
        'locale' => 'en',
        'is_active' => true,
        'must_change_password' => false,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(UserScope::class);
    }

    /** Accounts that can change who has access must use a second factor. */
    public function mustUseTwoFactor(): bool
    {
        return config('security.require_two_factor')
            && ($this->can(Permissions::USERS_MANAGE) || $this->can(Permissions::ROLES_MANAGE));
    }

    /** End this user's sessions everywhere, optionally keeping the current one. */
    public function endSessions(?string $exceptSessionId = null): int
    {
        // Also invalidates "remember me" cookies on other devices.
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return DB::table('sessions')->where('user_id', $this->id)
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))->delete();
    }
}
