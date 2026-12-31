<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file a user uploaded. The file itself is private; it is only served by
 * UploadsController, to its owner. Create them with UploadService.
 *
 * @property string $uuid
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string $mime_type
 * @property int $size
 */
class Upload extends Model
{
    use HasFactory;

    /**
     * Shown in the browser. Every other type is only ever downloaded, so an
     * uploaded file can't run as a page on this domain.
     */
    public const INLINE_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    protected $fillable = [
        'uuid',
        'user_id',
        'disk',
        'path',
        'name',
        'mime_type',
        'size',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (Upload $upload) => Storage::disk($upload->disk)->delete($upload->path));
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeImages(Builder $query): Builder
    {
        return $query->whereIn('mime_type', self::INLINE_TYPES);
    }

    public function isInline(): bool
    {
        return in_array($this->mime_type, self::INLINE_TYPES, true);
    }

    public function url(): string
    {
        return route('uploads.show', $this);
    }
}
