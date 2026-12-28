<?php

namespace App\Http\Controllers;

use App\Support\NotificationLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /**
     * Show the notifications of the user, latest first.
     */
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(20),
        ]);
    }

    /**
     * Mark one notification as read and open the page it is about.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        // Only the notifications of the user, so an id of someone else is not found.
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        if (! NotificationLink::allows($request->user(), $notification)) {
            return redirect()->route('notifications.index')->with('error', 'Anda tidak punya akses lagi ke halaman ini.');
        }

        $link = NotificationLink::for($notification);

        if ($link !== null) {
            return redirect()->to($link);
        }

        $redirect = redirect()->route('notifications.index');

        return isset($notification->data['event_id'])
            ? $redirect->with('error', 'Kegiatan ini sudah tidak ada.')
            : $redirect;
    }

    /**
     * Mark every notification of the user as read.
     */
    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->markNotificationsAsRead();

        return redirect()->route('notifications.index')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
