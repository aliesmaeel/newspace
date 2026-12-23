<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    public const STATUS_PENDING = 'pending';
    public const ACTIVE_STATUSES = ['active', 'trialing'];

    /** Days of slack after the period end, in case the renewal webhook is late. */
    private const RENEWAL_GRACE_DAYS = 3;

    protected $fillable = [
        'user_id',
        'subscription_plan_id',
        'status',
        'stripe_customer_id',
        'stripe_subscription_id',
        'stripe_checkout_session_id',
        'started_at',
        'current_period_end',
        'cancel_at_period_end',
        'shipping_name',
        'address_line1',
        'address_line2',
        'city',
        'postal_code',
        'country',
        'shipping_phone',
        'address_confirmed_at',
        'journal_sent_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'current_period_end' => 'datetime',
        'cancel_at_period_end' => 'boolean',
        'journal_sent_at' => 'datetime',
        'address_confirmed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function coachingSessions(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE_STATUSES)
            ->where(function (Builder $q): void {
                $q->whereNull('current_period_end')
                    ->orWhere(function (Builder $q): void {
                        $q->where('cancel_at_period_end', false)
                            ->where('current_period_end', '>', now()->subDays(self::RENEWAL_GRACE_DAYS));
                    })
                    ->orWhere('current_period_end', '>', now());
            });
    }

    public function isActive(): bool
    {
        if (! in_array($this->status, self::ACTIVE_STATUSES, true)) {
            return false;
        }

        if ($this->current_period_end === null) {
            return true;
        }

        $end = $this->cancel_at_period_end
            ? $this->current_period_end
            : $this->current_period_end->copy()->addDays(self::RENEWAL_GRACE_DAYS);

        return $end->isFuture();
    }

    /**
     * The 12-month window, counted from the first activation, that contains $date.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface} start (inclusive), end (exclusive)
     */
    public function coachingYear(CarbonInterface $date): array
    {
        $anchor = ($this->started_at ?? now())->copy()->startOfDay();
        $years = 0;
        while ($anchor->copy()->addYearsNoOverflow($years + 1)->lte($date)) {
            $years++;
        }

        return [$anchor->copy()->addYearsNoOverflow($years), $anchor->copy()->addYearsNoOverflow($years + 1)];
    }

    public function coachingSessionsUsed(CarbonInterface $date): int
    {
        [$from, $to] = $this->coachingYear($date);

        return $this->coachingSessions()
            ->where('status', '!=', Appointment::STATUS_REJECTED)
            ->where('appointment_at', '>=', $from)
            ->where('appointment_at', '<', $to)
            ->count();
    }

    public function formattedAddress(): string
    {
        return implode(', ', array_filter([
            $this->shipping_name,
            $this->address_line1,
            $this->address_line2,
            $this->city,
            $this->postal_code,
            $this->country,
        ]));
    }
}
