<?php

namespace App\Support\Import;

use App\Http\Controllers\AssociationController;
use App\Http\Controllers\EmploymentController;
use App\Http\Controllers\GraduationController;
use App\Http\Controllers\StudentController;
use App\Models\Branch;
use App\Models\City;
use App\Models\Course;
use App\Models\CustomField;
use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\SchoolClass;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\Normalize;
use App\Support\PersonWriter;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turns the text of one spreadsheet row into the same input the "Add person" form sends, then checks it
 * with the same rules. Anything it cannot understand becomes an error on that row; it never guesses.
 */
final class RowReader
{
    /** @var array<string, array<string, list<int>>> */
    private array $names = [];

    private Collection $customTypes;

    private readonly array $options;

    private readonly array $defaults;

    public function __construct(ImportBatch $batch, private readonly AccessScope $scope)
    {
        $this->options = $batch->options;
        $this->defaults = $batch->options['defaults'];
        $this->customTypes = CustomField::pluck('data_type', 'id');
        foreach (['department' => Department::class, 'branch' => Branch::class, 'city' => City::class] as $key => $model) {
            foreach ($model::where('is_active', true)->get() as $row) {
                $this->remember($key, $row->id, [$row->name_ur, $row->name_en, $row->code ?? null]);
            }
        }
        foreach (Alumni::countries() as $i => $code) {
            $this->remember('country', $i, [$code, Alumni::countryName($code, 'en'), Alumni::countryName($code, 'ur')]);
        }
        foreach (Course::where('is_active', true)->get() as $row) {
            $this->remember("course-$row->department_id", $row->id, [$row->name_ur, $row->name_en]);
        }
        foreach (SchoolClass::where('is_active', true)->get() as $row) {
            $this->remember("class-$row->course_id-$row->branch_id", $row->id, [$row->name_ur, $row->name_en]);
        }
    }

