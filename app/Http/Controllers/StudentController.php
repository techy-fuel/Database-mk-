<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\Person;
use App\Models\StudentRecord;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\Placement;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Student records and their enrolment history. A move closes one enrolment and opens the next. */
class StudentController extends Controller
{
    use FindsPeople;

    /** Validates now and returns the step that saves, so a new person and first record are saved together. */
    public function prepare(array $input, AccessScope $scope): Closure
    {
        $data = Validator::make($input, [...$this->recordRules(null), ...Placement::RULES, 'starts_on' => ['required', 'date_format:Y-m-d']])->validate();
        $place = Placement::check($scope, $data);

        return function (Person $person) use ($data, $place) {
            $student = $person->studentRecords()->create([...$this->recordValues($data), 'status' => 'active']);
            $student->enrollments()->create([...$place, 'starts_on' => $data['starts_on']]);
            AuditLog::record('student.created', $person, null, $this->snapshot($student));
        };
    }

    public function store(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $attach = $this->prepare($request->all(), AccessScope::for($request->user()));
        DB::transaction(fn () => $attach($person));

        return back()->with('success', 'saved');
    }

    public function update(Request $request, int $person, int $student): RedirectResponse
    {
        [$person, $student] = $this->student($request, $person, $student);
        $data = $request->validate($this->recordRules($student));

        return $this->change('student.updated', $person, $student, fn () => $student->update($this->recordValues($data)));
    }

    public function move(Request $request, int $person, int $student): RedirectResponse
    {
        [$person, $student] = $this->student($request, $person, $student);
        $data = $request->validate([
            ...Placement::RULES,
            'reason' => ['required', Rule::in(['promoted', 'transferred', 'correction'])],
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $place = Placement::check(AccessScope::for($request->user()), $data);

        return $this->change("student.{$data['reason']}", $person, $student, function () use ($student, $data, $place) {
            $open = $student->enrollments()->whereNull('ends_on')->lockForUpdate()->first();
            $this->ensure($open !== null, 'reason', 'not_enrolled');
            $previous = $student->enrollments()->where('id', '<', $open->id)->first();
            $earliest = $data['reason'] === 'correction' ? $previous?->ends_on : $open->starts_on;
            $this->ensure(! $earliest || $data['starts_on'] >= $earliest->toDateString(), 'starts_on', 'before_previous');

            if ($data['reason'] === 'correction') {
                $open->update([...$place, 'starts_on' => $data['starts_on']]);

                return;
            }
            $open->update(['ends_on' => $data['starts_on'], 'end_reason' => $data['reason']]);
            $student->enrollments()->create([...$place, 'starts_on' => $data['starts_on']]);
        });
    }

    public function status(Request $request, int $person, int $student): RedirectResponse
    {
        [$person, $student] = $this->student($request, $person, $student);
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'graduated', 'left'])],
            'date' => ['nullable', 'required_if:status,graduated,left', 'date_format:Y-m-d', 'before_or_equal:today'],
            'leaving_reason' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->change('student.status_changed', $person, $student, function () use ($student, $data) {
            $latest = $student->enrollments()->lockForUpdate()->first();
            if (in_array($data['status'], ['graduated', 'left'])) {
                $this->ensure($data['date'] >= $latest->starts_on->toDateString(), 'date', 'before_previous');
                $latest->update(['ends_on' => $data['date'], 'end_reason' => $data['status'] === 'left' ? 'left' : 'completed']);
                $student->update(['status' => $data['status'], 'left_on' => $data['date'], 'leaving_reason' => $data['leaving_reason'] ?? null]);

                return;
            }
            // Undoes a mistaken "left" or "graduated". A student who really returns gets a new record.
            $latest->update(['ends_on' => null, 'end_reason' => null]);
            $student->update(['status' => $data['status'], 'left_on' => null, 'leaving_reason' => null]);
        });
    }

    /** @return array{Person, StudentRecord} */
    private function student(Request $request, int $person, int $student): array
    {
        $person = $this->person($request, $person, true);
        $student = $person->studentRecords()->findOrFail($student);
        $latest = $student->enrollments()->first();
        abort_unless($latest && AccessScope::for($request->user())->allows($latest->department_id, $latest->branch_id), 404);

        return [$person, $student];
    }

    private function change(string $action, Person $person, StudentRecord $student, Closure $work): RedirectResponse
    {
        DB::transaction(function () use ($action, $person, $student, $work) {
            $old = $this->snapshot($student);
            $work();
            Alumni::follow($student->refresh());
            $new = $this->snapshot($student);
            if ($old !== $new) {
                AuditLog::record($action, $person, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    private function recordRules(?StudentRecord $student): array
    {
        return [
            'registration_no' => ['nullable', 'string', 'max:60', Rule::unique('student_records')->ignore($student)],
            'admitted_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'admission_year' => ['nullable', 'integer', 'between:1900,2200'],
        ];
    }

    private function recordValues(array $data): array
    {
        $admitted = $data['admitted_on'] ?? null;

        return [
            'registration_no' => $data['registration_no'] ?? null,
            'admitted_on' => $admitted,
            'admission_year' => $data['admission_year'] ?? ($admitted ? (int) substr($admitted, 0, 4) : null),
        ];
    }

    private function snapshot(StudentRecord $student): array
    {
        $latest = $student->enrollments()->first();

        return [
            'student_record_id' => $student->id,
            ...$student->only('registration_no', 'admission_year', 'status', 'leaving_reason'),
            'admitted_on' => $student->admitted_on?->toDateString(),
            'left_on' => $student->left_on?->toDateString(),
            ...($latest?->only('department_id', 'branch_id', 'course_id', 'class_id', 'academic_session_id') ?? []),
            'starts_on' => $latest?->starts_on->toDateString(),
        ];
    }

    private function ensure(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => __("messages.$message")]);
        }
    }
}
