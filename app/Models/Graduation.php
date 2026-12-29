<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What makes a person an alumnus. Linked to the student record it came from, when there is one. */
class Graduation extends Model
{
    protected $guarded = [];

    public function yearLabel(): string
    {
        return implode(' / ', array_filter([$this->graduation_year, $this->hijri_year ? $this->hijri_year.' AH' : null]));
    }
}
