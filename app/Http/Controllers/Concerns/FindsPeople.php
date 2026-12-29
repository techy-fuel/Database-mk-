<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Permissions;
use Illuminate\Http\Request;

trait FindsPeople
{
    /** A person outside the user's scope answers "not found", so nobody can probe who exists. */
    private function person(Request $request, int|string $id, bool $toChange = false): Person
    {
        $query = Person::query();
        if (! $toChange && $request->user()->can(Permissions::PEOPLE_ARCHIVE)) {
            $query->withTrashed();
        }

        return AccessScope::for($request->user())->people($query, $toChange)->findOrFail($id);
    }
}