    /**
     * @param  array<string, string>  $mapped  field => text from the file
     * @return array{input: array, errors: array<string, string>, notes: list<string>}
     */
    public function read(array $mapped): array
    {
        $errors = $notes = [];
        $text = fn (string $field) => trim($mapped[$field] ?? '');
        $try = function (string $field, Closure $parse, string $message = 'import_bad_value') use ($text, &$errors) {
            if ($text($field) === '') {
                return null;
            }
            $value = $parse($text($field));
            if ($value === null) {
                $errors[$field] = __("messages.$message", ['value' => $text($field)]);
            }

            return $value;
        };
        $date = fn (string $field) => $try($field, $this->date(...), 'import_bad_date');

        $input = [
            'full_name' => $text('full_name'), 'full_name_latin' => $text('full_name_latin') ?: null, 'father_name' => $text('father_name') ?: null,
            'gender' => $try('gender', $this->gender(...)) ?? ($this->defaults['gender'] ?? null),
            'date_of_birth' => $date('date_of_birth'), 'area' => $text('area') ?: null, 'address' => $text('address') ?: null, 'notes' => $text('notes') ?: null,
            'contacts' => [], 'guardians' => [], 'custom' => [], 'consent' => $try('consent', $this->yesNo(...)),
        ];

        if ($text('city') !== '') {
            $input['city_id'] = $this->find('city', $text('city'));
            if ($input['city_id'] === null) {
                if (($this->options['add_cities'] ?? false) && mb_strlen($text('city')) <= 100) {
                    $input['new_city'] = $text('city');
                    $notes[] = __('messages.import_new_city', ['city' => $text('city')]);
                } else {
                    $errors['city'] = __('messages.import_unknown_city', ['value' => mb_strimwidth($text('city'), 0, 100, '…')]);
                }
            }
        }

        foreach (['mobile' => ['mobile', 'self'], 'whatsapp' => ['whatsapp', 'self'], 'landline' => ['landline', 'self'], 'email' => ['email', 'self'], 'guardian_mobile' => ['mobile', 'guardian']] as $field => [$type, $owner]) {
            foreach ($this->split($text($field)) as $value) {
                if ($type !== 'email' && preg_match('/^\d(\.\d+)?E\+?\d+$/i', $value)) {
                    $errors[$field] = __('messages.import_damaged_number', ['value' => $value]);
                } elseif (Normalize::contact($type, $value) === null) {
                    $errors[$field] = __($type === 'email' ? 'messages.import_bad_email' : 'messages.import_bad_phone', ['value' => $value]);
                } else {
                    $input['contacts'][] = ['type' => $type, 'value' => $value, 'belongs_to' => $owner];
                }
            }
        }
        if ($text('guardian_name') !== '') {
            $input['guardians'][] = ['guardian_name' => $text('guardian_name'), 'relation' => $text('guardian_relation') ?: __('messages.import_guardian')];
        }

        foreach ($this->customTypes as $id => $type) {
            $input['custom'][$id] = match ($type) {
                'date' => $date("custom_$id"),
                'boolean' => $try("custom_$id", $this->yesNo(...)),
                default => $text("custom_$id") ?: null,
            };
        }

        $place = $this->place($text, $errors);
        $input += $place;
        $input += match ($this->options['kind']) {
            'student' => [
                'record' => 'student', 'registration_no' => $text('registration_no') ?: null, 'admitted_on' => $date('admitted_on'),
                'admission_year' => $text('admission_year') ?: null, 'academic_session_id' => $this->defaults['academic_session_id'] ?? null,
                'starts_on' => $date('starts_on') ?? $this->defaults['starts_on'] ?? null,
                'status' => $this->defaults['status'] ?? 'active', 'ended_on' => $date('ended_on') ?? $this->defaults['ended_on'] ?? null,
            ],
            'graduate' => [
                'record' => 'graduation', ...$this->years($try('graduation_year', $this->year(...)) ?? $this->defaults['graduation_year'] ?? null),
                'certificate_no' => $text('certificate_no') ?: null, 'occupation' => $text('occupation') ?: null, 'organisation' => $text('organisation') ?: null,
                'country' => $try('country', fn ($v) => Alumni::countries()[$this->find('country', $v) ?? -1] ?? null),
            ],
            'associated' => [
                'record' => 'association', 'association_type' => $text('association_type') ?: $this->defaults['association_type'] ?? null,
                'starts_on' => $date('starts_on') ?? $this->defaults['starts_on'] ?? null, 'ended_on' => $date('ended_on') ?? $this->defaults['ended_on'] ?? null,
            ],
            default => [
                'record' => 'employment', 'kind' => $this->options['kind'], 'designation' => $text('designation') ?: $this->defaults['designation'] ?? null,
                'joined_on' => $date('joined_on') ?? $this->defaults['starts_on'] ?? null, 'ended_on' => $date('ended_on') ?? $this->defaults['ended_on'] ?? null,
            ],
        };

        $errors += $this->rules(fn () => PersonWriter::validate($input, null));
        $errors += $this->rules(fn () => $this->attach($input));
        if ($input['record'] === 'student') {
            $closed = in_array($input['status'], ['graduated', 'left']);
            if ($closed && ! $input['ended_on']) {
                $errors['ended_on'] ??= __('messages.import_needs_end');
            } elseif ($input['ended_on'] && ($input['ended_on'] < $input['starts_on'] || $input['ended_on'] > date('Y-m-d'))) {
                $errors['ended_on'] ??= __('messages.import_end_order');
            } elseif ($input['ended_on'] && ! $closed) {
                $errors['ended_on'] ??= __('messages.import_end_but_current');
            }
        }

        return ['input' => $input, 'errors' => $errors, 'notes' => $notes];
    }

    /** The step that adds the student, service or connection record, using the form's own rules. */
    public function attach(array $input): Closure
    {
        return app(match ($input['record']) {
            'student' => StudentController::class, 'employment' => EmploymentController::class, 'association' => AssociationController::class,
            'graduation' => GraduationController::class,
        })->prepare($input, $this->scope);
    }

