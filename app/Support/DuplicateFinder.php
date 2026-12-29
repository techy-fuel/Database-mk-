<?php

namespace App\Support;

use App\Models\DuplicateCandidate;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Finds people who may already exist. It only reports; a person always decides.
 *
 * registration  same registration number
 * contact       same phone or email, and similar names
 * details       same name, father's name and date of birth
 * name_father   same name and father's name, date of birth unknown on one side
 * family        same phone or email, clearly different names: information only
 */
final class DuplicateFinder
{
    /**
     * @param  array{names: list<string>, father: string, birth: ?string, contacts: list<string>, registration: ?string}  $keys
     * @return list<array{person_id: int, reason: string}>
     */
    public static function match(array $keys): array
    {
        $found = [];
        $add = function (int $id, string $reason) use (&$found) {
            $found[$id] ??= ['person_id' => $id, 'reason' => $reason];
        };

        if ($keys['registration'] !== null) {
            foreach (DB::table('student_records')->where('registration_no', $keys['registration'])->pluck('person_id') as $id) {
                $add($id, 'registration');
            }
        }

        $people = fn () => Person::withTrashed()->whereNull('merged_into_id')->select('id', 'name_search', 'father_name_search', 'date_of_birth');
        if ($keys['father'] !== '' && $keys['names']) {
            $same = $people()->where('father_name_search', $keys['father'])->where(function ($q) use ($keys) {
                foreach ($keys['names'] as $name) {
                    $q->orWhere('name_search', $name)->orWhere('name_search', 'like', "$name|%")->orWhere('name_search', 'like', "%|$name");
                }
            })->get();
            foreach ($same as $person) {
                $birth = $person->date_of_birth?->toDateString();
                if ($birth === null || $keys['birth'] === null) {
                    $add($person->id, 'name_father');
                } elseif ($birth === $keys['birth']) {
                    $add($person->id, 'details');
                }
            }
        }

        if ($keys['contacts']) {
            $ids = DB::table('person_contacts')->whereIn('value_normalized', $keys['contacts'])->distinct()->limit(50)->pluck('person_id');
            foreach ($people()->whereIn('id', $ids)->get() as $person) {
                $add($person->id, self::similar($keys['names'], explode('|', $person->name_search)) ? 'contact' : 'family');
            }
        }

        return array_values($found);
    }

    /** @return array{names: list<string>, father: string, birth: ?string, contacts: list<string>, registration: ?string} */
    public static function keys(array $input): array
    {
        return [
            'names' => array_values(array_filter([Normalize::name($input['full_name'] ?? null), Normalize::name($input['full_name_latin'] ?? null)])),
            'father' => Normalize::name($input['father_name'] ?? null),
            'birth' => $input['date_of_birth'] ?? null,
            'contacts' => array_values(array_unique(array_filter(array_map(fn ($c) => Normalize::contact($c['type'], $c['value']), $input['contacts'] ?? [])))),
            'registration' => filled($input['registration_no'] ?? null) ? $input['registration_no'] : null,
        ];
    }

    /**
     * Names already normalised. An Urdu name and an English one cannot be compared, so such a pair
     * counts as similar: better one question too many than a person saved twice.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function similar(array $a, array $b): bool
    {
        $compared = false;
        foreach ($a as $x) {
            foreach ($b as $y) {
                if (self::latin($x) !== self::latin($y)) {
                    continue;
                }
                $compared = true;
                $shorter = min(mb_strlen($x), mb_strlen($y));
                if ($x === $y || ($shorter >= 4 && (str_contains($x, $y) || str_contains($y, $x)))
                    || self::distance($x, $y) <= max(1, intdiv(max(mb_strlen($x), mb_strlen($y)), 5))) {
                    return true;
                }
            }
        }

        return ! $compared;
    }

    /** Looks through everybody. Pairs that somebody already decided on stay decided. @return int new pairs */
    public static function scan(int $limit = 2000): int
    {
        $new = 0;
        $suggest = function (object $pair, string $reason) use (&$new, $limit) {
            if ($new < $limit) {
                DuplicateCandidate::suggest($pair->a, $pair->b, $reason);
                $new++;
            }
        };
        $undecided = fn ($q) => $q->whereNull('a.deleted_at')->whereNull('b.deleted_at')->whereColumn('a.id', '<', 'b.id')
            ->whereNotExists(fn ($n) => $n->from('duplicate_candidates as d')->whereColumn('d.person_a_id', 'a.id')->whereColumn('d.person_b_id', 'b.id'));

        $names = $undecided(DB::table('people as a')->join('people as b', 'a.father_name_search', '=', 'b.father_name_search'))
            ->where('a.father_name_search', '!=', '')
            ->whereRaw("substring_index(a.name_search, '|', 1) = substring_index(b.name_search, '|', 1)")
            ->where(fn ($q) => $q->whereColumn('a.date_of_birth', 'b.date_of_birth')->orWhereNull('a.date_of_birth')->orWhereNull('b.date_of_birth'))
            ->limit($limit)->get(['a.id as a', 'b.id as b', 'a.date_of_birth as x', 'b.date_of_birth as y']);
        foreach ($names as $pair) {
            $suggest($pair, $pair->x && $pair->y ? 'details' : 'name_father');
        }

        $contacts = $undecided(DB::table('person_contacts as c')->join('person_contacts as e', 'c.value_normalized', '=', 'e.value_normalized')
            ->join('people as a', 'a.id', '=', 'c.person_id')->join('people as b', 'b.id', '=', 'e.person_id'))
            ->distinct()->get(['a.id as a', 'b.id as b', 'a.name_search as x', 'b.name_search as y']);
        foreach ($contacts as $pair) {
            if (self::similar(explode('|', $pair->x), explode('|', $pair->y))) {
                $suggest($pair, 'contact');
            }
        }

        return $new;
    }

    private static function latin(string $text): bool
    {
        return preg_match('/\p{Latin}/u', $text) === 1;
    }

    /** levenshtein() counts bytes, so give each letter of both names its own single byte first. */
    private static function distance(string $a, string $b): int
    {
        $map = [];
        $encode = function (string $text) use (&$map) {
            $out = '';
            foreach (mb_str_split(mb_substr($text, 0, 120)) as $letter) {
                $out .= chr($map[$letter] ??= count($map) % 256);
            }

            return $out;
        };

        return levenshtein($encode($a), $encode($b));
    }
}
