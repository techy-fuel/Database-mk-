<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Events are cancelled, never deleted. Times are the institution's local time. */
class Event extends Model
{
    /** Audience => the people filters it stands for. */
    public const AUDIENCES = [
        'everyone' => [],
        'graduate' => ['category' => 'graduate'],
        'student' => ['category' => 'student', 'status' => 'active'],
        'teacher' => ['category' => 'teacher', 'status' => 'active'],
        'staff' => ['category' => 'staff', 'status' => 'active'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** A person merged into another keeps a hidden row, which must not be counted twice. */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class)->whereHas('person', fn ($q) => $q->withTrashed()->whereNull('merged_into_id'));
    }
}
