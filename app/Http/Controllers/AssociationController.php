<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\Person;
use App\Models\PersonAssociation;
use App\Support\AccessScope;
use App\Support\Placement;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** People connected in another way, such as donors or visitors. Ended records stay as history. */
class AssociationController extends Controller
{
    use FindsPeople;

    public function prepare(array $input, AccessScope $scope): Closure
    {
        $data = $this->validated($input, $scope);

        return function (Person $person) use ($data) {
            $record = $person->associations()->create($this->values($data));
            AuditLog::record('association.created', $person, null, $this->snapshot($record));
        };
    }

    public function store(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $attach = $this->prepare($request->all(), AccessScope::for($request->user()));
        DB::transaction(fn () => $attach($person));

        return back()->with('success', 'saved');
    }

    public function update(Request $request, int $person, int $record): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $record = $person->associations()->findOrFail($record);
        $scope = AccessScope::for($request->user());
        abort_unless($scope->allows($record->department_id, $record->branch_id), 404);
        $data = $this->validated($request->all(), $scope);

        DB::transaction(function () use ($person, $record, $data) {
            $old = $this->snapshot($record);
            $record->update($this->values($data));
            $new = $this->snapshot($record->refresh());
            if ($old !== $new) {
                AuditLog::record('association.updated', $person, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    private function validated(array $input, AccessScope $scope): array
    {
        $data = Validator::make($input, [
            'association_type' => ['required', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ])->validate();
        $department = $data['department_id'] ?? null;
        $branch = $data['branch_id'] ?? null;
        Placement::inScope($scope, $department ? (int) $department : null, $branch ? (int) $branch : null);

        return $data;
    }

    private function values(array $data): array
    {
        $keys = ['association_type', 'department_id', 'branch_id', 'starts_on', 'ended_on'];

        return array_replace(array_fill_keys($keys, null), array_intersect_key($data, array_flip($keys)));
    }

    private function snapshot(PersonAssociation $record): array
    {
        return [
            'association_record_id' => $record->id,
            ...$record->only('association_type', 'department_id', 'branch_id'),
            'starts_on' => $record->starts_on?->toDateString(),
            'ended_on' => $record->ended_on?->toDateString(),
        ];
    }
}
