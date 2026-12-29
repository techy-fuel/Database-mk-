<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\CustomField;
use App\Models\EmploymentRecord;
use App\Models\Person;
use App\Models\PersonAssociation;
use App\Models\SavedFilter;
use App\Models\StudentRecord;
use App\Support\AccessScope;
use App\Support\Normalize;
use App\Support\Permissions;
use App\Support\PersonSearch;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    use FindsPeople;

    public const CONTACT_TYPES = ['mobile', 'whatsapp', 'landline', 'email'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = array_filter($request->validate([...PersonSearch::rules(), 'archived' => ['nullable', 'boolean']]), filled(...));
        $archived = ($filters['archived'] ?? false) && $user->can(Permissions::PEOPLE_ARCHIVE);
        $scope = AccessScope::for($user);

        $people = PersonSearch::query($scope, $filters)
            ->when($archived, fn ($q) => $q->onlyTrashed())
            ->with(['contacts', 'city', 'studentRecords.enrollments', 'employmentRecords', 'associations'])
            ->orderBy($filters['sort'] ?? 'full_name', $filters['direction'] ?? 'asc')->orderBy('id')
            ->paginate(25)->withQueryString()
            ->through(fn (Person $p) => $this->row($p, $scope));

        return Inertia::render('People/Index', [
            'people' => $people,
            'filters' => (object) $filters,
            'options' => [...Placement::options($scope), 'cities' => City::orderBy('name_en')->get()],
            'saved' => SavedFilter::where('user_id', $user->id)->orderBy('name')->get(['id', 'name', 'filters']),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, int $person): Response
    {
        return $this->form($request, $this->person($request, $person, true));
    }

    public function show(Request $request, int $person): Response
    {
        $user = $request->user();
        $scope = AccessScope::for($user);
        $person = $this->person($request, $person)->load([
            'contacts', 'guardianships', 'city', 'customFieldValues', 'studentRecords.enrollments', 'employmentRecords', 'associations',
        ]);
        $manageable = ! $person->trashed() && $user->can(Permissions::PEOPLE_MANAGE)
            && $scope->people(Person::query(), true)->whereKey($person->id)->exists();
        $private = $user->can(Permissions::EMPLOYMENT_PRIVATE);
        $inScope = fn ($record) => $scope->allows($record->department_id, $record->branch_id);

        // Records from departments outside the user's scope are left out, not greyed out.
        $students = $person->studentRecords->map(fn (StudentRecord $s) => [
            ...$s->only('id', 'registration_no', 'admission_year', 'status', 'leaving_reason'),
            'admitted_on' => $s->admitted_on?->toDateString(),
            'left_on' => $s->left_on?->toDateString(),
            'manageable' => $manageable && $s->enrollments->first() && $inScope($s->enrollments->first()),
            'enrollments' => $s->enrollments->filter($inScope)->values(),
        ])->filter(fn ($s) => $s['enrollments']->isNotEmpty())->values();
        $jobs = $person->employmentRecords->filter($inScope)->values();
        if ($private) {
            $jobs->load('private');
        }

        return Inertia::render('People/Show', [
            'person' => [
                ...$person->only('id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'area', 'address', 'notes'),
                'date_of_birth' => $person->date_of_birth?->toDateString(),
                'city' => $person->city,
                'has_photo' => $person->photo_path !== null,
                'archived' => $person->trashed(),
                'contacts' => $person->contacts,
                'guardians' => $person->guardianships,
                'custom' => $person->customFieldValues->pluck('value', 'custom_field_id'),
            ],
            'students' => $students,
            'jobs' => $jobs,
            'associations' => $person->associations->filter($inScope)->values(),
            'fields' => CustomField::orderBy('id')->get(),
            'options' => Placement::options($scope),
            'manageable' => $manageable,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->details($request, null);
        $scope = AccessScope::for($request->user());
        $first = $request->validate(['record' => ['required', Rule::in(['student', 'employment', 'association'])]])['record'];
        // Every person starts with one record; without it no department could see them.
        $attach = match ($first) {
            'student' => app(StudentController::class)->prepare($request, $scope),
            'employment' => app(EmploymentController::class)->prepare($request, $scope),
            'association' => app(AssociationController::class)->prepare($request, $scope),
        };

        $person = DB::transaction(function () use ($request, $data, $attach) {
            $person = $this->save($request, new Person, $data);
            AuditLog::record('person.created', $person, null, $this->snapshot($person));
            $attach($person);

            return $person;
        });

        return redirect()->route('people.show', $person->id)->with('success', 'saved');
    }

    public function update(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $data = $this->details($request, $person);

        DB::transaction(function () use ($request, $person, $data) {
            $old = $this->snapshot($person);
            $this->save($request, $person, $data);
            $new = $this->snapshot($person->refresh());
            if ($old !== $new) {
                AuditLog::record('person.updated', $person, $old, $new);
            }
        });

        return redirect()->route('people.show', $person->id)->with('success', 'saved');
    }

    /** Hides the person from lists. Nothing is deleted. */
    public function archive(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $person->delete();
        AuditLog::record('person.archived', $person);

        return redirect()->route('people.index')->with('success', 'archived');
    }

    public function restore(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person);
        $person->restore();
        AuditLog::record('person.restored', $person);

        return back()->with('success', 'saved');
    }

    private function row(Person $p, AccessScope $scope): array
    {
        $inScope = fn ($r) => $scope->allows($r->department_id, $r->branch_id);
        $place = fn (string $kind, string $status, $r, ?string $title = null) => [
            'kind' => $kind, 'status' => $status, 'title' => $title, 'department_id' => $r->department_id, 'branch_id' => $r->branch_id,
        ];

        return [
            ...$p->only('id', 'full_name', 'full_name_latin', 'father_name'),
            'phone' => $p->contacts->first(fn ($c) => $c->type !== 'email')?->value_normalized,
            'city' => $p->city,
            'records' => collect()
                ->concat($p->studentRecords->map(fn ($s) => [$s, $s->enrollments->first($inScope)])->filter(fn ($x) => $x[1])
                    ->map(fn ($x) => $place('student', $x[0]->status, $x[1], $x[0]->registration_no)))
                ->concat($p->employmentRecords->filter($inScope)->map(fn (EmploymentRecord $r) => $place($r->kind, $r->ended_on ? 'left' : 'active', $r, $r->designation)))
                ->concat($p->associations->filter($inScope)->map(fn (PersonAssociation $r) => $place('associated', $r->ended_on ? 'left' : 'active', $r, $r->association_type)))
                ->values(),
        ];
    }

    private function form(Request $request, ?Person $person): Response
    {
        $person?->load('contacts', 'guardianships', 'customFieldValues');

        return Inertia::render('People/Form', [
            'person' => $person ? [
                ...$person->only('id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'city_id', 'area', 'address', 'notes'),
                'date_of_birth' => $person->date_of_birth?->toDateString(),
                'contacts' => $person->contacts->map(fn ($c) => ['type' => $c->type, 'value' => $c->value_raw, 'belongs_to' => $c->belongs_to]),
                'guardians' => $person->guardianships->map->only('guardian_name', 'relation'),
                'custom' => $person->customFieldValues->pluck('value', 'custom_field_id'),
            ] : null,
            'cities' => City::where('is_active', true)->orWhere('id', $person?->city_id)->orderBy('name_en')->get(),
            'fields' => CustomField::where('is_active', true)->orderBy('id')->get(),
            'options' => $person ? null : Placement::options(AccessScope::for($request->user())),
        ]);
    }

    private function details(Request $request, ?Person $person): array
    {
        $fields = CustomField::where('is_active', true)->get();
        $customRules = $fields->mapWithKeys(fn (CustomField $f) => ["custom.{$f->id}" => [
            $f->is_required ? 'required' : 'nullable',
            ...match ($f->data_type) {
                'number' => ['numeric'], 'date' => ['date_format:Y-m-d'], 'boolean' => [Rule::in(['0', '1'])], default => ['string', 'max:1000'],
            },
        ]])->all();

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (Normalize::name($value) === '') {
                    $fail(__('messages.name_letters'));
                }
            }],
            'full_name_latin' => ['nullable', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'area' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'contacts' => ['present', 'array', 'max:15'],
            'contacts.*.type' => ['required', Rule::in(self::CONTACT_TYPES)],
            'contacts.*.value' => ['required', 'string', 'max:255'],
            'contacts.*.belongs_to' => ['required', Rule::in(['self', 'guardian', 'other'])],
            'guardians' => ['present', 'array', 'max:5'],
            'guardians.*.guardian_name' => ['required', 'string', 'max:255'],
            'guardians.*.relation' => ['required', 'string', 'max:60'],
            'custom' => ['nullable', 'array'],
            ...$customRules,
        ], [], $fields->mapWithKeys(fn ($f) => ["custom.{$f->id}" => $f->name_en ?? $f->name_ur])->all());

        $errors = [];
        foreach ($data['contacts'] as $i => $contact) {
            $normalized = Normalize::contact($contact['type'], $contact['value']);
            // A number saved earlier, for example by an import, may stay even if it is not valid.
            $known = ! $normalized && $person?->contacts()->where(['type' => $contact['type'], 'value_raw' => $contact['value']])->exists();
            if (! $normalized && ! $known) {
                $errors["contacts.$i.value"] = __($contact['type'] === 'email' ? 'messages.bad_email' : 'messages.bad_phone');
            }
            $data['contacts'][$i]['normalized'] = $normalized ?? trim($contact['value']);
            $data['contacts'][$i]['is_valid'] = $normalized !== null;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    private function save(Request $request, Person $person, array $data): Person
    {
        $person->fill(collect($data)->only('full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'city_id', 'area', 'address', 'notes')->all());
        if (! $person->exists) {
            $person->created_by = $request->user()->id;
        }
        $person->updated_by = $request->user()->id;
        $person->save();

        $keep = [];
        foreach ($data['contacts'] as $i => $c) {
            $keep[] = $person->contacts()->updateOrCreate(
                ['type' => $c['type'], 'value_normalized' => $c['normalized'], 'belongs_to' => $c['belongs_to']],
                ['value_raw' => trim($c['value']), 'is_valid' => $c['is_valid'], 'is_primary' => $i === 0],
            )->id;
        }
        $person->contacts()->whereNotIn('id', $keep)->delete();

        $guardians = array_map(fn ($g) => ['guardian_name' => $g['guardian_name'], 'relation' => $g['relation']], $data['guardians']);
        if ($person->guardianships()->get()->map->only('guardian_name', 'relation')->all() !== $guardians) {
            $person->guardianships()->delete();
            $person->guardianships()->createMany($guardians);
        }

        foreach (CustomField::where('is_active', true)->pluck('id') as $id) {
            $value = $data['custom'][$id] ?? null;
            filled($value)
                ? $person->customFieldValues()->updateOrCreate(['custom_field_id' => $id], ['value' => (string) $value])
                : $person->customFieldValues()->where('custom_field_id', $id)->delete();
        }

        return $person;
    }

    private function snapshot(Person $person): array
    {
        return [
            ...$person->only('full_name', 'full_name_latin', 'father_name', 'gender', 'city_id', 'area', 'address', 'notes'),
            'date_of_birth' => $person->date_of_birth?->toDateString(),
            'contacts' => $person->contacts()->get()->map(fn ($c) => "$c->type/$c->belongs_to: $c->value_raw")->all(),
            'guardians' => $person->guardianships()->get()->map(fn ($g) => "$g->guardian_name ($g->relation)")->all(),
            'custom' => $person->customFieldValues()->orderBy('custom_field_id')->pluck('value', 'custom_field_id')->all(),
        ];
    }
}
