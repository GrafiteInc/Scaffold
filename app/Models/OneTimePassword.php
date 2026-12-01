<?php

namespace App\Models;

use App\Enums\OneTimePasswordPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An issued one-time code. Only an HMAC of the code is stored, keyed with the
 * challenge token, so a code is useless without the session that requested it.
 * Created only through App\Services\OneTimePasswordService.
 */
class OneTimePassword extends Model
{
    use MassPrunable;

    protected $guarded = ['*'];

    protected $hidden = [
        'code_hash',
        'token',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => OneTimePasswordPurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Codes that can still be verified.
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('otp.prune_after_days', 7)));
    }
}
