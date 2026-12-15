<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = auth()->user()->notifications()->paginate(30);

        return view('seller.notifications.index', compact('notifications'));
    }

    /** Opening a notification marks it read, then goes to what it's about (only ever our own pages). */
    public function open(string $id)
    {
        $note = auth()->user()->notifications()->findOrFail($id);
        $note->markAsRead();

        $url = (string) ($note->data['url'] ?? '');
        $host = parse_url($url, PHP_URL_HOST);
        $ours = $url !== '' && ($host === null || $host === config('app.domain') || str_ends_with((string) $host, '.'.config('app.domain')));

        return $ours ? redirect()->to($url) : redirect()->route('seller.notifications.index');
    }

    public function markAllRead()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }
}
