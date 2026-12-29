<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The people list. Every filter looks only at records inside the user's scope, so a filter
 * cannot be used to discover that a visible person also belongs somewhere else.
 */
final class PersonSearch
{
    public const CATEGORIES = ['student', 'teacher', 'staff', 'associated'];

    public const STUDENT_STATUSES = ['active', 'suspended', 'graduated', 'left'];

    private const STUDENT_ONLY = ['course', 'class', 'session', 'admission_year'];

    public static function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1'];

        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(self::CATEGORIES)],
            'status' => ['nullable', Rule::in(self::STUDENT_STATUSES)],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'department' => $id, 'branch' => $id, 'course' => $id, 'class' => $id, 'session' => $id, 'city' => $id,
            'admission_year' => ['nullable', 'integer', 'between:1900,2200'],
            'sort' => ['nullable', Rule::in(['full_name', 'father_name', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    public static function query(AccessScope $scope, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? null;
        $query = $scope->people(Person::query())
            ->when($f('gender'), fn ($q, $v) => $q->where('gender', $v))
            ->when($f('city'), fn ($q, $v) => $q->where('city_id', $v));

        if (filled($f('search'))) {
            self::text($query, $scope, $f('search'));
        }

        $place = array_filter(['department_id' => $f('department'), 'branch_id' => $f('branch')]);
        $studentOnly = array_filter($filters, fn ($v, $k) => $v && in_array($k, self::STUDENT_ONLY), ARRAY_FILTER_USE_BOTH) !== [];
        $category = $f('category') ?? ($studentOnly || $f('status') ? 'student' : null);

        if ($category || $place) {
            $sources = array_filter([
                in_array($category, [null, 'student']) ? self::students($scope, $filters, $place) : null,
                in_array($category, [null, 'teacher', 'staff']) ? self::filterAppointments($scope, 'employment_records', $place, $f('status'))
                    ->when($category, fn ($q, $v) => $q->where('kind', $v)) : null,
                in_array($category, [null, 'associated']) ? self::filterAppointments($scope, 'person_associations', $place, $f('status')) : null,
            ]);
            $query->where(function (Builder $q) use ($sources) {
                foreach ($sources as $source) {
                    $q->orWhereIn('people.id', $source);
                }
            });
        }

        return $query;
    }

    /** Enrolments joined to their student; $current keeps only the latest one of each student record. */
    public static function enrollments(bool $current): QueryBuilder
    {
        return DB::table('enrollments as e')->join('student_records as s', 's.id', '=', 'e.student_record_id')
            ->when($current, fn ($q) => $q->whereNotExists(fn ($n) => $n->from('enrollments as n')
                ->whereColumn('n.student_record_id', 'e.student_record_id')->whereColumn('n.id', '>', 'e.id')));
    }

    public static function appointments(string $table, bool $current): QueryBuilder
    {
        return DB::table($table)->when($current, fn ($q) => $q->whereNull('ended_on'));
    }

    private static function students(AccessScope $scope, array $filters, array $place): QueryBuilder
    {
        $columns = ['course' => 'e.course_id', 'class' => 'e.class_id', 'session' => 'e.academic_session_id',
            'admission_year' => 's.admission_year', 'status' => 's.status'];
        $query = $scope->limit(self::enrollments(true), 'e.department_id', 'e.branch_id')->select('s.person_id');
        foreach ($place as $column => $value) {
            $query->where("e.$column", $value);
        }
        foreach ($columns as $key => $column) {
            $query->when($filters[$key] ?? null, fn ($q, $v) => $q->where($column, $v));
        }

        return $query;
    }

    private static function filterAppointments(AccessScope $scope, string $table, array $place, ?string $status): QueryBuilder
    {
        return $scope->limit(DB::table($table), 'department_id', 'branch_id')->select('person_id')->where($place)
            ->when($status === 'active', fn ($q) => $q->whereNull('ended_on'))
            ->when($status === 'left', fn ($q) => $q->whereNotNull('ended_on'))
            ->when(in_array($status, ['suspended', 'graduated']), fn ($q) => $q->whereRaw('1 = 0'));
    }

    /** Every word must match the name, father's name, a contact, or the registration number. */
    private static function text(Builder $query, AccessScope $scope, string $text): void
    {
        $contains = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';
        $phone = Normalize::phone($text);
        $digits = preg_replace('/\D+/', '', Normalize::name($text));
        $words = array_filter(array_map(Normalize::name(...), preg_split('/\s+/u', trim($text))), fn ($w) => $w !== '');
        $registered = $scope->limit(self::enrollments(false), 'e.department_id', 'e.branch_id')
            ->where('s.registration_no', 'like', $contains(trim($text)))->select('s.person_id');

        $query->where(function (Builder $q) use ($contains, $phone, $digits, $words, $registered, $text) {
            $q->whereIn('people.id', $registered)
                ->orWhereHas('contacts', fn ($c) => $c->where('value_normalized', $phone ?? mb_strtolower(trim($text)))
                    // Part of a number: ignore the leading zero of a local number.
                    ->when(strlen($digits) >= 5, fn ($c) => $c->orWhere('value_normalized', 'like', $contains(ltrim($digits, '0')))));
            if ($words) {
                $q->orWhere(function (Builder $names) use ($words, $contains) {
                    foreach ($words as $word) {
                        $names->where(fn ($n) => $n->where('name_search', 'like', $contains($word))
                            ->orWhere('father_name_search', 'like', $contains($word)));
                    }
                });
            }
        });
    }
}
