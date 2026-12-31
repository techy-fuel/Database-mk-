<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Text of a message. It is fixed once it has been sent to Meta or used, so history shows what people received. */
class MessageTemplate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'template_id');
    }

    public function locked(): bool
    {
        return $this->provider_template_id !== null || $this->campaigns()->where('status', '!=', 'draft')->exists();
    }
}
