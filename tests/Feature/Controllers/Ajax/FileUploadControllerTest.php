<?php

namespace Tests\Feature\Controllers\Ajax;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $upload = Upload::sole();
        $this->assertSame($this->user->id, $upload->user_id);
        $this->assertSame('avatar.jpg', $upload->name);
        $this->assertSame('uploads/'.$this->user->id.'/'.$file->hashName(), $upload->path);
        $this->assertSame($upload->url(), $response->json('data.files.0.url'));
        Storage::assertExists($upload->path);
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

        $upload = Upload::sole();
        $this->assertSame($upload->url(), $response->json('file.url'));
        Storage::assertExists($upload->path);
    }

    public function test_file_upload_over_the_upload_limit_is_rejected()
    {
        Storage::fake();

        $response = $this->post(route('ajax.files-upload'), [
            'file' => [UploadedFile::fake()->create('report.pdf', 10241)],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('file.0');
        $this->assertEmpty(Storage::allFiles());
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
        $this->assertEmpty(Storage::allFiles());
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

    public static function dangerousFiles(): array
    {
        return [
            'php' => ['shell.php', '<?php echo 1;'],
            'html' => ['page.html', '<html><script>alert(1)</script></html>'],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html named as an image' => ['photo.jpg', '<html><script>alert(1)</script></html>'],
            'text named as php' => ['notes.php', 'just some text'],
        ];
    }

    /**
     * UploadedFile::fake() reports a type from the file's name. This one is
     * inspected like a real upload.
     */
    protected function realFile(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, null, null, true);
    }

    #[DataProvider('dangerousFiles')]
    public function test_types_off_the_allowlist_are_rejected(string $name, string $contents)
    {
        Storage::fake();

        $this->post(route('ajax.files-upload'), [
            'file' => [$this->realFile($name, $contents)],
        ])->assertUnprocessable()->assertJsonValidationErrors('file.0');

        $this->post(route('ajax.image-upload'), [
            'image' => $this->realFile($name, $contents),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertEmpty(Storage::allFiles());
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_too_many_files_are_rejected()
    {
        Storage::fake();

        $this->post(route('ajax.files-upload'), [
            'file' => array_map(fn ($i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 11)),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_only_the_owner_can_open_an_upload()
    {
        Storage::fake();

        $this->post(route('ajax.image-upload'), ['image' => UploadedFile::fake()->image('photo.jpg')]);
        $upload = Upload::sole();

        $response = $this->get($upload->url())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));

        $this->actingAs(User::factory()->create())->get($upload->url())->assertNotFound();

        auth()->logout();
        $this->get($upload->url())->assertRedirect(route('login'));
    }

    public function test_other_types_are_downloaded_not_displayed()
    {
        Storage::fake();

        $this->post(route('ajax.files-upload'), [
            'file' => [UploadedFile::fake()->createWithContent('notes.txt', 'just some text')],
        ])->assertOk();

        $response = $this->get(Upload::sole()->url())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_deleting_a_user_deletes_their_files()
    {
        Storage::fake();

        $this->post(route('ajax.image-upload'), ['image' => UploadedFile::fake()->image('photo.jpg')]);
        $this->assertCount(1, Storage::allFiles());

        $this->user->delete();

        $this->assertEmpty(Storage::allFiles());
        $this->assertDatabaseCount('uploads', 0);
    }
}
