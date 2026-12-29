<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmploymentRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['joined_on' => 'date:Y-m-d', 'starts_on' => 'date:Y-m-d', 'ended_on' => 'date:Y-m-d'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Load only after checking the employment.private permission. */
    public function private(): HasOne
    {
        return $this->hasOne(EmploymentPrivate::class);
    }
}
