<?php

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use App\Support\PersonSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Personal shortcuts. They store only the filter, so results always follow the user's current access. */
class SavedFilterController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:80']])['name'];
        $filters = array_filter($request->validate(PersonSearch::rules()), filled(...));
        SavedFilter::updateOrCreate(['user_id' => $request->user()->id, 'name' => $name], ['filters' => (object) $filters]);

        return back()->with('success', 'saved');
    }

    public function destroy(Request $request, int $filter): RedirectResponse
    {
        SavedFilter::where('user_id', $request->user()->id)->findOrFail($filter)->delete();

        return back()->with('success', 'saved');
    }
}
