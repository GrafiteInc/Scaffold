<?php

namespace Tests\Feature\Controllers\Admin;

use App\Http\Middleware\Permissions;
use App\Http\Middleware\Roles;
use App\Jobs\RestoreArchive;
use App\Models\Activity;
use App\Models\Role;
use App\Models\User;
use App\Services\ArchiveService;
use Grafite\Archive\Concerns\Archiveable;
use Grafite\Archive\Services\ArchiveManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ArchivesControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['archive.disk' => 'local']);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');

        parent::tearDown();
    }

    protected function archive(array $options = [], string $model = Activity::class): string
    {
        return basename(app(ArchiveManager::class)->archive($model, $options)['path']);
    }

    protected function activities(int $count): void
    {
        foreach (range(1, $count) as $number) {
            Activity::create([
                'user_id' => $this->user->id,
                'description' => "Did thing {$number}",
                'request' => ['method' => 'POST', 'payload' => ['name' => 'Zoë "quoted"']],
            ]);
        }
    }

    public function test_index_lists_archives()
    {
        $this->get(route('admin.archives.index'))->assertOk()->assertSee('No archives yet');

        $this->activities(2);
        $file = $this->archive();
        Storage::disk('local')->put('archives/notes.txt', 'not an archive');
        Storage::disk('local')->put('archives/broken-20260101000000.archive.enc', 'garbage');

        $this->get(route('admin.archives.index'))
            ->assertOk()
            ->assertSee($file)
            ->assertSee('contains invalid JSON')
            ->assertDontSee('notes.txt');
    }

    public function test_show_pages_through_the_records()
    {
        $this->activities(26);
        $file = $this->archive();

        $this->get(route('admin.archives.show', $file))
            ->assertOk()
            ->assertSee('Did thing 25')
            ->assertDontSee('Did thing 26');

        $this->get(route('admin.archives.show', [$file, 'page' => 2]))
            ->assertOk()
            ->assertSee('Did thing 26')
            ->assertDontSee('Did thing 25');
    }

    public function test_only_files_in_the_archive_folder_can_be_opened()
    {
        Storage::disk('local')->put('secret-20260101000000.archive.jsonl', '{}');

        $this->get('/admin/archives/secret-20260101000000.archive.jsonl')->assertNotFound();
        $this->get('/admin/archives/..%2Fsecret-20260101000000.archive.jsonl')->assertNotFound();
        $this->get('/admin/archives/.env')->assertNotFound();
    }

    public function test_archives_of_models_that_are_not_listed_are_refused()
    {
        $this->activities(1);
        $file = $this->archive();
        config(['archive.models' => []]);
        Bus::fake();

        $this->get(route('admin.archives.show', $file))
            ->assertRedirect(route('admin.archives.index'))
            ->assertSessionHasErrors();
        $this->post(route('admin.archives.restore', $file))->assertSessionHasErrors();

        Bus::assertNothingDispatched();
    }

    public function test_restore_is_queued()
    {
        $this->activities(1);
        $file = $this->archive();
        Bus::fake();

        $this->post(route('admin.archives.restore', $file))->assertSessionHasNoErrors();

        Bus::assertDispatched(RestoreArchive::class, fn ($job) => $job->file === $file && $job->user->is($this->user));
    }

    public function test_restore_puts_back_missing_rows_exactly_and_leaves_the_rest()
    {
        config(['app.timezone' => 'America/Toronto']);
        date_default_timezone_set('America/Toronto');
        Carbon::setTestNow('2026-01-02 03:04:05');
        $this->activities(3);
        $before = DB::table('activities')->orderBy('id')->get();
        $file = $this->archive();

        Activity::where('id', '!=', $before[2]->id)->delete();
        Activity::whereKey($before[2]->id)->update(['description' => 'Changed since']);

        $result = app(ArchiveService::class)->restore($file);

        $this->assertSame(['restored' => 2, 'existing' => 1, 'failed' => 0], $result);
        $after = DB::table('activities')->orderBy('id')->get();
        $this->assertEquals($before[0], $after[0]);
        $this->assertEquals($before[1], $after[1]);
        $this->assertSame('Changed since', $after[2]->description);

        $this->assertSame(['restored' => 0, 'existing' => 3, 'failed' => 0], app(ArchiveService::class)->restore($file));
    }

    public function test_rows_the_database_refuses_do_not_hold_back_the_rest()
    {
        $this->activities(2);
        $file = $this->archive(['encrypt' => false]);
        Activity::query()->delete();
        $contents = Storage::disk('local')->get("archives/{$file}");
        Storage::disk('local')->put("archives/{$file}", str_replace('"Did thing 2"', 'null', $contents));

        (new RestoreArchive($file, $this->user))->handle(app(ArchiveService::class));

        $this->assertDatabaseHas('activities', ['description' => 'Did thing 1', 'user_id' => $this->user->id]);
        $this->assertStringContainsString(
            '1 restored, 0 already there, 1 could not be restored',
            $this->user->notifications()->sole()->data['message']
        );
    }

    public function test_a_damaged_archive_restores_nothing()
    {
        config(['archive.query.chunk_size' => 1]);
        $this->activities(3);
        $file = $this->archive();
        $lines = explode("\n", trim(Storage::disk('local')->get("archives/{$file}")));
        Storage::disk('local')->put("archives/{$file}", implode("\n", array_slice($lines, 0, 3)));
        Activity::query()->delete();

        try {
            app(ArchiveService::class)->restore($file);
            $this->fail('A cut-off archive should be refused.');
        } catch (RuntimeException) {
            $this->assertSame(0, Activity::count());
        }
    }

    public function test_a_model_with_hidden_columns_can_be_viewed_but_not_restored()
    {
        config(['archive.models' => [ArchivedUser::class]]);
        $file = $this->archive(model: ArchivedUser::class);
        Bus::fake();

        $this->get(route('admin.archives.show', $file))->assertOk()->assertSee('hidden fields: password');
        $this->post(route('admin.archives.restore', $file))->assertSessionHasErrors();

        Bus::assertNothingDispatched();
        $this->expectException(RuntimeException::class);
        app(ArchiveService::class)->restore($file);
    }

    public function test_viewing_and_restoring_have_their_own_permissions()
    {
        $this->activities(1);
        $file = $this->archive();
        $role = Role::factory()->create(['name' => 'support', 'permissions' => ['archives.view']]);
        $support = User::factory()->create();
        $support->roles()->attach($role);
        Bus::fake();

        // Only the permissions are under test, not the admin area's role.
        $this->app->forgetInstance(Permissions::class);
        $this->withoutMiddleware(Roles::class)->actingAs($support);

        $this->get(route('admin.archives.show', $file))->assertOk()->assertDontSee('Restore');
        $this->post(route('admin.archives.restore', $file))->assertUnauthorized();
        Bus::assertNothingDispatched();

        $role->update(['permissions' => []]);
        $this->actingAs($support->fresh());

        $this->get(route('admin.archives.index'))->assertUnauthorized();
        $this->get(route('admin.archives.show', $file))->assertUnauthorized();
    }

    /**
     * `optimize` runs it in every deploy, and a package's missing views folder breaks it.
     */
    public function test_views_can_be_cached()
    {
        $hints = app('view')->getFinder()->getHints();

        foreach (array_merge(...array_values($hints)) as $folder) {
            $this->assertDirectoryExists($folder);
        }
    }
}

class ArchivedUser extends User
{
    use Archiveable;

    protected $table = 'users';

    protected $hidden = ['password'];
}
