<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\UploadService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadsController extends Controller
{
    public function __construct(public UploadService $service) {}

    /**
     * Serve an uploaded file to the user who uploaded it.
     */
    public function show(Request $request, Upload $upload): StreamedResponse
    {
        abort_unless((int) $upload->user_id === (int) $request->user()->id, 404);

        return $this->service->response($upload);
    }
}
