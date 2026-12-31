<?php

namespace Tests\Feature\Controllers;

use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    public function test_dashboard()
    {
        $response = $this->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_dashboard_lists_only_your_latest_images_without_reading_storage()
    {
        Storage::shouldReceive('allFiles')->never();
        Storage::shouldReceive('files')->never();

        $old = Upload::factory()->create(['user_id' => $this->user->id]);
        $latest = Upload::factory()->count(24)->create(['user_id' => $this->user->id]);
        $theirs = Upload::factory()->create();
        $document = Upload::factory()->create([
            'user_id' => $this->user->id,
            'mime_type' => 'application/pdf',
        ]);

        $response = $this->get(route('dashboard'))->assertOk();

        $this->assertEqualsCanonicalizing(
            $latest->pluck('id')->all(),
            $response->viewData('images')->pluck('id')->all(),
        );
        $response->assertSee($latest->first()->url());

        foreach ([$old, $theirs, $document] as $hidden) {
            $response->assertDontSee($hidden->url());
        }
    }

    public function test_an_uploaded_file_name_is_escaped()
    {
        Upload::factory()->create([
            'user_id' => $this->user->id,
            'name' => '<img src=x onerror=alert(1)>.jpg',
        ]);

        $this->get(route('dashboard'))->assertOk()->assertDontSee('<img src=x onerror', false);
    }
}
