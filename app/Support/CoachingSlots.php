<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\BookingUnavailability;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Coaching sessions last one hour, start on the hour, and are each followed by
 * a one-hour break for the coach.
 */
final class CoachingSlots
{
    private const SESSION_MINUTES = 60;

    private const BUFFER_MINUTES = 60;

    /**
     * @return list<string> "10:00 AM" … "5:00 PM"
     */
    public static function labels(): array
    {
        return array_values(array_filter(
            BookingTimeSlots::labels(),
            fn (string $label): bool => str_contains($label, ':00 '),
        ));
    }

    /**
     * @return list<array{time: string, available: bool}>
     */
    public static function forDate(string $dateYmd): array
    {
        $appointments = self::appointmentsOn($dateYmd);
        $blocked = BookingUnavailability::blockedSlotLabelsForDate($dateYmd);
        $block = self::SESSION_MINUTES + self::BUFFER_MINUTES;

        return array_map(function (string $label) use ($dateYmd, $appointments, $blocked, $block): array {
            $start = self::at($dateYmd, $label);

            $adminBusy = in_array($label, $blocked, true)
                || in_array($start->copy()->addMinutes(30)->format('g:i A'), $blocked, true);

            $googleBusy = app(GoogleCalendarService::class)->overlaps($start, self::SESSION_MINUTES);

            $clash = $googleBusy || $appointments->contains(function (Appointment $other) use ($start, $block): bool {
                // Another coaching session needs a break on whichever side comes second.
                $earliest = $other->subscription_id !== null
                    ? $start->copy()->subMinutes($block)
                    : $start->copy()->subMinute();

                return $other->appointment_at->gt($earliest)
                    && $other->appointment_at->lt($start->copy()->addMinutes($block));
            });

            return ['time' => $label, 'available' => $start->isFuture() && ! $adminBusy && ! $clash];
        }, self::labels());
    }

    public static function isAvailable(string $dateYmd, string $label): bool
    {
        return collect(self::forDate($dateYmd))->contains(
            fn (array $slot): bool => $slot['time'] === $label && $slot['available'],
        );
    }

    /**
     * Half-hour slots the public booking page must not offer, because a coaching
     * session or its break occupies them.
     *
     * @return list<string>
     */
    public static function blockedBookingLabels(string $dateYmd): array
    {
        $coaching = self::appointmentsOn($dateYmd)->whereNotNull('subscription_id');

        return array_values(array_filter(BookingTimeSlots::labels(), function (string $label) use ($dateYmd, $coaching): bool {
            $start = self::at($dateYmd, $label);

            return $coaching->contains(function (Appointment $session) use ($start): bool {
                $from = $session->appointment_at;

                return $start->gte($from)
                    && $start->lt($from->copy()->addMinutes(self::SESSION_MINUTES + self::BUFFER_MINUTES));
            });
        }));
    }

    public static function at(string $dateYmd, string $label): Carbon
    {
        return Carbon::createFromFormat('Y-m-d g:i A', "{$dateYmd} {$label}")->startOfMinute();
    }

    private static function appointmentsOn(string $dateYmd): Collection
    {
        return Appointment::query()->holdingSlot()->whereDate('appointment_date', $dateYmd)->get();
    }
}
