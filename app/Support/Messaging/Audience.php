<?php

namespace App\Support\Messaging;

use App\Models\AudienceSegment;
use App\Models\EventRegistration;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Permissions;
use App\Support\PersonSearch;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/** The people a segment stands for, limited to those its approver may see. */
final class Audience
{
    private const FILTERS = ['category', 'status', 'gender', 'department', 'branch', 'course', 'session', 'city', 'admission_year', 'graduation_year', 'country'];

    public static function rules(): array
    {
        return [...array_intersect_key(PersonSearch::rules(), array_flip(self::FILTERS)), 'event' => ['nullable', 'integer', 'exists:events,id']];
    }

    public static function query(array $filters, ?User $approver): Builder
    {
        return PersonSearch::query(AccessScope::for($approver ?? new User), $filters)
            ->when(! $approver?->can(Permissions::PEOPLE_VIEW), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($filters['event'] ?? null, fn ($q, $id) => $q->whereIn('people.id', EventRegistration::where('event_id', $id)->select('person_id')));
    }

    public static function ofSegment(AudienceSegment $segment): Builder
    {
        return self::query($segment->filters, $segment->approver);
    }

    /**
     * Goes through everyone and says who gets a message, and why the others do not.
     *
     * @return Generator<int, array{person_id: int, contact_id: ?int, address: ?string, reason: ?string}>
     */
    public static function plan(Builder $people, MessageTemplate $template): Generator
    {
        $used = [];
        foreach ($people->with('contacts')->lazyById(500, 'people.id', 'id')->chunk(500) as $chunk) {
            $chunk = $chunk->values()->collect();
            $reach = Reach::resolve($chunk, $template->channel, $template->purpose);
            foreach ($chunk as $person) {
                ['contact' => $contact, 'reason' => $reason] = $reach[$person->id];
                $address = $contact?->value_normalized;
                $reason ??= match (true) {
                    ! Text::complete($template, $person) => 'missing_detail',
                    isset($used[$address]) => 'same_number',
                    default => null,
                };
                if ($reason === null) {
                    $used[$address] = true;
                }
                yield ['person_id' => $person->id, 'contact_id' => $reason ? null : $contact->id, 'address' => $reason ? null : $address, 'reason' => $reason];
            }
        }
    }
}
