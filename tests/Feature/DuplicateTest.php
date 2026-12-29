<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CommunicationConsent;
use App\Models\DuplicateCandidate;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Support\DuplicateFinder;
use App\Support\Import\Spreadsheet;
use App\Support\Normalize;
use Tests\TestCase;

class DuplicateTest extends TestCase
{
    private const PHONE = [['type' => 'mobile', 'value' => '03001234567', 'belongs_to' => 'self']];

    public function test_similar_names(): void
    {
        $similar = fn (string $a, string $b) => DuplicateFinder::similar([Normalize::name($a)], [Normalize::name($b)]);
        $this->assertTrue($similar('محمد احمد', 'محمد أحمد'));
        $this->assertTrue($similar('احمد علی', 'احمد علی خان'));
        $this->assertTrue($similar('Abdullah', 'Abdulah'));
        $this->assertTrue($similar('Ahmed', 'احمد'));
        $this->assertFalse($similar('مریم', 'زینب'));
        $this->assertFalse($similar('سعد', 'زید'));
    }

    public function test_adding_a_similar_person_asks_first(): void
    {
        $admin = $this->admin();
        $first = $this->addPerson($admin, ['contacts' => self::PHONE]);
        $again = $this->personForm(['full_name' => 'احمد على', 'contacts' => self::PHONE]);
        $this->post('/people', $again)->assertSessionHasErrors('duplicate');
        $this->assertSame(1, Person::count());
        $this->post('/people', [...$again, 'different_person' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('duplicate_candidates', ['person_a_id' => $first->id, 'status' => 'open']);
    }

    public function test_a_match_in_another_department_is_not_revealed_but_reaches_the_administrator(): void
    {
        $admin = $this->admin();
        $this->addPerson($admin, ['contacts' => self::PHONE, 'department_id' => $this->department('dars-e-nizami-qism-arabi')->id]);
        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $this->addPerson($user, ['contacts' => self::PHONE]);
        $this->actingAs($admin)->get('/duplicates')->assertInertia(fn ($p) => $p->count('pairs.data', 1));

        $user->givePermissionTo('people.merge');
        $this->actingAs($user->fresh())->get('/duplicates')->assertInertia(fn ($p) => $p->count('pairs.data', 0));
        $pair = DuplicateCandidate::sole();
        $this->post("/duplicates/$pair->id/merge", ['keep' => $pair->person_a_id])->assertNotFound();
        $this->post("/duplicates/$pair->id/dismiss")->assertNotFound();
    }

    public function test_scan_finds_pairs_once_and_respects_decisions(): void
    {
        $admin = $this->admin();
        $this->addPerson($admin, ['full_name' => 'احمد', 'father_name' => 'محمود']);
        $this->addPerson($admin, ['full_name' => 'أحمد', 'father_name' => 'محمود', 'different_person' => true]);
        $this->addPerson($admin, ['full_name' => 'مریم', 'father_name' => 'خالد', 'contacts' => self::PHONE]);
        $this->addPerson($admin, ['full_name' => 'زینب', 'father_name' => 'خالد', 'contacts' => self::PHONE]);
        DuplicateCandidate::query()->delete();

        $this->post('/duplicates/scan')->assertRedirect();
        $pair = DuplicateCandidate::sole();
        $this->assertSame('name_father', $pair->reason);
        $this->post("/duplicates/$pair->id/dismiss")->assertRedirect();
        $this->post('/duplicates/scan');
        $this->assertSame(['dismissed'], DuplicateCandidate::pluck('status')->all());
    }

    public function test_merge_moves_everything_and_can_be_undone(): void
    {
        $admin = $this->admin();
        $kept = $this->addPerson($admin, ['contacts' => self::PHONE, 'registration_no' => 'A', 'address' => 'kept address']);
        $other = $this->addPerson($admin, ['contacts' => [...self::PHONE, ['type' => 'email', 'value' => 'a@example.com', 'belongs_to' => 'self']], 'registration_no' => 'B',
            'address' => 'other address', 'area' => 'north', 'guardians' => [['guardian_name' => 'محمود', 'relation' => 'والد']], 'different_person' => true]);
        $consent = CommunicationConsent::create(['person_id' => $other->id, 'contact_id' => $other->contacts()->first()->id, 'channel' => 'whatsapp', 'purpose' => 'promotional', 'status' => 'unknown']);
        $before = [$kept->fresh()->getAttributes(), $other->fresh()->getAttributes()];
        $pair = DuplicateCandidate::sole();

        $this->post("/duplicates/$pair->id/merge", ['keep' => 999])->assertSessionHasErrors('keep');
        $this->post("/duplicates/$pair->id/merge", ['keep' => $kept->id])->assertSessionHasNoErrors();
        $kept->refresh();
        $this->assertSame(['kept address', 'north'], [$kept->address, $kept->area]);
        $this->assertEqualsCanonicalizing(['A', 'B'], $kept->studentRecords()->pluck('registration_no')->all());
        $this->assertSame(2, $kept->contacts()->count());
        $this->assertSame(1, $kept->contacts()->where('is_primary', true)->count());
        $this->assertSame(1, $kept->guardianships()->count());
        $this->assertSame([$kept->id, $kept->contacts()->first()->id], [$consent->refresh()->person_id, $consent->contact_id]);

        // The other row is hidden, not deleted, and its address leads to the kept person.
        $this->get("/people/$other->id")->assertRedirect("/people/$kept->id");
        $this->put("/people/$other->id/restore")->assertNotFound();
        $this->get('/people?archived=1')->assertInertia(fn ($p) => $p->count('people.data', 0));

        $merge = PersonMerge::sole();
        $this->post("/merges/$merge->id/undo")->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/merges/$merge->id/undo")->assertStatus(409);
        $ignore = ['updated_at' => 0];
        $this->assertEquals(array_diff_key($before[0], $ignore), array_diff_key($kept->refresh()->getAttributes(), $ignore));
        $this->assertEquals(array_diff_key($before[1], $ignore), array_diff_key($other->refresh()->getAttributes(), $ignore));
        $this->assertSame(['B', 2, 1], [$other->studentRecords()->sole()->registration_no, $other->contacts()->count(), $other->guardianships()->count()]);
        $this->assertSame($other->id, $consent->refresh()->person_id);
        $this->assertSame(1, AuditLog::where('action', 'person.merge_undone')->count());
    }

    public function test_merges_in_a_chain_are_undone_last_first(): void
    {
        $admin = $this->admin();
        [$a, $b, $c] = [$this->addPerson($admin), $this->addPerson($admin, ['different_person' => true]), $this->addPerson($admin, ['different_person' => true])];
        $pair = fn ($x, $y) => DuplicateCandidate::where(['person_a_id' => $x->id, 'person_b_id' => $y->id])->sole();
        $this->post("/duplicates/{$pair($b, $c)->id}/merge", ['keep' => $b->id])->assertSessionHasNoErrors();
        $this->post("/duplicates/{$pair($a, $b)->id}/merge", ['keep' => $a->id])->assertSessionHasNoErrors();
        $this->assertSame(3, $a->studentRecords()->count());
        [$first, $second] = PersonMerge::orderBy('id')->get()->all();
        $this->post("/merges/$first->id/undo")->assertStatus(404);
        $this->post("/merges/$second->id/undo")->assertRedirect();
        $this->post("/merges/$first->id/undo")->assertRedirect();
        $this->assertSame([1, 1, 1], [$a->studentRecords()->count(), $b->studentRecords()->count(), $c->studentRecords()->count()]);
    }

    public function test_export_follows_filters_and_scope_and_is_recorded(): void
    {
        $admin = $this->admin();
        $far = $this->department('dars-e-nizami-qism-arabi');
        $both = $this->addPerson($admin, ['full_name' => '=cmd', 'full_name_latin' => 'Formula', 'contacts' => self::PHONE, 'registration_no' => 'IN']);
        $this->post("/people/$both->id/employment", ['kind' => 'teacher', 'designation' => 'Hidden job', 'department_id' => $far->id, 'branch_id' => $this->markaz()->id])->assertSessionHasNoErrors();
        $this->addPerson($admin, ['full_name' => 'بلال', 'department_id' => $far->id, 'registration_no' => 'OUT']);

        $read = function (string $query) {
            $path = tempnam(sys_get_temp_dir(), 'e').'.xlsx';
            copy($this->get("/people/export?$query")->assertOk()->baseResponse->getFile()->getPathname(), $path);

            return array_values(iterator_to_array(Spreadsheet::rows($path, 0)));
        };
        $columns = 'columns[]=full_name&columns[]=registration_no&columns[]=mobile&columns[]=designation';
        $this->assertCount(3, $read($columns));
        $this->assertCount(2, $read("$columns&search=IN"));

        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $user->givePermissionTo('people.export');
        $this->actingAs($user);
        $rows = $read($columns);
        $this->assertSame(['=cmd', '+923001234567', 'IN'], array_slice($rows[1], 0, 3));
        $this->assertSame([2, ''], [count($rows), $rows[1][3] ?? '']);
        $this->assertDatabaseHas('export_logs', ['user_id' => $user->id, 'row_count' => 1]);
        $this->get('/people/export?columns[]=confidential_notes')->assertSessionHasErrors('columns.0');
    }
}
