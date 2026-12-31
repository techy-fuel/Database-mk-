<?php

namespace App\Support;

use App\Models\AlumniRecord;
use App\Models\AuditLog;
use App\Models\CommunicationConsent;
use App\Models\DuplicateCandidate;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Joins two rows for the same human. Records move to the kept person, whose own details always win;
 * only empty ones are filled. The other row stays, hidden, and the snapshot allows it to be undone.
 */
final class PersonMerger
{
    private const FIELDS = ['full_name_latin', 'father_name', 'gender', 'date_of_birth', 'city_id', 'area', 'address', 'notes'];

    private const RECORDS = ['student_records', 'employment_records', 'person_associations', 'graduations', 'alumni_engagements'];

    private const ALUMNI = ['occupation', 'organisation', 'country'];

    public static function merge(Person $kept, Person $other, User $actor): PersonMerge
    {
        return DB::transaction(function () use ($kept, $other, $actor) {
            [$kept, $other] = self::lock($kept->id, $other->id);
            abort_if($kept->trashed() || $other->trashed(), 409);

            $filled = [];
            foreach (self::FIELDS as $field) {
                if (blank($kept->getAttributes()[$field]) && filled($other->getAttributes()[$field])) {
                    $filled[$field] = $other->getAttributes()[$field];
                }
            }
            if (! $kept->photo_path && $other->photo_path && Storage::exists($other->photo_path)) {
                $filled['photo_path'] = 'photos/'.Str::uuid().'.jpg';
                Storage::copy($other->photo_path, $filled['photo_path']);
            }
            $kept->fill([...$filled, 'updated_by' => $actor->id])->save();

            $moved = [];
            foreach (self::RECORDS as $table) {
                $moved[$table] = self::move($table, DB::table($table)->where('person_id', $other->id)->pluck('id')->all(), $kept->id);
            }
            $has = $kept->contacts()->get();
            $contacts = $other->contacts()->get();
            $primary = $contacts->where('is_primary', true)->pluck('id')->all();
            // What the kept person already has stays behind with the hidden row.
            $moved['person_contacts'] = self::move('person_contacts', $contacts
                ->reject(fn ($c) => $has->contains(fn ($h) => $h->type === $c->type && $h->value_normalized === $c->value_normalized))->pluck('id')->all(), $kept->id);
            if ($has->contains('is_primary', true)) {
                DB::table('person_contacts')->whereIn('id', $moved['person_contacts'])->update(['is_primary' => false]);
            }
            $guardians = $kept->guardianships()->pluck('guardian_name')->map(Normalize::name(...))->all();
            $moved['guardianships'] = self::move('guardianships', $other->guardianships()->get()
                ->reject(fn ($g) => in_array(Normalize::name($g->guardian_name), $guardians))->pluck('id')->all(), $kept->id);
            $moved['custom_field_values'] = self::move('custom_field_values', $other->customFieldValues()
                ->whereNotIn('custom_field_id', $kept->customFieldValues()->pluck('custom_field_id'))->pluck('id')->all(), $kept->id);

            // Someone registered twice for one event keeps the kept person's place; attendance noted on the other counts.
            $places = DB::table('event_registrations')->where('person_id', $kept->id)->pluck('attendance', 'event_id');
            $registrations = DB::table('event_registrations')->where('person_id', $other->id)->get(['id', 'event_id', 'attendance']);
            $moved['event_registrations'] = self::move('event_registrations', $registrations->whereNotIn('event_id', $places->keys())->pluck('id')->all(), $kept->id);
            $attended = $registrations->filter(fn ($r) => ($places[$r->event_id] ?? null) === 'unknown' && $r->attendance !== 'unknown')->pluck('attendance', 'event_id')->all();
            foreach ($attended as $event => $value) {
                DB::table('event_registrations')->where(['person_id' => $kept->id, 'event_id' => $event])->update(['attendance' => $value]);
            }

            // Messages already received follow the person, except where both were on the same campaign.
            $moved['campaign_recipients'] = self::move('campaign_recipients', DB::table('campaign_recipients')->where('person_id', $other->id)
                ->whereNotIn('campaign_id', DB::table('campaign_recipients')->where('person_id', $kept->id)->pluck('campaign_id'))->pluck('id')->all(), $kept->id);

            $mine = AlumniRecord::firstWhere('person_id', $kept->id);
            $theirs = AlumniRecord::firstWhere('person_id', $other->id);
            $alumni = [];
            if ($theirs && ! $mine) {
                $moved['alumni_records'] = self::move('alumni_records', [$theirs->id], $kept->id);
            } elseif ($theirs) {
                $alumni = array_filter($theirs->only(self::ALUMNI), fn ($value, $field) => filled($value) && blank($mine->$field), ARRAY_FILTER_USE_BOTH);
                $mine->update($alumni);
            }

            $withdrawn = self::withdrawals($kept->id, $other->id);
            // Consent history follows the person, and points at the kept copy of a shared number.
            $consents = CommunicationConsent::where('person_id', $other->id)->get(['id', 'contact_id']);
            foreach ($consents as $consent) {
                $old = $contacts->firstWhere('id', $consent->contact_id);
                $same = $old && ! in_array($old->id, $moved['person_contacts'])
                    ? $has->first(fn ($h) => $h->type === $old->type && $h->value_normalized === $old->value_normalized)?->id : $consent->contact_id;
                DB::table('communication_consents')->where('id', $consent->id)->update(['person_id' => $kept->id, 'contact_id' => $same]);
            }

            // If either of the two had said no, that wins over an older or newer yes of the other.
            foreach ($withdrawn as $i => $row) {
                $withdrawn[$i] = CommunicationConsent::create([...$row, 'person_id' => $kept->id, 'status' => 'withdrawn', 'source' => 'merge', 'withdrawn_at' => now(), 'recorded_by' => $actor->id])->id;
            }

            $other->forceFill(['merged_into_id' => $kept->id])->save();
            $other->delete();
            self::pair($kept->id, $other->id, 'merged', $actor);
            foreach (DuplicateCandidate::where('status', 'open')->where(fn ($q) => $q->where('person_a_id', $other->id)->orWhere('person_b_id', $other->id))->get() as $open) {
                DuplicateCandidate::suggest($kept->id, $open->person_a_id === $other->id ? $open->person_b_id : $open->person_a_id, $open->reason);
            }

            $merge = PersonMerge::create([
                'kept_person_id' => $kept->id, 'merged_person_id' => $other->id, 'merged_by' => $actor->id,
                'snapshot' => ['filled' => $filled, 'moved' => $moved, 'primary' => $primary, 'attended' => $attended, 'alumni' => $alumni, 'consents' => $consents->pluck('contact_id', 'id'), 'withdrawn' => $withdrawn],
            ]);
            AuditLog::record('person.merged', $kept, null, ['merged_person_id' => $other->id, 'name' => $other->full_name, 'filled' => array_keys($filled), 'moved' => array_filter($moved)]);

            return $merge;
        });
    }

