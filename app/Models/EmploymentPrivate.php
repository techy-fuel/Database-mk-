<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmploymentPrivate extends Model
{
    protected $guarded = [];

    protected $table = 'employment_private';

    protected function casts(): array
    {
        return ['previous_service' => 'encrypted', 'confidential_notes' => 'encrypted'];
    }
}
