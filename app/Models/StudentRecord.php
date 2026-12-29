<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['admitted_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];
    }

    /** Newest first: the first one is where the student is, or last was. */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->orderByDesc('id');
    }
}
