<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceFeed;
use Illuminate\Http\Request;

class WorkspaceFeedController extends Controller
{
    public function __invoke(Request $request, WorkspaceFeed $feed)
    {
        $request->validate(['notifications_version' => 'nullable|string|size:64']);
        $workVersion = $feed->workVersion($request->user());
        $notifications = $feed->notifications($request->user());
        $payload = ['viewer_id' => (int) $request->user()->id, 'work_version' => $workVersion, 'notifications_version' => $notifications['notificationVersion'], 'unread_count' => $notifications['unreadCount']];
        if ($request->query('notifications_version') !== $notifications['notificationVersion']) {
            $payload['notifications_html'] = view('notifications.dropdown', $notifications)->render();
        }

        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
