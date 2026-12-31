<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DuplicateCandidate;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Support\AccessScope;
use App\Support\DuplicateFinder;
use App\Support\PersonMerger;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pairs of people who may be the same. The system only suggests; a person compares and decides. */
class DuplicateController extends Controller
{
    public function index(Request $request): Response
    {
        $scope = AccessScope::for($request->user());

        return Inertia::render('Duplicates/Index', [
            'pairs' => $this->open($scope)->orderBy('id')->paginate(10)->through(fn (DuplicateCandidate $c) => [
                ...$c->only('id', 'reason'),
                'people' => [$this->summary($c->personA, $scope), $this->summary($c->personB, $scope)],
            ]),
            'options' => Placement::options($scope),
        ]);
    }

    public function scan(): RedirectResponse
    {
        AuditLog::record('duplicates.scanned', null, null, ['found' => DuplicateFinder::scan()]);

        return back()->with('success', 'scanned');
    }

    public function merge(Request $request, int $candidate): RedirectResponse
    {
        $candidate = $this->open(AccessScope::for($request->user()))->findOrFail($candidate);
        $keep = (int) $request->validate(['keep' => ['required', 'integer', Rule::in([$candidate->person_a_id, $candidate->person_b_id])]])['keep'];
        [$kept, $other] = $keep === $candidate->person_a_id ? [$candidate->personA, $candidate->personB] : [$candidate->personB, $candidate->personA];
        PersonMerger::merge($kept, $other, $request->user());

        return back()->with('success', 'merged');
    }

    public function dismiss(Request $request, int $candidate): RedirectResponse
    {
        $candidate = $this->open(AccessScope::for($request->user()))->findOrFail($candidate);
        $candidate->update(['status' => 'dismissed', 'reviewed_by' => $request->user()->id]);
        AuditLog::record('duplicates.dismissed', $candidate->personA, null, ['other_person_id' => $candidate->person_b_id]);

        return back()->with('success', 'saved');
    }

    public function undo(Request $request, int $merge): RedirectResponse
    {
        $merge = PersonMerge::undoableBy($request->user())->findOrFail($merge);
        AccessScope::for($request->user())->people(Person::query(), true)->findOrFail($merge->kept_person_id);
        PersonMerger::undo($merge, $request->user());

        return back()->with('success', 'mergeUndone');
    }

    /** Only pairs where the user may change both people. */
    private function open(AccessScope $scope)
    {
        $people = fn () => $scope->people(Person::query(), true)->select('people.id');

        return DuplicateCandidate::where('status', 'open')->whereIn('person_a_id', $people())->whereIn('person_b_id', $people())
            ->with(collect(['personA', 'personB'])->flatMap(fn ($p) => array_map(fn ($r) => "$p.$r", ['contacts', 'city', 'studentRecords.enrollments', 'employmentRecords', 'associations', 'graduations']))->all());
    }

    private function summary(Person $p, AccessScope $scope): array
    {
        return [
            ...$p->only('id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'area', 'address', 'city', 'created_at'),
            'date_of_birth' => $p->date_of_birth?->toDateString(),
            'contacts' => $p->contacts->pluck('value_normalized'),
            'records' => PersonController::records($p, $scope),
        ];
    }
}
