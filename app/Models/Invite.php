<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Invite extends Model
{
    use HasFactory;

    public $fillable = [
        'user_id',
        'relationship',
        'model_id',
        'email',
        'message',
        'token',
    ];

    public static $rules = [
        'relationship' => 'required',
        'model_id' => 'required',
        'email' => 'required',
    ];

    /**
     * Relationships on User an accepted invite may attach to. The name comes
     * from the row, so it is never called without being on this list.
     */
    public const RELATIONSHIPS = ['memberships'];

    /**
     * Whether this invite was sent to the given user, at an address they've
     * proven is theirs.
     */
    public function isFor(User $user): bool
    {
        return ! is_null($this->model_id)
            && $user->hasVerifiedEmail()
            && Str::lower(trim($this->email)) === Str::lower(trim($user->email));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getFromAttribute()
    {
        return $this->user;
    }
}
