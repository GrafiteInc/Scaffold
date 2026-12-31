<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RetryFailedJobs;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QueueController extends Controller
{
    /**
     * Display queue status and failed jobs.
     */
    public function index(): View|RedirectResponse
    {
        $schema = DB::connection()->getSchemaBuilder();

        $queuedJobsCount = $schema->hasTable('jobs')
            ? DB::table('jobs')->count()
            : 0;
        $queuedJobs = $schema->hasTable('jobs')
            ? DB::table('jobs')
                ->select('id', 'queue', 'payload->displayName as display_name')
                ->orderBy('id')
                ->limit(10)
                ->get()
            : collect();

        $failedJobs = $schema->hasTable('failed_jobs') ? $this->failedJobs() : null;

        // Deleting the only job on the last page leads back to a page that's gone.
        if ($failedJobs?->isEmpty() && $failedJobs->currentPage() > 1) {
            return redirect($failedJobs->url($failedJobs->lastPage()));
        }

        return view('admin.queue.index')->with(compact('queuedJobsCount', 'queuedJobs', 'failedJobs'));
    }

    /**
     * Display a failed job with its whole exception.
     *
     * The payload isn't shown: it can hold secrets, such as a password reset link.
     */
    public function show(int $failedJob): View
    {
        abort_unless(DB::connection()->getSchemaBuilder()->hasTable('failed_jobs'), 404);

        $job = DB::table('failed_jobs')
            ->select('id', 'uuid', 'connection', 'queue', 'exception', 'failed_at', 'payload->displayName as display_name')
            ->find($failedJob);

        abort_unless((bool) $job, 404);

        return view('admin.queue.show')->with(compact('job'));
    }

    /**
     * A page of failed jobs, newest first. Payloads and stack traces can be
     * huge, so only what the list shows is read.
     */
    protected function failedJobs(): LengthAwarePaginator
    {
        return DB::table('failed_jobs')
            ->select('id', 'uuid', 'queue', 'failed_at', 'payload->displayName as display_name')
            ->selectRaw('substr(exception, 1, 150) as exception')
            ->orderByDesc('id')
            ->paginate(25, pageName: 'failed_page');
    }

    /**
     * Delete all queued jobs.
     */
    public function destroyAllQueued(): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('jobs')) {
            return redirect()->back()->withErrors('Jobs table is not available.');
        }

        $deletedCount = DB::table('jobs')->delete();

        if (! $deletedCount) {
            return redirect()->back()->withErrors('No queued jobs to delete.');
        }

        return redirect()->back()->with('message', 'Deleted all queued jobs.');
    }

    /**
     * Delete a queued job.
     */
    public function destroyQueued(int $queuedJob): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('jobs')) {
            return redirect()->back()->withErrors('Jobs table is not available.');
        }

        $deleted = DB::table('jobs')->where('id', $queuedJob)->delete();

        if (! $deleted) {
            return redirect()->back()->withErrors('Queued job was not found.');
        }

        return redirect()->back()->with('message', 'Queued job deleted.');
    }

    /**
     * Retry all failed jobs.
     */
    public function retryAll(): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('failed_jobs')) {
            return redirect()->back()->withErrors('Failed jobs table is not available.');
        }

        $lastId = DB::table('failed_jobs')->max('id');

        if (is_null($lastId)) {
            return redirect()->back()->withErrors('No failed jobs to retry.');
        }

        RetryFailedJobs::dispatch((int) $lastId);

        return redirect()->back()->with('message', 'Retrying all failed jobs.');
    }

    /**
     * Delete all failed jobs.
     */
    public function destroyAll(): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('failed_jobs')) {
            return redirect()->back()->withErrors('Failed jobs table is not available.');
        }

        $deletedCount = DB::table('failed_jobs')->delete();

        if (! $deletedCount) {
            return redirect()->back()->withErrors('No failed jobs to delete.');
        }

        return redirect()->back()->with('message', 'Deleted all failed jobs.');
    }

    /**
     * Retry a failed job.
     */
    public function retry(string $failedJobUuid): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('failed_jobs')) {
            return redirect()->back()->withErrors('Failed jobs table is not available.');
        }

        $exists = DB::table('failed_jobs')->where('uuid', $failedJobUuid)->exists();

        if (! $exists) {
            return redirect()->back()->withErrors('Failed job was not found.');
        }

        Artisan::call('queue:retry', [
            'id' => [$failedJobUuid],
        ]);

        return redirect()->route('admin.queue.index', ['failed_page' => 1])->with('message', 'Failed job retry queued.');
    }

    /**
     * Delete a failed job.
     */
    public function destroy(int $failedJob): RedirectResponse
    {
        if (! DB::connection()->getSchemaBuilder()->hasTable('failed_jobs')) {
            return redirect()->back()->withErrors('Failed jobs table is not available.');
        }

        $deleted = DB::table('failed_jobs')->where('id', $failedJob)->delete();

        if (! $deleted) {
            return redirect()->back()->withErrors('Failed job was not found.');
        }

        return redirect()->route('admin.queue.index', ['failed_page' => 1])->with('message', 'Failed job deleted.');
    }
}
