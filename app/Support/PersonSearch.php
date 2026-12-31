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
    public const CATEGORIES = ['student', 'teacher', 'staff', 'associated', 'graduate', 'former'];

    /** Not studying any more. */
    public const ENDED = ['graduated', 'left'];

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
            // Hijri or Gregorian; the two ranges do not overlap.
            'graduation_year' => ['nullable', 'integer', 'between:1300,2200'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2'],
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

        if (filled($f('occupation'))) {
            $like = '%'.addcslashes(trim($f('occupation')), '%_\\').'%';
            $query->whereHas('alumniRecord', fn ($q) => $q->where(fn ($w) => $w->where('occupation', 'like', $like)->orWhere('organisation', 'like', $like)));
        }
        if (filled($f('occupation')) || $f('country')) {
            // The alumni profile belongs to the departments the person graduated from.
            $query->whereIn('people.id', self::graduates($scope, [], []));
        }
        $query->when($f('country'), fn ($q, $v) => $q->whereHas('alumniRecord', fn ($r) => $r->where('country', $v)));
        if ($f('graduation_year') && $f('category') !== 'graduate') {
            $query->whereIn('people.id', self::graduates($scope, ['graduation_year' => $f('graduation_year')], []));
        }

        $place = array_filter(['department_id' => $f('department'), 'branch_id' => $f('branch')]);
        $studentOnly = array_filter($filters, fn ($v, $k) => $v && in_array($k, self::STUDENT_ONLY), ARRAY_FILTER_USE_BOTH) !== [];
        // "Graduated" alone also means old graduates who have no student record here.
        $category = $f('category') ?? ($studentOnly || ($f('status') && $f('status') !== 'graduated') ? 'student' : null);

        if ($category || $place || $f('status')) {
            $sources = array_filter([
                in_array($category, [null, 'student']) ? self::students($scope, $filters, $place) : null,
                $category === 'former' ? self::students($scope, $filters, $place)->whereIn('s.status', self::ENDED) : null,
                in_array($category, [null, 'teacher', 'staff']) ? self::filterAppointments($scope, 'employment_records', $place, $f('status'))
                    ->when($category, fn ($q, $v) => $q->where('kind', $v)) : null,
                in_array($category, [null, 'associated']) ? self::filterAppointments($scope, 'person_associations', $place, $f('status')) : null,
                in_array($category, [null, 'graduate', 'former']) ? self::graduates($scope, $filters, $place) : null,
            ]);
            $query->where(function (Builder $q) use ($sources) {
                foreach ($sources as $source) {
                    $q->orWhereIn('people.id', $source);
                }
            });
        }

        if ($category === 'former') {
            // Somebody who graduated and now takes another course is a current student.
            $query->whereNotIn('people.id', self::students($scope, [], [])->whereNotIn('s.status', self::ENDED));
        }

        return $query;
    }

    /**
     * The records behind one category, one row per record, for counting by department, year and so on.
     * The person is joined as "p"; archived people are left out, as in the list.
     */
    public static function records(AccessScope $scope, string $category, array $filters = []): QueryBuilder
    {
        $place = array_filter(['department_id' => $filters['department'] ?? null, 'branch_id' => $filters['branch'] ?? null]);
        $query = match ($category) {
            'student' => self::students($scope, $filters, $place),
            'graduate' => self::graduates($scope, $filters, $place),
            default => self::filterAppointments($scope, 'employment_records', $place, $filters['status'] ?? null)->where('kind', $category),
        };

        return $query->join('people as p', 'p.id', '=', $category === 'student' ? 's.person_id' : 'person_id')->whereNull('p.deleted_at');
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

    private static function graduates(AccessScope $scope, array $filters, array $place): QueryBuilder
    {
        return $scope->limit(DB::table('graduations'), 'department_id', 'branch_id')->select('person_id')->where($place)
            ->when($filters['course'] ?? null, fn ($q, $v) => $q->where('course_id', $v))
            ->when($filters['graduation_year'] ?? null, fn ($q, $v) => $q->where($v < 1700 ? 'hijri_year' : 'graduation_year', $v))
            ->when(! in_array($filters['status'] ?? null, [null, 'graduated']), fn ($q) => $q->whereRaw('1 = 0'));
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
