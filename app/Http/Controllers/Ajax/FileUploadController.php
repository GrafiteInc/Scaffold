<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\FileUploadRequest;
use App\Http\Requests\ImageUploadRequest;
use App\Models\Upload;
use App\Services\UploadService;

class FileUploadController extends Controller
{
    public function __construct(public UploadService $service) {}

    public function upload(FileUploadRequest $request)
    {
        $uploads = collect($request->file('file'))
            ->map(fn ($file) => $this->service->store($request->user(), $file));

        return response()->json([
            'data' => [
                'success' => true,
                'files' => $uploads->map(fn (Upload $upload) => [
                    'name' => $upload->name,
                    'url' => $upload->url(),
                ])->values(),
            ],
        ]);
    }

    public function uploadImage(ImageUploadRequest $request)
    {
        $upload = $this->service->store($request->user(), $request->file('image'));

        return response()->json([
            'success' => true,
            'file' => [
                'url' => $upload->url(),
            ],
        ]);
    }
}
