<?php

namespace App\Actions;

use Illuminate\Support\Facades\Storage;

class UpdateUserAvatar
{
    public static function handle($request): string|false|null
    {
        if (! is_null($request->avatar)) {
            if ($request->user()->avatar) {
                Storage::delete($request->user()->avatar);
            }

            return Storage::putFile('public/avatars', $request->avatar, 'public');
        }

        return null;
    }
}
