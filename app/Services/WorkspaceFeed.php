<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkspaceFeed
{
    public function workVersion(User $user): int
    {
        return (int) DB::table('user_work_revisions')->where('user_id', $user->id)->value('version');
    }

    public function notifications(User $user): array
    {
        $unreadCount = $user->unreadNotifications()->count();
        $unreadNotifications = $user->unreadNotifications()->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get();
        $notificationVersion = hash('sha256', json_encode([$unreadCount, $unreadNotifications->map(fn ($n) => [$n->id, $n->data])->all()], JSON_THROW_ON_ERROR));

        return compact('unreadCount', 'unreadNotifications', 'notificationVersion');
    }
}
