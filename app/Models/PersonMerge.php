<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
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

    /** One's own merges; others only for someone who sees everybody, because the merged person may belong elsewhere. */
    public static function undoableBy(User $user): Builder
    {
        return self::query()->when(! $user->can(Permissions::PEOPLE_VIEW_ALL), fn ($q) => $q->where('merged_by', $user->id));
    }
}
