<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Status: draft -> submitted -> approved -> sending -> done. "paused" waits for an administrator after a
 * problem that affects every message; "cancelled" keeps the history but sends nothing more.
 */
class Campaign extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'driver' => null, 'audience' => null, 'note' => null, 'event_id' => null, 'scheduled_at' => null,
        'approved_by' => null, 'approved_at' => null, 'started_at' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return ['audience' => 'array', 'scheduled_at' => 'datetime', 'approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(AudienceSegment::class, 'segment_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /** Changes the status only if it is still one of $from, so two clicks cannot send twice. */
    public function advance(array $from, string $to, array $change = []): bool
    {
        $moved = self::whereKey($this->id)->whereIn('status', $from)->update([...$change, 'status' => $to, 'updated_at' => now()]) === 1;
        $this->refresh();

        return $moved;
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return $this->recipients()->toBase()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }
}
