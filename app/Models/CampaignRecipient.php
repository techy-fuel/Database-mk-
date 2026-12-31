<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One person in one campaign. Status: pending, sending, sent, delivered, read, failed, skipped,
 * simulated (test mode: nothing was sent), unknown (it may have been sent; never repeated by itself).
 */
class CampaignRecipient extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    public function lastLog(): HasOne
    {
        return $this->hasOne(MessageLog::class)->latestOfMany();
    }
}
