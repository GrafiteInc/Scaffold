<?php

namespace App\Models\Concerns;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasUploads
{
    /**
     * The database would cascade the rows but leave the files behind, so
     * delete each one through the model.
     */
    public static function bootHasUploads(): void
    {
        static::deleting(fn ($user) => $user->uploads()->each(fn (Upload $upload) => $upload->delete()));
    }

    /**
     * @return HasMany
     */
    public function uploads()
    {
        return $this->hasMany(Upload::class);
    }
}
