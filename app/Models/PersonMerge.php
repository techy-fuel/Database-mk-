<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a merge changed and moved, kept so that it can be undone. */
class PersonMerge extends Model
{
    protected $guarded = [];

    public function merged(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'merged_person_id')->withTrashed();
    }

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'undone_at' => 'datetime'];
    }
}
