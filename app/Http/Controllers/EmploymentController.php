<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\EmploymentRecord;
use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Permissions;
use App\Support\Placement;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Teachers and staff. Ended records stay as history. */
class EmploymentController extends Controller
{
    use FindsPeople;

    public function prepare(array $input, AccessScope $scope): Closure
    {
        $data = $this->validated($input, $scope);

        return function (Person $person) use ($data) {
            $record = $person->employmentRecords()->create($this->values($data));
            AuditLog::record('employment.created', $person, null, $this->snapshot($record));
            $this->savePrivate($person, $record, $data);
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
        $record = $person->employmentRecords()->findOrFail($record);
        $scope = AccessScope::for($request->user());
        abort_unless($scope->allows($record->department_id, $record->branch_id), 404);
        $data = $this->validated($request->all(), $scope);

        DB::transaction(function () use ($person, $record, $data) {
            $old = $this->snapshot($record);
            $record->update($this->values($data));
            $new = $this->snapshot($record->refresh());
            if ($old !== $new) {
                AuditLog::record('employment.updated', $person, $old, $new);
            }
            $this->savePrivate($person, $record, $data);
        });

        return back()->with('success', 'saved');
    }

    private function validated(array $input, AccessScope $scope): array
    {
        $data = Validator::make($input, [
            'kind' => ['required', Rule::in(['teacher', 'staff'])],
            'designation' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:joined_on'],
            'previous_service' => ['nullable', 'string', 'max:5000'],
            'confidential_notes' => ['nullable', 'string', 'max:5000'],
        ])->validate();
        $department = $data['department_id'] ?? null;
        $branch = $data['branch_id'] ?? null;
        Placement::inScope($scope, $department ? (int) $department : null, $branch ? (int) $branch : null);

        return $data;
    }

    private function values(array $data): array
    {
        $keys = ['kind', 'designation', 'department_id', 'branch_id', 'joined_on', 'ended_on'];

        return array_replace(array_fill_keys($keys, null), array_intersect_key($data, array_flip($keys)));
    }

    private function snapshot(EmploymentRecord $record): array
    {
        return [
            'employment_record_id' => $record->id,
            ...$record->only('kind', 'designation', 'department_id', 'branch_id'),
            'joined_on' => $record->joined_on?->toDateString(),
            'ended_on' => $record->ended_on?->toDateString(),
        ];
    }

    /** Audited as "changed" only: the text itself never goes into the audit log. */
    private function savePrivate(Person $person, EmploymentRecord $record, array $data): void
    {
        if (! Auth::user()->can(Permissions::EMPLOYMENT_PRIVATE)) {
            return;
        }
        $values = ['previous_service' => $data['previous_service'] ?? null, 'confidential_notes' => $data['confidential_notes'] ?? null];
        $private = $record->private()->first();
        if (($private?->only(array_keys($values)) ?? array_fill_keys(array_keys($values), null)) !== $values) {
            $record->private()->updateOrCreate([], $values);
            AuditLog::record('employment.private_changed', $person, null, ['employment_record_id' => $record->id]);
        }
    }
}