    /** Puts back only what the merge moved or filled. Anything entered since then stays with the kept person. */
    public static function undo(PersonMerge $merge, User $actor): void
    {
        DB::transaction(function () use ($merge, $actor) {
            $merge = PersonMerge::lockForUpdate()->findOrFail($merge->id);
            [$kept, $other] = self::lock($merge->kept_person_id, $merge->merged_person_id);
            // If the kept person was later merged into someone else, that merge has to be undone first.
            abort_if($merge->undone_at || $kept->merged_into_id || $other->merged_into_id !== $kept->id, 409);
            $snapshot = $merge->snapshot;

            foreach ($snapshot['moved'] as $table => $ids) {
                DB::table($table)->whereIn('id', $ids)->where('person_id', $kept->id)->update(['person_id' => $other->id]);
            }
            DB::table('person_contacts')->whereIn('id', $snapshot['primary'])->where('person_id', $other->id)->update(['is_primary' => true]);
            DB::table('communication_consents')->whereIn('id', $snapshot['withdrawn'] ?? [])->where(['person_id' => $kept->id, 'source' => 'merge'])->delete();
            foreach ($snapshot['consents'] as $id => $contactId) {
                $exists = $contactId && DB::table('person_contacts')->where('id', $contactId)->exists();
                DB::table('communication_consents')->where(['id' => $id, 'person_id' => $kept->id])->update(['person_id' => $other->id, 'contact_id' => $exists ? $contactId : null]);
            }
            foreach ($snapshot['attended'] ?? [] as $event => $value) {
                DB::table('event_registrations')->where(['person_id' => $kept->id, 'event_id' => $event, 'attendance' => $value])->update(['attendance' => 'unknown']);
            }
            $profile = AlumniRecord::firstWhere('person_id', $kept->id);
            foreach ($snapshot['alumni'] ?? [] as $field => $value) {
                if ($value === $profile?->$field) {
                    $profile->update([$field => null]);
                }
            }
            $unchanged = array_filter($snapshot['filled'], fn ($value, $field) => (string) $kept->getAttributes()[$field] === (string) $value, ARRAY_FILTER_USE_BOTH);
            $kept->forceFill([...array_fill_keys(array_keys($unchanged), null), 'updated_by' => $actor->id])->save();
            if (isset($unchanged['photo_path'])) {
                DB::afterCommit(fn () => Storage::delete($unchanged['photo_path']));
            }

            $other->forceFill(['merged_into_id' => null, 'deleted_at' => null])->save();
            $merge->update(['undone_at' => now()]);
            self::pair($kept->id, $other->id, 'open', null);
            AuditLog::record('person.merge_undone', $kept, null, ['merged_person_id' => $other->id, 'name' => $other->full_name]);
        });
    }

    /** @return list<array{channel: string, purpose: string, value_normalized: ?string}> what either of the two has withdrawn */
    private static function withdrawals(int ...$people): array
    {
        $latest = CommunicationConsent::whereIn('person_id', $people)->where('status', '!=', 'unknown')->orderByDesc('id')->get()
            ->unique(fn ($c) => "$c->person_id|$c->channel|$c->purpose|$c->value_normalized");

        return $latest->where('status', 'withdrawn')->map->only('channel', 'purpose', 'value_normalized')->unique()->values()->all();
    }

    /** Always in the same order, so two merges at once cannot block each other. @return array{Person, Person} */
    private static function lock(int $first, int $second): array
    {
        $people = Person::withTrashed()->whereIn('id', [$first, $second])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$people[$first], $people[$second]];
    }

    private static function pair(int $a, int $b, string $status, ?User $actor): void
    {
        DuplicateCandidate::suggest($a, $b, 'manual');
        DuplicateCandidate::where(['person_a_id' => min($a, $b), 'person_b_id' => max($a, $b)])->update(['status' => $status, 'reviewed_by' => $actor?->id]);
    }

    private static function move(string $table, array $ids, int $personId): array
    {
        DB::table($table)->whereIn('id', $ids)->update(['person_id' => $personId]);

        return $ids;
    }
}
