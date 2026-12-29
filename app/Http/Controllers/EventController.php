<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Person;
use App\Models\User;
use App\Support\AccessScope;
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

/**
 * Events are visible to everyone who may view events; they can be changed only by someone whose departments
 * and branches cover them. Participants follow the same limit as people everywhere else.
 */
class EventController extends Controller
{
    public function index(Request $request): Response
    {
        $past = $request->query('when') === 'past';
        $scope = AccessScope::for($request->user());

        return Inertia::render('Events/Index', [
            'events' => Event::with('department', 'branch')->withCount('registrations')
                ->whereRaw('COALESCE(ends_at, starts_at) '.($past ? '<' : '>=').' ?', [now()->startOfDay()])
                ->orderBy('starts_at', $past ? 'desc' : 'asc')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (Event $e) => [...$this->present($e), 'registered' => $e->registrations_count]),
            'past' => $past,
            'options' => Placement::options($scope),
            'unrestricted' => $scope->allows(null, null),
            'audiences' => array_keys(Event::AUDIENCES),
        ]);
    }

    public function show(Request $request, int $event): Response
    {
        $event = Event::with('department', 'branch')->findOrFail($event);
        $user = $request->user();
        $scope = AccessScope::for($user);
        $manageable = $this->manageable($user, $event);
        $request->validate(['find' => ['nullable', 'string', 'max:100'], 'department' => ['nullable', 'integer'], 'graduation_year' => ['nullable', 'integer']]);
        $people = $user->can(Permissions::PEOPLE_VIEW);
        // Archived people stay in the history of past events, but only for those who may see them.
        $visible = $scope->people(Person::query()->withTrashed());

        return Inertia::render('Events/Show', [
            'event' => $this->present($event),
            'counts' => [
                'registered' => $event->registrations()->count(),
                'present' => $event->registrations()->where('attendance', 'present')->count(),
                'absent' => $event->registrations()->where('attendance', 'absent')->count(),
            ],
            'participants' => $people ? $event->registrations()->whereIn('person_id', (clone $visible)->select('people.id'))
                ->join('people', 'people.id', '=', 'person_id')->orderBy('people.full_name')->orderBy('event_registrations.id')
                ->select('event_registrations.*')->with('person.contacts')->paginate(50)->withQueryString()
                ->through(fn (EventRegistration $r) => [
                    'id' => $r->id, 'attendance' => $r->attendance, 'archived' => $r->person->trashed(), ...$this->name($r->person),
                ]) : null,
            'found' => $people && $manageable && $request->boolean('adding') ? $this->candidates($request, $event, $scope) : null,
            'search' => (object) $request->only('find', 'department', 'graduation_year'),
            'manageable' => $manageable,
            'started' => $this->started($event),
            'options' => Placement::options($scope),
            'unrestricted' => $scope->allows(null, null),
            'audiences' => array_keys(Event::AUDIENCES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = DB::transaction(function () use ($request) {
            $event = Event::create([...$this->validated($request, null), 'created_by' => $request->user()->id]);
            AuditLog::record('event.created', $event, null, $this->snapshot($event->refresh()));

            return $event;
        });

        return redirect()->route('events.show', $event->id)->with('success', 'saved');
    }

    public function update(Request $request, int $event): RedirectResponse
    {
        $this->own($request, $event);
        DB::transaction(function () use ($request, $event) {
            $event = Event::lockForUpdate()->findOrFail($event);
            $data = $this->validated($request, $event);
            $old = $this->snapshot($event);
            $event->update($data);
            $new = $this->snapshot($event->refresh());
            if ($old !== $new) {
                AuditLog::record('event.updated', $event, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    public function register(Request $request, int $event): RedirectResponse
    {
        $this->own($request, $event);
        $ids = $request->validate(['people' => ['required', 'array', 'max:100'], 'people.*' => ['integer', 'distinct']])['people'];

        DB::transaction(function () use ($request, $event, $ids) {
            // Locked, so two people registering at once cannot exceed the number of places.
            $event = Event::lockForUpdate()->findOrFail($event);
            $this->ensure($event->status === 'planned', 'event_cancelled');
            $allowed = PersonSearch::query(AccessScope::for($request->user()), Event::AUDIENCES[$event->audience])->whereIn('people.id', $ids)->pluck('people.id');
            $this->ensure($allowed->count() === count($ids), 'not_in_audience');
            $new = $allowed->diff($event->registrations()->pluck('person_id'))->values();
            $this->ensure(! $event->capacity || $event->registrations()->count() + $new->count() <= $event->capacity, 'event_full');
            foreach ($new as $id) {
                EventRegistration::create(['event_id' => $event->id, 'person_id' => $id, 'registered_by' => $request->user()->id]);
            }
            if ($new->isNotEmpty()) {
                AuditLog::record('event.registered', $event, null, ['people' => $new->all()]);
            }
        });

        return back()->with('success', 'saved');
    }

    public function attendance(Request $request, int $event, int $registration): RedirectResponse
    {
        $event = $this->own($request, $event);
        $value = $request->validate(['attendance' => ['required', Rule::in(['unknown', 'present', 'absent'])]])['attendance'];
        $this->ensure($event->status === 'planned', 'event_cancelled');
        $this->ensure($this->started($event), 'event_not_started');
        DB::transaction(function () use ($request, $event, $registration, $value) {
            $row = $this->registration($request, $event, $registration);
            if ($row->attendance !== $value) {
                AuditLog::record('event.attendance', $event, ['person_id' => $row->person_id, 'attendance' => $row->attendance], ['person_id' => $row->person_id, 'attendance' => $value]);
                $row->update(['attendance' => $value, 'marked_by' => $request->user()->id]);
            }
        });

        return back();
    }

    public function unregister(Request $request, int $event, int $registration): RedirectResponse
    {
        $event = $this->own($request, $event);
        DB::transaction(function () use ($request, $event, $registration) {
            $row = $this->registration($request, $event, $registration);
            // Attendance is history. Clear it first if it was a mistake.
            $this->ensure($row->attendance === 'unknown', 'attendance_marked');
            AuditLog::record('event.unregistered', $event, ['person_id' => $row->person_id]);
            $row->delete();
        });

        return back()->with('success', 'saved');
    }

    private function candidates(Request $request, Event $event, AccessScope $scope): object
    {
        $filters = ['search' => $request->query('find'), 'department' => $request->query('department'), 'graduation_year' => $request->query('graduation_year')];

        return PersonSearch::query($scope, [...array_filter($filters, filled(...)), ...Event::AUDIENCES[$event->audience]])
            ->whereNotIn('people.id', EventRegistration::where('event_id', $event->id)->select('person_id'))
            ->with('contacts')->orderBy('full_name')->orderBy('id')->paginate(25, ['*'], 'found')->withQueryString()
            ->through(fn (Person $p) => $this->name($p));
    }

    private function name(Person $p): array
    {
        return ['person_id' => $p->id, ...$p->only('full_name', 'father_name'), 'phone' => $p->contacts->first(fn ($c) => $c->type !== 'email')?->value_normalized];
    }

    private function registration(Request $request, Event $event, int $id): EventRegistration
    {
        return EventRegistration::where('event_id', $event->id)
            ->whereIn('person_id', AccessScope::for($request->user())->people(Person::query()->withTrashed())->select('people.id'))
            ->lockForUpdate()->findOrFail($id);
    }

    private function own(Request $request, int $id): Event
    {
        $event = Event::findOrFail($id);
        abort_unless($this->manageable($request->user(), $event), 403);

        return $event;
    }

    private function manageable(User $user, Event $event): bool
    {
        return $user->can(Permissions::EVENTS_MANAGE) && AccessScope::for($user)->allows($event->department_id, $event->branch_id);
    }

    /** Attendance can be marked from the day of the event. */
    private function started(Event $event): bool
    {
        return $event->starts_at->copy()->startOfDay()->lte(now());
    }

    private function validated(Request $request, ?Event $event): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:1950-01-01'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'audience' => ['required', Rule::in(array_keys(Event::AUDIENCES))],
            'capacity' => ['nullable', 'integer', 'between:1,100000', 'min:'.max(1, $event?->registrations()->count() ?? 0)],
            'status' => ['required', Rule::in(['planned', 'cancelled'])],
        ]);
        $data = array_replace(array_fill_keys(['description', 'ends_at', 'location', 'department_id', 'branch_id', 'capacity'], null), $data);
        $id = fn ($v) => $v ? (int) $v : null;
        if (! AccessScope::for($request->user())->allows($id($data['department_id']), $id($data['branch_id']))) {
            throw ValidationException::withMessages(['department_id' => __('messages.event_scope')]);
        }

        return $data;
    }

    private function present(Event $e): array
    {
        return [
            ...$e->only('id', 'title', 'description', 'location', 'department_id', 'branch_id', 'department', 'branch', 'audience', 'capacity', 'status'),
            // Local time without a zone, so every browser shows the time on the invitation.
            'starts_at' => $e->starts_at->format('Y-m-d\TH:i'), 'ends_at' => $e->ends_at?->format('Y-m-d\TH:i'),
        ];
    }

    private function snapshot(Event $e): array
    {
        return array_diff_key($this->present($e), array_flip(['id', 'department', 'branch']));
    }

    private function ensure(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['people' => __("messages.$message")]);
        }
    }
}
