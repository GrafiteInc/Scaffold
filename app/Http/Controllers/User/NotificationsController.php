<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return View|RedirectResponse
     */
    public function index(Request $request)
    {
        $notifications = $request->user()->notifications()->latest('standard_id')->paginate(25);

        // Deleting the only notification on the last page leads back to a page that's gone.
        if ($notifications->isEmpty() && $notifications->currentPage() > 1) {
            return redirect($notifications->url($notifications->lastPage()));
        }

        return view('user.notifications.index')->with(compact('notifications'));
    }

    /**
     * Display the specified resource.
     *
     * @param  string  $notification
     * @return RedirectResponse
     */
    public function read(Request $request, $notification)
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return redirect()->back()->withMessage('Marked as read');
    }

    /**
     * Delete a notfication.
     *
     * @param  string  $notification
     * @return RedirectResponse
     */
    public function delete(Request $request, $notification)
    {
        $request->user()->notifications()->findOrFail($notification)->delete();

        return redirect()->back()->withMessage('Deleted notification');
    }

    /**
     * Delete all notfications for a user.
     *
     * @return RedirectResponse
     */
    public function deleteAll(Request $request)
    {
        $request->user()->notifications()->delete();

        return redirect()->back()->withMessage('Deleted all notifications');
    }
}
