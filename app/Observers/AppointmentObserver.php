<?php

namespace App\Observers;

use App\Models\Appointment;
use App\Notifications\NewAppointmentCreated;
use App\Services\GoogleCalendarService;
use App\Support\AdminNotifications;
use Throwable;

class AppointmentObserver
{
    public function created(Appointment $appointment): void
    {
        AdminNotifications::send(new NewAppointmentCreated($appointment));

        $this->syncCalendar($appointment);
    }

    public function updated(Appointment $appointment): void
    {
        if ($appointment->wasChanged([
            'status',
            'appointment_at',
            'first_name',
            'last_name',
            'email',
            'phone',
            'message',
            'program_plan_name',
            'google_meet_link',
        ])) {
            $this->syncCalendar($appointment);
        }
    }

    public function deleted(Appointment $appointment): void
    {
        try {
            app(GoogleCalendarService::class)->remove($appointment->google_calendar_event_id);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function syncCalendar(Appointment $appointment): void
    {
        try {
            app(GoogleCalendarService::class)->sync($appointment);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
