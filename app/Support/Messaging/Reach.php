<?php

namespace App\Support\Messaging;

use App\Models\CommunicationConsent;
use App\Models\Person;
use App\Models\PersonContact;
use App\Models\Suppression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether, and at which number or address, a person may receive a message. Every message goes
 * through here twice: when the list is made, and again just before sending.
 *
 * - Someone who asked for no messages gets none.
 * - Promotional messages need recorded consent for that number or address.
 * - Institutional notices by WhatsApp need consent too, because WhatsApp's rules require it for every message a
 *   business starts. Consent to promotional messages also covers these. By email they may be sent until withdrawn.
 * - Where consent is needed from someone under age, only a guardian's counts.
 */
final class Reach
{
    /**
     * @param  Collection<int, Person>  $people  with their contacts loaded
     * @param  ?string  $only  look at this number or address alone
     * @return array<int, array{contact: ?PersonContact, reason: ?string}> by person id; a reason means no message
     */
    public static function resolve(Collection $people, string $channel, string $purpose, ?string $only = null): array
    {
        $ids = $people->pluck('id');
        $usable = fn (Person $p) => $p->contacts->filter(fn ($c) => $c->is_valid && in_array($c->type, Channels::TYPES[$channel]) && ($only === null || $c->value_normalized === $only));
        $blocked = Suppression::where('channel', $channel)->whereIn('value_normalized', $people->flatMap(fn ($p) => $usable($p)->pluck('value_normalized'))->unique()->values())
            ->pluck('id', 'value_normalized');
        $consents = CommunicationConsent::whereIn('person_id', $ids)->where('channel', $channel)->where('status', '!=', 'unknown')->orderByDesc('id')->get()->groupBy('person_id');
        $students = self::currentStudents($ids);

        $result = [];
        foreach ($people as $person) {
            $minor = self::minor($person, isset($students[$person->id]));
            $order = fn ($c) => [$minor && $c->belongs_to !== 'guardian' ? 1 : 0, array_search($c->type, Channels::TYPES[$channel]), $c->is_primary ? 0 : 1, $c->id];
            $reasons = [];
            foreach ($usable($person)->sortBy($order) as $contact) {
                $reason = isset($blocked[$contact->value_normalized]) ? 'opted_out'
                    : self::reason($consents[$person->id] ?? collect(), $channel, $purpose, $contact->value_normalized, $minor);
                if ($reason === null) {
                    $result[$person->id] = ['contact' => $contact, 'reason' => null];

                    continue 2;
                }
                $reasons[] = $reason;
            }
            $worst = array_values(array_intersect(['opted_out', 'guardian_needed', 'no_consent'], $reasons));
            $result[$person->id] = ['contact' => null, 'reason' => $worst[0] ?? 'no_contact'];
        }

        return $result;
    }

    /** @param Collection<int, CommunicationConsent> $rows of one person and channel, newest first, without "unknown" */
    private static function reason(Collection $rows, string $channel, string $purpose, string $address, bool $minor): ?string
    {
        $institutional = self::latest($rows, 'institutional', $address);
        $promotional = self::latest($rows, 'promotional', $address);
        if (($purpose === 'institutional' ? $institutional : $promotional)?->status === 'withdrawn') {
            return 'opted_out';
        }
        if ($purpose === 'institutional' && $channel === 'email') {
            return null;
        }
        $given = collect($purpose === 'institutional' ? [$institutional, $promotional] : [$promotional])->filter(fn ($row) => $row?->status === 'granted');
        if ($given->isEmpty()) {
            return 'no_consent';
        }

        return $minor && ! $given->contains('given_by', 'guardian') ? 'guardian_needed' : null;
    }

    /** The newest entry about this number, or about all of the person's numbers. */
    public static function latest(Collection $rows, string $purpose, string $address): ?CommunicationConsent
    {
        return $rows->first(fn ($row) => $row->purpose === $purpose && in_array($row->value_normalized, [null, $address], true));
    }

    /** A current student whose date of birth is missing is treated as under age. */
    public static function minor(Person $person, bool $currentStudent): bool
    {
        return $person->date_of_birth ? $person->date_of_birth->gt(now()->startOfDay()->subYears(config('messaging.consent_age'))) : $currentStudent;
    }

    /** @return Collection<int, int> keyed by person id */
    public static function currentStudents(Collection $ids): Collection
    {
        return DB::table('student_records')->whereIn('person_id', $ids)->whereIn('status', ['active', 'suspended'])->pluck('id', 'person_id');
    }
}
