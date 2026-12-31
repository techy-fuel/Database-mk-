<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded file. Status: mapping -> checking -> review -> submitted -> importing -> done.
 * From "done" the remaining rows can still be corrected and imported. "failed" can be tried again.
 * "discarded" keeps the history entry but not the file or its rows.
 */
class ImportBatch extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'mapping', 'options' => null, 'error' => null, 'approved_by' => null, 'approved_at' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return ['options' => 'array', 'approved_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(ImportRecord::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** Changes the status only if it is still one of $from, so two clicks cannot start the work twice. */
    public function advance(array $from, string $to, array $change = []): bool
    {
        $moved = self::whereKey($this->id)->whereIn('status', $from)->update([...$change, 'status' => $to, 'updated_at' => now()]) === 1;
        $this->refresh();

        return $moved;
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return $this->records()->toBase()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** Rows may be corrected and decided on only while no job is working on them. */
    public function editable(): bool
    {
        return in_array($this->status, ['review', 'submitted', 'done', 'failed']);
    }

    /** Own uploads; other people's only for an approver who may see everybody. */
    public static function visibleTo(User $user): Builder
    {
        return self::query()->when(! ($user->can(Permissions::IMPORTS_APPROVE) && $user->can(Permissions::PEOPLE_VIEW_ALL)), fn ($q) => $q->where('uploaded_by', $user->id));
    }
}
