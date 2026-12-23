<?php

namespace App\Notifications;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class NewAppointmentCreated extends Notification
{
    public function __construct(private Appointment $appointment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $name = trim("{$this->appointment->first_name} {$this->appointment->last_name}");
        $program = $this->appointment->program_plan_name ?: 'an appointment';

        return [
            'title' => 'New appointment received',
            'body' => "{$name} booked {$program}.",
            'status' => 'success',
            'duration' => 'persistent',
            'format' => 'filament',
            'appointment_id' => $this->appointment->id,
            'actions' => [
                [
                    'name' => 'view',
                    'label' => 'View appointment',
                    'url' => AppointmentResource::getUrl('edit', ['record' => $this->appointment]),
                    'markAsRead' => true,
                ],
            ],
        ];
    }
}
