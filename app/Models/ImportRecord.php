<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Status: ready, duplicate (needs a decision), invalid, skipped, imported, updated. */
class ImportRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['raw' => 'array', 'mapped' => 'array', 'errors' => 'array', 'matches' => 'array', 'notes' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function finished(): bool
    {
        return in_array($this->status, ['imported', 'updated']);
    }
}
