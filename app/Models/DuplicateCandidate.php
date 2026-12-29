<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Two people who may be the same. Status: open, dismissed (really two people), merged. */
class DuplicateCandidate extends Model
{
    protected $guarded = [];

    public function personA(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_a_id')->withTrashed();
    }

    public function personB(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_b_id')->withTrashed();
    }

    /** A pair somebody already decided on is not opened again. */
    public static function suggest(int $first, int $second, string $reason): void
    {
        if ($first !== $second) {
            self::firstOrCreate(['person_a_id' => min($first, $second), 'person_b_id' => max($first, $second)], ['reason' => $reason]);
        }
    }
}
