<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'name',
        'description',
        'price_cents',
        'billing_interval_months',
        'coaching_sessions_per_year',
        'stripe_product_id',
        'stripe_price_id',
        'is_active',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'billing_interval_months' => 'integer',
        'coaching_sessions_per_year' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // A Stripe price is immutable, so a changed amount or interval needs a new sync.
        static::updating(function (SubscriptionPlan $plan): void {
            if ($plan->isDirty(['price_cents', 'billing_interval_months']) && ! $plan->isDirty('stripe_price_id')) {
                $plan->stripe_price_id = null;
            }
        });
    }

    public static function current(): ?self
    {
        return static::query()->where('is_active', true)->orderBy('id')->first();
    }

    public function isPurchasable(): bool
    {
        return $this->is_active && $this->price_cents >= 100 && filled($this->stripe_price_id);
    }

    public function priceLabel(): ?string
    {
        if ($this->price_cents < 100) {
            return null;
        }

        $period = match ($this->billing_interval_months) {
            1 => 'month',
            12 => 'year',
            default => "{$this->billing_interval_months} months",
        };

        return Money::formatCents($this->price_cents) . " / {$period}";
    }
}
