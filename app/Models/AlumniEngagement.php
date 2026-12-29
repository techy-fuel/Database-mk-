<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A contact with an alumnus. Attendance at events is read from the events, not copied here. */
class AlumniEngagement extends Model
{
    public const TYPES = ['call', 'message', 'visit', 'meeting', 'other'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_on' => 'date:Y-m-d'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
