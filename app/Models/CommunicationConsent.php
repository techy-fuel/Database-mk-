<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only: the latest row for a contact and purpose is the current state. */
class CommunicationConsent extends Model
{
    protected $guarded = [];
}