    /** @return array<string, ?int> */
    private function place(Closure $text, array &$errors): array
    {
        $ids = [];
        foreach (['department' => fn () => 'department', 'branch' => fn () => 'branch', 'course' => fn () => "course-{$ids['department']}", 'class' => fn () => "class-{$ids['course']}-{$ids['branch']}"] as $field => $list) {
            $column = $field.'_id';
            if ($text($field) === '') {
                $ids[$field] = $this->defaults[$column] ?? null;

                continue;
            }
            $ids[$field] = $this->find($list(), $text($field));
            if ($ids[$field] === null) {
                $errors[$column] = __("messages.import_unknown_$field", ['value' => $text($field)]);
            }
        }

        return ['department_id' => $ids['department'], 'branch_id' => $ids['branch'], 'course_id' => $ids['course'], 'class_id' => $ids['class']];
    }

    /** @return array<string, string> */
    private function rules(Closure $check): array
    {
        try {
            $check();

            return [];
        } catch (ValidationException $e) {
            return array_map(fn ($messages) => $messages[0], $e->errors());
        }
    }

    private function remember(string $list, int $id, array $names): void
    {
        foreach (array_unique(array_filter(array_map(Normalize::name(...), $names))) as $name) {
            $this->names[$list][$name][] = $id;
        }
    }

    /** Only an exact name counts, and only when a single entry has it. */
    private function find(string $list, string $name): ?int
    {
        $ids = $this->names[$list][Normalize::name($name)] ?? [];

        return count($ids) === 1 ? $ids[0] : null;
    }

    public function cityAdded(int $id, string $name): void
    {
        $this->remember('city', $id, [$name]);
    }

    public function cityId(string $name): ?int
    {
        return $this->find('city', $name);
    }

    /** @return list<string> */
    private function split(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~[,،;؛/|\n]+~u', $text)), fn ($v) => $v !== ''));
    }

    private function gender(string $text): ?string
    {
        return match (Normalize::name($text)) {
            'm', 'male', 'boy', Normalize::name('مرد'), Normalize::name('لڑکا'), Normalize::name('مذکر'), Normalize::name('طالب') => 'male',
            'f', 'female', 'girl', Normalize::name('عورت'), Normalize::name('خاتون'), Normalize::name('لڑکی'), Normalize::name('مؤنث'), Normalize::name('طالبہ') => 'female',
            default => null,
        };
    }

    private function yesNo(string $text): ?string
    {
        return match (Normalize::name($text)) {
            '1', 'yes', 'y', 'true', Normalize::name('ہاں'), Normalize::name('جی ہاں') => '1',
            '0', 'no', 'n', 'false', Normalize::name('نہیں') => '0',
            default => null,
        };
    }

    /** "1445", "۱۴۴۵ھ" and "2019" are all understood. */
    private function year(string $text): ?int
    {
        return preg_match('/^(\d{4})\D{0,4}$/u', $this->digits($text), $m) ? (int) $m[1] : null;
    }

    private function years(int|string|null $year): array
    {
        return ['graduation_year' => $year >= 1700 ? (int) $year : null, 'hijri_year' => $year && $year < 1700 ? (int) $year : null];
    }

    private function digits(string $text): string
    {
        return strtr($text, array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), [...range(0, 9), ...range(0, 9)]));
    }

    /** Four-digit years only. The order of day and month is chosen for the whole file. */
    private function date(string $text): ?string
    {
        $text = $this->digits($text);
        if (preg_match('/^\d{5}$/', $text) && $text > 10000 && $text < 60000) {
            // A date whose cell lost its date format: Excel's count of days.
            return (new DateTimeImmutable('1899-12-30'))->modify("+$text days")->format('Y-m-d');
        }
        if (preg_match('~^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$~', $text, $m)) {
            [$year, $month, $day] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('~^(\d{1,2})[-/. ](\d{1,2})[-/. ](\d{4})$~', $text, $m)) {
            [$year, $month, $day] = ($this->options['date_order'] ?? 'dmy') === 'mdy' ? [$m[3], $m[1], $m[2]] : [$m[3], $m[2], $m[1]];
        } elseif (preg_match('~^(\d{1,2})[- ]([a-z]{3,9})[-, ]+(\d{4})$~i', $text, $m) && ($time = strtotime("$m[1] $m[2] $m[3]"))) {
            [$year, $month, $day] = [$m[3], date('n', $time), $m[1]];
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
