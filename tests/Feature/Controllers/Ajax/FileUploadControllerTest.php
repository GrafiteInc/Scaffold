<?php

namespace Tests\Feature\Controllers\Ajax;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadControllerTest extends TestCase
{
    public function test_file_upload()
    {
        Storage::fake();

        $file = UploadedFile::fake()->image('avatar.jpg');

        $response = $this->post(route('ajax.files-upload'), [
            'file' => [$file],
        ]);

        $response->assertJson([
            'data' => [
                'success' => true,
            ],
        ]);

        $response->assertOk();
        Storage::assertExists('public/uploads/'.$file->hashName());
    }

    public function test_image_upload()
    {
        Storage::fake();

        $file = UploadedFile::fake()->image('avatar.jpg');

        $response = $this->post(route('ajax.image-upload'), [
            'image' => $file,
        ]);

        $response->assertJson([
            'success' => true,
        ]);

        $response->assertOk();
        Storage::assertExists('public/uploads/'.$file->hashName());
    }

    public function test_file_upload_over_the_upload_limit_is_rejected()
    {
        Storage::fake();

        $response = $this->post(route('ajax.files-upload'), [
            'file' => [UploadedFile::fake()->create('report.pdf', 10241)],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('file.0');
        $this->assertEmpty(Storage::allFiles('public/uploads'));
    }

    public function test_file_upload_requires_files()
    {
        $response = $this->post(route('ajax.files-upload'), []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('file');
    }

    public function test_image_upload_over_the_upload_limit_is_rejected()
    {
        Storage::fake();

        $response = $this->post(route('ajax.image-upload'), [
            'image' => UploadedFile::fake()->image('photo.jpg')->size(10241),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('image');
        $this->assertEmpty(Storage::allFiles('public/uploads'));
    }

    public function test_image_upload_rejects_non_images()
    {
        Storage::fake();

        $response = $this->post(route('ajax.image-upload'), [
            'image' => UploadedFile::fake()->create('notes.pdf', 10),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('image');
    }
}
