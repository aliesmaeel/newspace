<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Throwable;

class AdminNotifications
{
    public static function send(Notification $notification): void
    {
        try {
            User::query()
                ->where('is_admin', true)
                ->each(function (User $user) use ($notification): void {
                    $user->notify($notification);
                });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
