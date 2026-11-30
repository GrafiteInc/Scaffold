<?php

namespace App\Models\Concerns;

use App\Models\OneTimePassword;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasOneTimePasswords
{
    public function oneTimePasswords(): HasMany
    {
        return $this->hasMany(OneTimePassword::class);
    }
}
