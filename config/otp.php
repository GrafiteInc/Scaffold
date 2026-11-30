<?php

/*
|--------------------------------------------------------------------------
| One-time passwords
|--------------------------------------------------------------------------
|
| Emailed codes for the email 2FA login and for step-up confirmation of
| sensitive actions (the `otp:{purpose}` route middleware). See
| App\Services\OneTimePasswordService.
|
*/

return [
    // Digits in a code.
    'length' => 6,

    // Minutes a code stays valid.
    'ttl' => 10,

    // Wrong guesses before a code is thrown away.
    'max_attempts' => 5,

    // Seconds before another code can be requested for the same purpose.
    'resend_cooldown' => 60,

    // Seconds a confirmed step-up stays valid (like auth.password_timeout).
    'confirm_timeout' => 300,

    // Days before old code records are pruned (model:prune).
    'prune_after_days' => 7,
];
