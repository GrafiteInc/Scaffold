<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnnouncementRequest;
use App\Jobs\SendAnnouncement;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    /**
     * Show the form for writing an announcement.
     *
     * @return View
     */
    public function create()
    {
        return view('admin.announcements.create');
    }

    /**
     * Queue an announcement to every user.
     *
     * @return RedirectResponse
     */
    public function store(AnnouncementRequest $request)
    {
        SendAnnouncement::dispatch($request->validated('message'));

        return redirect()->route('admin.announcements.create')->with('message', 'Your announcement is on its way to everyone.');
    }
}
