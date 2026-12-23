<?php

namespace App\Notifications;

use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use Illuminate\Notifications\Notification;

class NewSubscriberCreated extends Notification
{
    public function __construct(private Subscription $subscription) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $this->subscription->loadMissing('user');
        $name = $this->subscription->user?->name ?: 'A subscriber';

        return [
            'title' => 'New subscriber',
            'body' => "{$name} started a subscription.",
            'status' => 'success',
            'duration' => 'persistent',
            'format' => 'filament',
            'subscription_id' => $this->subscription->id,
            'actions' => [
                [
                    'name' => 'view',
                    'label' => 'View subscribers',
                    'url' => SubscriptionResource::getUrl('index'),
                    'markAsRead' => true,
                ],
            ],
        ];
    }
}
