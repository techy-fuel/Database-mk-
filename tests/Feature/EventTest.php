<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** All names are invented. */
class EventTest extends TestCase
{
    private function form(array $change = []): array
    {
        return ['title' => 'Test gathering', 'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'audience' => 'everyone', 'status' => 'planned', ...$change];
    }

    private function event(User $actor, array $change = []): Event
    {
        $this->actingAs($actor)->post('/events', $this->form($change))->assertSessionHasNoErrors();

        return Event::latest('id')->first();
    }

    private function people(User $actor): array
    {
        $graduate = ['record' => 'graduation', 'graduation_year' => 1995];

        return [
            $this->addPerson($actor),
            $this->addPerson($actor, ['full_name' => 'بلال', 'father_name' => 'یوسف', ...$graduate]),
            $this->addPerson($actor, ['full_name' => 'عمر', 'father_name' => 'خالد', ...$graduate, 'department_id' => $this->department('dars-e-nizami-qism-arabi')->id]),
        ];
    }

    private function attend(Event $event, Person $person, string $value)
    {
        $id = DB::table('event_registrations')->where(['event_id' => $event->id, 'person_id' => $person->id])->value('id');

        return $this->put("/events/$event->id/registrations/$id", ['attendance' => $value]);
    }

    public function test_create_change_and_cancel(): void
    {
        $event = $this->event($this->admin(), ['starts_at' => now()->addWeek()->format('Y-m-d').'T18:30']);
        $this->get('/events')->assertInertia(fn ($p) => $p->where('events.total', 1)->where('events.data.0.starts_at', fn ($v) => str_ends_with($v, 'T18:30')));
        $this->get('/events?when=past')->assertInertia(fn ($p) => $p->where('events.total', 0));
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->count('events', 1));
        $this->put("/events/$event->id", $this->form(['ends_at' => '2020-01-01T10:00']))->assertSessionHasErrors('ends_at');
        $this->put("/events/$event->id", $this->form(['status' => 'cancelled']))->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->count('events', 0));
        $person = $this->addPerson($this->admin());
        $this->post("/events/$event->id/registrations", ['people' => [$person->id]])->assertSessionHasErrors('people');
    }

    public function test_registration_respects_audience_and_places(): void
    {
        $admin = $this->admin();
        [$student, $first, $second] = $this->people($admin);
        $event = $this->event($admin, ['audience' => 'graduate', 'capacity' => 1]);
        $url = "/events/$event->id";

        $this->get("$url?adding=1")->assertInertia(fn ($p) => $p->where('found.total', 2));
        $this->get("$url?adding=1&graduation_year=1996")->assertInertia(fn ($p) => $p->where('found.total', 0));
        $this->post("$url/registrations", ['people' => [$student->id]])->assertSessionHasErrors('people');
        $this->post("$url/registrations", ['people' => [$first->id, $second->id]])->assertSessionHasErrors('people');
        $this->assertDatabaseCount('event_registrations', 0);
        $this->post("$url/registrations", ['people' => [$first->id]])->assertSessionHasNoErrors();
        $this->post("$url/registrations", ['people' => [$first->id]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('event_registrations', 1);
        $this->get("$url?adding=1")->assertInertia(fn ($p) => $p->where('found.total', 1));
        $this->get("/people/$first->id")->assertInertia(fn ($p) => $p->where('events.0.title', 'Test gathering'));

        $this->put($url, $this->form(['audience' => 'graduate', 'capacity' => 2]))->assertSessionHasNoErrors();
        $this->post("$url/registrations", ['people' => [$second->id]])->assertSessionHasNoErrors();
        $this->put($url, $this->form(['audience' => 'graduate', 'capacity' => 1]))->assertSessionHasErrors('capacity');
    }

    public function test_attendance_starts_on_the_day_and_protects_the_registration(): void
    {
        $admin = $this->admin();
        [$person] = $this->people($admin);
        $event = $this->event($admin);
        $this->post("/events/$event->id/registrations", ['people' => [$person->id]]);
        $this->attend($event, $person, 'present')->assertSessionHasErrors('people');

        $event->update(['starts_at' => now()->endOfDay()]);
        $this->attend($event, $person, 'present')->assertSessionHasNoErrors();
        $this->get("/events/$event->id")->assertInertia(fn ($p) => $p->where('counts.present', 1)->where('started', true));
        $id = DB::table('event_registrations')->value('id');
        $this->delete("/events/$event->id/registrations/$id")->assertSessionHasErrors('people');
        $this->attend($event, $person, 'unknown');
        $this->delete("/events/$event->id/registrations/$id")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('event_registrations', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.unregistered']);
    }

    public function test_a_department_manages_its_own_events_and_sees_its_own_people(): void
    {
        $admin = $this->admin();
        [$student, $mine, $theirs] = $this->people($admin);
        $general = $this->event($admin);
        $this->post("/events/$general->id/registrations", ['people' => [$mine->id, $theirs->id]])->assertSessionHasNoErrors();

        $department = $this->department('darul-ifta')->id;
        $user = $this->departmentUser([['department_id' => $department]]);
        $this->actingAs($user)->post('/events', $this->form(['department_id' => $department]))->assertForbidden();
        $user->givePermissionTo('events.manage');
        $user = $user->fresh();

        $this->actingAs($user)->get("/events/$general->id?adding=1")->assertInertia(fn ($p) => $p
            ->where('counts.registered', 2)->where('participants.total', 1)->where('participants.data.0.person_id', $mine->id)->where('manageable', false)->where('found', null));
        $this->put("/events/$general->id", $this->form())->assertForbidden();
        $this->post("/events/$general->id/registrations", ['people' => [$student->id]])->assertForbidden();
        $this->post('/events', $this->form())->assertSessionHasErrors('department_id');

        $own = $this->event($user, ['department_id' => $department]);
        $this->put("/events/$own->id", $this->form())->assertSessionHasErrors('department_id');
        $this->get("/events/$own->id?adding=1")->assertInertia(fn ($p) => $p->where('found.total', 2));
        $this->post("/events/$own->id/registrations", ['people' => [$theirs->id]])->assertSessionHasErrors('people');
        $this->post("/events/$own->id/registrations", ['people' => [$student->id]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/events/$own->id/registrations", ['people' => [$theirs->id]]);
        $own->update(['starts_at' => now()]);
        $this->actingAs($user);
        $this->attend($own, $theirs, 'present')->assertNotFound();
        $this->attend($own, $student, 'present')->assertSessionHasNoErrors();
    }

    public function test_without_people_access_only_numbers_are_shown(): void
    {
        $admin = $this->admin();
        $event = $this->event($admin);
        $this->post("/events/$event->id/registrations", ['people' => [$this->addPerson($admin)->id]]);
        $user = User::factory()->create();
        $user->givePermissionTo('events.view');
        $this->actingAs($user)->get("/events/$event->id")->assertInertia(fn ($p) => $p->where('counts.registered', 1)->where('participants', null));
    }
}
