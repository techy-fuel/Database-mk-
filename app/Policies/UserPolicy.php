<?php

namespace App\Policies;

use App\Models\User;
use App\Support\AccessScope;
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
            && self::covers($actor, $target->getAllPermissions()->pluck('name')->all())
            && self::reaches($actor, $target->scopes);
    }

    /**
     * Departments and branches can be given, and accounts holding them changed, only by someone who has them.
     *
     * @param  iterable<array|object>  $scopes  rows with department_id and branch_id
     */
    public static function reaches(User $actor, iterable $scopes): bool
    {
        $own = AccessScope::for($actor);

        // A row without a branch is wider than one with a branch; allows() treats null accordingly.
        return collect($scopes)->every(fn ($s) => $own->allows(data_get($s, 'department_id'), data_get($s, 'branch_id')));
    }

    /** @param iterable<string> $permissions */
    public static function covers(User $actor, iterable $permissions): bool
    {
        return collect($permissions)->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
