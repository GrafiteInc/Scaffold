<?php

namespace App\Events;

use App\Enums\OneTimePasswordPurpose;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A one-time code took too many wrong guesses and was thrown away. Repeated
 * locks for one user suggest someone holding their session or password.
 */
class OneTimePasswordLocked
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public User $user,
        public OneTimePasswordPurpose $purpose,
        public ?string $ip = null,
    ) {}
}
