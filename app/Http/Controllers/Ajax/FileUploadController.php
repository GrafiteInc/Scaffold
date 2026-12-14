<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\FileUploadRequest;
use App\Http\Requests\ImageUploadRequest;
use Illuminate\Support\Facades\Storage;

class FileUploadController extends Controller
{
    public function upload(FileUploadRequest $request)
    {
        $paths = collect($request->file('file'))->map(function ($file) {
            return $file->store('public/uploads');
        });

        return response()->json([
            'data' => [
                'success' => true,
                'paths' => $paths,
            ],
        ]);
    }

    public function uploadImage(ImageUploadRequest $request)
    {
        $path = $request->file('image')->store('public/uploads');

        return response()->json([
            'success' => true,
            'file' => [
                'url' => Storage::url($path),
            ],
        ]);
    }
}
