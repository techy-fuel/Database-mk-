<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permissions;

class UserPolicy
{
    /**
     * Nobody may change an account more powerful than their own, or their own access.
     * The second rule also means the last administrator can never lock everyone out.
     */
    public function manage(User $actor, User $target): bool
    {
        return $actor->can(Permissions::USERS_MANAGE)
            && $actor->isNot($target)
            && self::covers($actor, $target->getAllPermissions()->pluck('name')->all());
    }

    /** @param iterable<string> $permissions */
    public static function covers(User $actor, iterable $permissions): bool
    {
        return collect($permissions)->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
