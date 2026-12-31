<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Course;
use App\Models\Department;
use App\Models\ExportLog;
use App\Models\Person;
use App\Models\SchoolClass;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\Import\Spreadsheet;
use App\Support\Permissions;
use App\Support\PersonSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The filtered people list as Excel: the same limits as the screen, and every export is recorded. */
class PeopleExportController extends Controller
{
    /** Confidential staff notes are deliberately not available here. */
    public const COLUMNS = ['id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'mobile', 'whatsapp', 'landline', 'email',
        'city', 'area', 'address', 'category', 'status', 'registration_no', 'admission_year', 'department', 'branch', 'course', 'class', 'session', 'designation',
        'graduation_year', 'certificate_no', 'occupation', 'organisation', 'country'];

    public function __invoke(Request $request): BinaryFileResponse
    {
        $data = $request->validate([...PersonSearch::rules(), 'archived' => ['nullable', 'boolean'], 'columns' => ['required', 'array'], 'columns.*' => [Rule::in(self::COLUMNS)]]);
        $filters = array_filter(collect($data)->except('columns')->all(), filled(...));
        $columns = array_values(array_intersect(self::COLUMNS, $data['columns']));
        $scope = AccessScope::for($request->user());
        $archived = ($filters['archived'] ?? false) && $request->user()->can(Permissions::PEOPLE_ARCHIVE);
        $query = PersonSearch::query($scope, $filters)->when($archived, fn ($q) => $q->onlyTrashed()->whereNull('merged_into_id'))
            ->with(['contacts', 'city', 'studentRecords.enrollments', 'employmentRecords', 'associations', 'graduations', 'alumniRecord']);

        // Everybody at once takes seconds; PHP stops after 30 by default, the web server after 120.
        set_time_limit(120);
        $rows = function () use ($query, $columns, $scope) {
            yield array_map(fn ($c) => __("messages.export_$c"), $columns);
            $names = $this->names();
            foreach ($query->lazyById(500) as $person) {
                $values = $this->values($person, $scope, $names);
                yield array_map(fn ($c) => $values[$c] ?? '', $columns);
            }
        };
        $path = tempnam(sys_get_temp_dir(), 'export');
        $count = Spreadsheet::write($path, $rows()) - 1;
        $log = ExportLog::create(['user_id' => $request->user()->id, 'module' => 'people', 'filters' => (object) $filters, 'columns' => $columns, 'row_count' => $count]);
        AuditLog::record('people.exported', $log, null, ['rows' => $count, 'filters' => $filters, 'columns' => $columns]);

        return response()->download($path, 'people-'.now()->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** One line per person. Someone with several records has them in the same cell, in the same order. */
    private function values(Person $p, AccessScope $scope, array $names): array
    {
        $inScope = fn ($r) => $scope->allows($r->department_id, $r->branch_id);
        $line = fn (string $kind, string $status, $r, array $more = []) => [
            'category' => __("messages.export_kind_$kind"), 'status' => __("messages.export_status_$status"),
            'department' => $names['department'][$r->department_id] ?? '', 'branch' => $names['branch'][$r->branch_id] ?? '', ...$more,
        ];
        $lines = collect();
        foreach ($p->studentRecords as $s) {
            if ($e = $s->enrollments->first($inScope)) {
                $lines->push($line('student', $s->statusFor($scope), $e, [
                    'registration_no' => $s->registration_no, 'admission_year' => $s->admission_year,
                    'course' => $names['course'][$e->course_id] ?? '', 'class' => $names['class'][$e->class_id] ?? '', 'session' => $names['session'][$e->academic_session_id] ?? '',
                ]));
            }
        }
        foreach ($p->employmentRecords->filter($inScope) as $r) {
            $lines->push($line($r->kind, $r->ended_on ? 'left' : 'active', $r, ['designation' => $r->designation]));
        }
        foreach ($p->associations->filter($inScope) as $r) {
            $lines->push($line('associated', $r->ended_on ? 'left' : 'active', $r, ['designation' => $r->association_type]));
        }
        $graduations = $p->graduations->filter($inScope);
        foreach ($graduations->whereNull('student_record_id') as $r) {
            $lines->push($line('graduate', 'graduated', $r, ['course' => $names['course'][$r->course_id] ?? '']));
        }
        $alumni = $graduations->isEmpty() ? null : $p->alumniRecord;
        $joined = [];
        foreach (['category', 'status', 'registration_no', 'admission_year', 'department', 'branch', 'course', 'class', 'session', 'designation'] as $column) {
            $joined[$column] = $lines->pluck($column)->filter(filled(...))->join('; ');
        }
        $contacts = fn (string $type) => $p->contacts->where('type', $type)->pluck('value_normalized')->join('; ');

        return [
            ...$p->only('id', 'full_name', 'full_name_latin', 'father_name', 'area', 'address'), ...$joined,
            'graduation_year' => $graduations->map->yearLabel()->join('; '), 'certificate_no' => $graduations->pluck('certificate_no')->filter()->join('; '),
            'occupation' => $alumni?->occupation, 'organisation' => $alumni?->organisation,
            'country' => $alumni?->country ? Alumni::countryName($alumni->country, app()->getLocale()) : '',
            'gender' => $p->gender ? __("messages.export_gender_$p->gender") : '', 'date_of_birth' => $p->date_of_birth?->toDateString(),
            'city' => $p->city ? $this->name($p->city) : '',
            'mobile' => $contacts('mobile'), 'whatsapp' => $contacts('whatsapp'), 'landline' => $contacts('landline'), 'email' => $contacts('email'),
        ];
    }

    private function names(): array
    {
        $list = fn (string $model) => $model::all()->mapWithKeys(fn ($m) => [$m->id => $this->name($m)])->all();

        return ['department' => $list(Department::class), 'branch' => $list(Branch::class), 'course' => $list(Course::class), 'class' => $list(SchoolClass::class),
            'session' => AcademicSession::pluck('name', 'id')->all()];
    }

    private function name(object $unit): string
    {
        return (string) (app()->getLocale() === 'en' ? ($unit->name_en ?: $unit->name_ur) : ($unit->name_ur ?: $unit->name_en));
    }
}
