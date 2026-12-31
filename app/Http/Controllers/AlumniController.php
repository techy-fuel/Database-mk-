<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AlumniEngagement;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\PersonSearch;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The alumni directory, and what is known about an alumnus today. */
class AlumniController extends Controller
{
    use FindsPeople;

    public function index(Request $request): Response
    {
        $filters = array_filter($request->validate(PersonSearch::rules()), filled(...));
        $scope = AccessScope::for($request->user());
        $people = PersonSearch::query($scope, [...$filters, 'category' => 'graduate'])
            ->with(['contacts', 'city', 'graduations', 'alumniRecord'])
            ->orderBy('full_name')->orderBy('id')->paginate(25)->withQueryString()
            ->through(fn (Person $p) => [
                ...$p->only('id', 'full_name', 'full_name_latin', 'father_name', 'city'),
                'phone' => $p->contacts->first(fn ($c) => $c->type !== 'email')?->value_normalized,
                'profile' => $p->alumniRecord?->only('occupation', 'organisation', 'country'),
                'graduations' => $p->graduations->filter(fn ($g) => $scope->allows($g->department_id, $g->branch_id))->values(),
            ]);

        return Inertia::render('Alumni/Index', [
            'people' => $people,
            'filters' => (object) $filters,
            'options' => [...Placement::options($scope), 'cities' => City::orderBy('name_en')->get()],
            'countries' => Alumni::countries(),
        ]);
    }

    public function update(Request $request, int $person): RedirectResponse
    {
        $person = $this->alumnus($request, $person);
        $data = $request->validate([...Alumni::profileRules(), 'city_id' => ['nullable', 'integer', 'exists:cities,id']]);

        DB::transaction(function () use ($request, $person, $data) {
            Alumni::saveProfile($person, array_replace(['occupation' => null, 'organisation' => null, 'country' => null], $data));
            $old = $person->city_id;
            $city = isset($data['city_id']) ? (int) $data['city_id'] : null;
            if ($old !== $city) {
                $person->update(['city_id' => $city, 'updated_by' => $request->user()->id]);
                AuditLog::record('person.updated', $person, ['city_id' => $old], ['city_id' => $city]);
            }
        });

        return back()->with('success', 'saved');
    }

    public function engage(Request $request, int $person): RedirectResponse
    {
        $person = $this->alumnus($request, $person);
        $data = $request->validate([
            'type' => ['required', Rule::in(AlumniEngagement::TYPES)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1950-01-01'],
            'note' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $person, $data) {
            $person->engagements()->create([...$data, 'recorded_by' => $request->user()->id]);
            AuditLog::record('engagement.created', $person, null, $data);
        });

        return back()->with('success', 'saved');
    }

    public function forget(Request $request, int $person, int $record): RedirectResponse
    {
        $person = $this->alumnus($request, $person);
        $entry = $person->engagements()->findOrFail($record);
        DB::transaction(function () use ($person, $entry) {
            AuditLog::record('engagement.removed', $person, [...$entry->only('type', 'note'), 'occurred_on' => $entry->occurred_on->toDateString()]);
            $entry->delete();
        });

        return back()->with('success', 'saved');
    }

    private function alumnus(Request $request, int $id): Person
    {
        $person = $this->person($request, $id, true);
        // Only departments the person graduated from keep the alumni profile.
        $scope = AccessScope::for($request->user());
        abort_unless($person->graduations->contains(fn ($g) => $scope->allows($g->department_id, $g->branch_id)), 404);

        return $person;
    }
}
