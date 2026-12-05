<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Database-only delivery shares the assignment transaction and rolls back with it. */
class WorkAssignmentChanged extends Notification
{
    public function __construct(public readonly array $details) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->details;
    }
}
