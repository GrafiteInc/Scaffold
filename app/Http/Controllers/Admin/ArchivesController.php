<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RestoreArchive;
use App\Services\ArchiveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ArchivesController extends Controller
{
    public function __construct(public ArchiveService $service) {}

    public function index(): View
    {
        return view('admin.archives.index')->with([
            'archives' => $this->service->paginate(),
        ]);
    }

    /**
     * An archive's records.
     */
    public function show(string $archive): View|RedirectResponse
    {
        abort_unless($this->service->exists($archive), 404);

        try {
            return view('admin.archives.show')->with([
                'archive' => $this->service->describe($archive),
                'records' => $this->service->records($archive),
            ]);
        } catch (RuntimeException $exception) {
            return redirect()->route('admin.archives.index')->withErrors("{$archive} can't be read: {$exception->getMessage()}");
        }
    }

    /**
     * Queue putting an archive's missing records back.
     */
    public function restore(Request $request, string $archive): RedirectResponse
    {
        abort_unless($this->service->exists($archive), 404);

        $details = $this->service->describe($archive);

        if ($problem = $details['error'] ?? $details['restore_problem']) {
            return redirect()->back()->withErrors("{$archive} can't be restored. {$problem}");
        }

        RestoreArchive::dispatch($archive, $request->user());

        return redirect()->back()->withMessage('Restoring the archive. You will get a notification when it is done.');
    }
}
