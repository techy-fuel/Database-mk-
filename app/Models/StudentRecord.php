<?php

namespace App\Models;

use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['admitted_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Newest first: the first one is where the student is, or last was. */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->orderByDesc('id');
    }

    /** The status as a department may see it: once a student has moved on, what happens there is not its business. */
    public function statusFor(AccessScope $scope): string
    {
        $latest = $this->enrollments->first();

        return ! $latest || $scope->allows($latest->department_id, $latest->branch_id) ? $this->status : 'moved';
    }
}
