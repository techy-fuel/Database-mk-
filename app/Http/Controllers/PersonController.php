<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\CommunicationConsent;
use App\Models\CustomField;
use App\Models\DuplicateCandidate;
use App\Models\EmploymentRecord;
use App\Models\Graduation;
use App\Models\Person;
use App\Models\PersonAssociation;
use App\Models\PersonMerge;
use App\Models\SavedFilter;
use App\Models\StudentRecord;
use App\Models\Suppression;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\DuplicateFinder;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Reach;
use App\Support\Permissions;
use App\Support\PersonSearch;
use App\Support\PersonWriter;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    use FindsPeople;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = array_filter($request->validate([...PersonSearch::rules(), 'archived' => ['nullable', 'boolean']]), filled(...));
        $archived = ($filters['archived'] ?? false) && $user->can(Permissions::PEOPLE_ARCHIVE);
        $scope = AccessScope::for($user);

        $people = PersonSearch::query($scope, $filters)
            ->when($archived, fn ($q) => $q->onlyTrashed()->whereNull('merged_into_id'))
            ->with(['contacts', 'city', 'studentRecords.enrollments', 'employmentRecords', 'associations', 'graduations'])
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

    public function show(Request $request, int $person): Response|RedirectResponse
    {
        $user = $request->user();
        $scope = AccessScope::for($user);
        $person = $this->person($request, $person);
        if ($person->merged_into_id) {
            return redirect()->route('people.show', $person->merged_into_id);
        }
        $person->load([
            'contacts', 'guardianships', 'city', 'customFieldValues', 'studentRecords.enrollments', 'employmentRecords', 'associations', 'graduations', 'alumniRecord',
        ]);
        $manageable = ! $person->trashed() && $user->can(Permissions::PEOPLE_MANAGE)
            && $scope->people(Person::query(), true)->whereKey($person->id)->exists();
        $private = $user->can(Permissions::EMPLOYMENT_PRIVATE);
        $inScope = fn ($record) => $scope->allows($record->department_id, $record->branch_id);

        // Records from departments outside the user's scope are left out, not greyed out.
        $students = $person->studentRecords->map(fn (StudentRecord $s) => [
            ...$s->only('id', 'registration_no', 'admission_year'),
            'status' => $status = $s->statusFor($scope),
            'leaving_reason' => $status === 'moved' ? null : $s->leaving_reason,
            'admitted_on' => $s->admitted_on?->toDateString(),
            'left_on' => $status === 'moved' ? null : $s->left_on?->toDateString(),
            'manageable' => $manageable && $s->enrollments->first() && $inScope($s->enrollments->first()),
            'enrollments' => $s->enrollments->filter($inScope)->values(),
        ])->filter(fn ($s) => $s['enrollments']->isNotEmpty())->values();
        $jobs = $person->employmentRecords->filter($inScope)->values();
        if ($private) {
            $jobs->load('private');
        }

        $graduations = $person->graduations->filter($inScope)->values();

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
            'graduations' => $graduations,
            'alumni' => $graduations->isEmpty() ? null : [
                'profile' => (object) ($person->alumniRecord?->only('occupation', 'organisation', 'country') ?? []),
                'engagements' => $person->engagements()->with('recorder')->get()->map(fn ($e) => [
                    ...$e->only('id', 'type', 'note'), 'occurred_on' => $e->occurred_on->toDateString(), 'by' => $e->recorder?->name,
                ]),
            ],
            'messaging' => $this->messaging($person),
            'events' => $user->can(Permissions::EVENTS_VIEW)
                ? $person->eventRegistrations()->with('event')->get()->sortByDesc('event.starts_at')->map(fn ($r) => [
                    'id' => $r->event_id, 'title' => $r->event->title, 'status' => $r->event->status, 'attendance' => $r->attendance, 'starts_at' => $r->event->starts_at->format('Y-m-d\TH:i'),
                ])->values() : [],
            'countries' => $graduations->isNotEmpty() && $manageable ? Alumni::countries() : [],
            'cities' => $graduations->isNotEmpty() && $manageable ? City::where('is_active', true)->orWhere('id', $person->city_id)->orderBy('name_en')->get() : [],
            'fields' => CustomField::orderBy('id')->get(),
            'options' => Placement::options($scope),
            'manageable' => $manageable,
            'merges' => $manageable && $user->can(Permissions::PEOPLE_MERGE)
                ? PersonMerge::undoableBy($user)->where('kept_person_id', $person->id)->whereNull('undone_at')->with('merged')->latest('id')->get()
                    ->map(fn (PersonMerge $m) => ['id' => $m->id, 'name' => $m->merged->full_name, 'number' => $m->merged_person_id, 'at' => $m->created_at])
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = PersonWriter::validate($request->all(), null);
        $scope = AccessScope::for($request->user());
        $first = $request->validate(['record' => ['required', Rule::in(['student', 'employment', 'association', 'graduation'])]])['record'];
        // Every person starts with one record; without it no department could see them.
        $attach = match ($first) {
            'student' => app(StudentController::class)->prepare($request->all(), $scope),
            'employment' => app(EmploymentController::class)->prepare($request->all(), $scope),
            'association' => app(AssociationController::class)->prepare($request->all(), $scope),
            'graduation' => app(GraduationController::class)->prepare($request->all(), $scope),
        };

        $matches = array_filter(DuplicateFinder::match(DuplicateFinder::keys([...$data, 'registration_no' => null])), fn ($m) => $m['reason'] !== 'family');
        $visible = $scope->people(Person::query())->whereIn('id', array_column($matches, 'person_id'))->get(['id', 'full_name', 'father_name']);
        if ($visible->isNotEmpty() && ! $request->boolean('different_person')) {
            throw ValidationException::withMessages(['duplicate' => __('messages.similar_person', [
                'people' => $visible->map(fn ($p) => $p->full_name.($p->father_name ? " ($p->father_name)" : '')." #$p->id")->join(', '),
            ])]);
        }

        $person = DB::transaction(function () use ($request, $data, $attach, $matches) {
            $person = PersonWriter::save($request->user(), new Person, $data);
            AuditLog::record('person.created', $person, null, PersonWriter::snapshot($person));
            $attach($person);
            // Also covers people this user may not see: nothing is revealed, an administrator compares them.
            foreach ($matches as $match) {
                DuplicateCandidate::suggest($person->id, $match['person_id'], $match['reason']);
            }

            return $person;
        });

        return redirect()->route('people.show', $person->id)->with('success', 'saved');
    }

    public function update(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $data = PersonWriter::validate($request->all(), $person);

        DB::transaction(function () use ($request, $person, $data) {
            $old = PersonWriter::snapshot($person);
            PersonWriter::save($request->user(), $person, $data);
            $new = PersonWriter::snapshot($person->refresh());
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
        // As for archiving: a department the student has left cannot bring them back.
        $person = AccessScope::for($request->user())->people(Person::withTrashed(), true)->findOrFail($person);
        abort_if($person->merged_into_id !== null, 404);
        $person->restore();
        AuditLog::record('person.restored', $person);

        return back()->with('success', 'saved');
    }

    /** What the person agreed to for each number and address, and the messages they were sent. */
    private function messaging(Person $person): array
    {
        $rows = $person->consents()->with('recorder')->get();
        $known = $rows->where('status', '!=', 'unknown')->values();

        return [
            'contacts' => $person->contacts->filter(fn ($c) => $c->is_valid && Channels::of($c->type))->map(function ($c) use ($known) {
                $channel = Channels::of($c->type);
                $mine = $known->where('channel', $channel)->values();

                return [
                    'id' => $c->id, 'channel' => $channel, 'address' => $c->value_normalized,
                    'blocked' => Suppression::where(['channel' => $channel, 'value_normalized' => $c->value_normalized])->exists(),
                    ...collect(CommunicationConsent::PURPOSES)->mapWithKeys(fn ($p) => [$p => Reach::latest($mine, $p, $c->value_normalized)?->status])->all(),
                ];
            })->values(),
            'history' => $known->map(fn ($r) => [
                ...$r->only('id', 'channel', 'purpose', 'status', 'source', 'given_by'), 'address' => $r->value_normalized, 'by' => $r->recorder?->name,
                'on' => ($r->withdrawn_at ?? $r->consented_at)?->toDateString(),
            ]),
            'messages' => $person->messages()->where('status', '!=', 'skipped')->with('campaign.template')->limit(20)->get()->map(fn ($m) => [
                'id' => $m->id, 'campaign' => $m->campaign->name, 'channel' => $m->campaign->template->channel, 'status' => $m->status, 'on' => $m->created_at->toDateString(),
            ]),
            'minor' => Reach::minor($person, Reach::currentStudents(collect([$person->id]))->isNotEmpty()),
            'age' => config('messaging.consent_age'),
        ];
    }

    private function row(Person $p, AccessScope $scope): array
    {
        return [
            ...$p->only('id', 'full_name', 'full_name_latin', 'father_name'),
            'phone' => $p->contacts->first(fn ($c) => $c->type !== 'email')?->value_normalized,
            'city' => $p->city,
            'records' => self::records($p, $scope),
        ];
    }

    /** One short line per record the user may see. */
    public static function records(Person $p, AccessScope $scope): Collection
    {
        $inScope = fn ($r) => $scope->allows($r->department_id, $r->branch_id);
        $place = fn (string $kind, string $status, $r, ?string $title = null) => [
            'kind' => $kind, 'status' => $status, 'title' => $title, 'department_id' => $r->department_id, 'branch_id' => $r->branch_id,
        ];

        return collect()
            ->concat($p->studentRecords->map(fn ($s) => [$s, $s->enrollments->first($inScope)])->filter(fn ($x) => $x[1])
                ->map(fn ($x) => $place('student', $x[0]->statusFor($scope), $x[1], $x[0]->registration_no)))
            ->concat($p->employmentRecords->filter($inScope)->map(fn (EmploymentRecord $r) => $place($r->kind, $r->ended_on ? 'left' : 'active', $r, $r->designation)))
            ->concat($p->associations->filter($inScope)->map(fn (PersonAssociation $r) => $place('associated', $r->ended_on ? 'left' : 'active', $r, $r->association_type)))
            ->concat($p->graduations->whereNull('student_record_id')->filter($inScope)->map(fn (Graduation $r) => $place('graduate', 'graduated', $r, $r->yearLabel())))
            ->values();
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
}
