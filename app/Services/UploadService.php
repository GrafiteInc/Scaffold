<?php

namespace App\Services;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores users' files outside the web-accessible `public/` prefix, and serves
 * them back. Validate them first (FileUploadRequest, ImageUploadRequest).
 */
class UploadService
{
    public function store(User $user, UploadedFile $file): Upload
    {
        $disk = (string) config('filesystems.default');

        // store() names the file itself, with the extension of what it contains.
        $path = $file->store('uploads/'.$user->id, $disk);

        if ($path === false) {
            throw new RuntimeException('The file could not be stored.');
        }

        return $user->uploads()->create([
            'uuid' => (string) Str::uuid(),
            'disk' => $disk,
            'path' => $path,
            'name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize() ?: 0,
        ]);
    }

    public function response(Upload $upload): StreamedResponse
    {
        $storage = Storage::disk($upload->disk);

        abort_unless($storage->exists($upload->path), 404);

        return $storage->response($upload->path, $upload->name, [
            'Content-Type' => $upload->isInline() ? $upload->mime_type : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $upload->isInline() ? 'inline' : 'attachment');
    }
}
