<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only history of what a person agreed to. value_normalized is the number or email it is about;
 * empty means all of them, which is only used to withdraw. See App\Support\Messaging\Reach.
 */
class CommunicationConsent extends Model
{
    public const PURPOSES = ['institutional', 'promotional'];

    protected $guarded = [];

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }
}
