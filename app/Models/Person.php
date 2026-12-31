<?php

namespace App\Models;

use App\Support\Normalize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One row per human. Student, teacher and staff are records attached to it, never copies of it. */
class Person extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['name_search', 'father_name_search', 'photo_path'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::saving(function (Person $p) {
            // The separator stops a search from matching across the two names.
            $p->name_search = rtrim(Normalize::name($p->full_name).'|'.Normalize::name($p->full_name_latin), '|');
            $p->father_name_search = Normalize::name($p->father_name);
        });
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PersonContact::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function guardianships(): HasMany
    {
        return $this->hasMany(Guardianship::class)->orderBy('id');
    }

    public function studentRecords(): HasMany
    {
        return $this->hasMany(StudentRecord::class)->orderByDesc('id');
    }

    public function employmentRecords(): HasMany
    {
        return $this->hasMany(EmploymentRecord::class)->orderByDesc('id');
    }

    public function associations(): HasMany
    {
        return $this->hasMany(PersonAssociation::class)->orderByDesc('id');
    }

    public function graduations(): HasMany
    {
        return $this->hasMany(Graduation::class)->orderByDesc('id');
    }

    public function alumniRecord(): HasOne
    {
        return $this->hasOne(AlumniRecord::class);
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AlumniEngagement::class)->orderByDesc('occurred_on')->orderByDesc('id');
    }

    public function eventRegistrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(CommunicationConsent::class)->orderByDesc('id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class)->orderByDesc('id');
    }

    public function customFieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }
}
