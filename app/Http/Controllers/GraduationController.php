<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Graduation;
use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\Placement;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Graduations. Those of current student records appear by themselves when the student's status changes. */
class GraduationController extends Controller
{
    use FindsPeople;

    public function prepare(array $input, AccessScope $scope): Closure
    {
        $data = $this->validated($input, $scope);

        return function (Person $person) use ($data) {
            $this->refuseDuplicate($person, $data);
            $graduation = $person->graduations()->create($data);
            AuditLog::record('graduation.created', $person, null, Alumni::snapshot($graduation));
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
        [$person, $graduation, $scope] = $this->find($request, $person, $record);
        // Place and year of a linked graduation come from the student record and are changed there.
        $data = $graduation->student_record_id
            ? Validator::make($request->all(), $this->yearRules($graduation->graduation_year))->safe()->only('hijri_year', 'certificate_no')
            : $this->validated($request->all(), $scope);

        DB::transaction(function () use ($person, $graduation, $data) {
            $this->refuseDuplicate($person, [...$graduation->getAttributes(), ...$data], $graduation->id);
            $old = Alumni::snapshot($graduation);
            $graduation->update($data);
            $new = Alumni::snapshot($graduation->refresh());
            if ($old !== $new) {
                AuditLog::record('graduation.updated', $person, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    /** For an entry made by mistake. The audit log keeps what it said. */
    public function destroy(Request $request, int $person, int $record): RedirectResponse
    {
        [$person, $graduation] = $this->find($request, $person, $record);
        abort_if($graduation->student_record_id !== null, 409);
        // Without any record no department could see the person any more.
        if (! $person->studentRecords()->exists() && ! $person->employmentRecords()->exists() && ! $person->associations()->exists() && $person->graduations()->count() === 1) {
            throw ValidationException::withMessages(['graduation' => __('messages.last_record')]);
        }
        DB::transaction(function () use ($person, $graduation) {
            AuditLog::record('graduation.removed', $person, Alumni::snapshot($graduation));
            $graduation->delete();
        });

        return back()->with('success', 'saved');
    }

    /** @return array{Person, Graduation, AccessScope} */
    private function find(Request $request, int $person, int $record): array
    {
        $person = $this->person($request, $person, true);
        $graduation = $person->graduations()->findOrFail($record);
        $scope = AccessScope::for($request->user());
        abort_unless($scope->allows($graduation->department_id, $graduation->branch_id), 404);

        return [$person, $graduation, $scope];
    }

    private function validated(array $input, AccessScope $scope): array
    {
        $year = is_numeric($input['graduation_year'] ?? null) ? (int) $input['graduation_year'] : null;
        $data = Validator::make($input, [
            'department_id' => Placement::RULES['department_id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'course_id' => Placement::RULES['course_id'],
            'graduation_year' => ['nullable', 'required_without:hijri_year', 'integer', 'between:1900,'.now()->year],
            ...$this->yearRules($year),
        ])->validate();
        $data = array_map(fn ($v) => $v === '' ? null : $v, array_replace(
            array_fill_keys(['department_id', 'branch_id', 'course_id', 'graduation_year', 'hijri_year', 'certificate_no'], null), $data));
        Placement::inScope($scope, (int) $data['department_id'], $data['branch_id'] ? (int) $data['branch_id'] : null);
        if ($data['course_id'] && ! Course::whereKey($data['course_id'])->where('department_id', $data['department_id'])->exists()) {
            throw ValidationException::withMessages(['course_id' => __('messages.wrong_course')]);
        }

        return $data;
    }

    private function yearRules(?int $year): array
    {
        return [
            'hijri_year' => ['nullable', 'integer', 'between:1300,'.(Alumni::hijri(now()->year) + 1), function ($attribute, $value, $fail) use ($year) {
                if ($year && abs((int) $value - Alumni::hijri($year)) > 1) {
                    $fail(__('messages.years_differ'));
                }
            }],
            'certificate_no' => ['nullable', 'string', 'max:60'],
        ];
    }

    private function refuseDuplicate(Person $person, array $data, ?int $except = null): void
    {
        $same = $person->graduations()->whereKeyNot($except ?? 0)->where(['department_id' => $data['department_id'], 'course_id' => $data['course_id']])
            ->where(fn ($q) => $q->where(fn ($y) => $y->whereNotNull('graduation_year')->where('graduation_year', $data['graduation_year']))
                ->orWhere(fn ($y) => $y->whereNotNull('hijri_year')->where('hijri_year', $data['hijri_year'])))->exists();
        if ($same) {
            throw ValidationException::withMessages(['graduation_year' => __('messages.same_graduation')]);
        }
    }
}
