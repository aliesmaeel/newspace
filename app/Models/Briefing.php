<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Briefing extends Model
{
    protected static function booted(): void
    {
        static::creating(function (): void {
            if (static::query()->exists()) {
                throw ValidationException::withMessages([
                    'title' => 'There is only one briefing. Edit the existing one.',
                ]);
            }
        });

        static::updating(function (Briefing $briefing): void {
            if ($briefing->isDirty(['title', 'briefing_month', 'link_url', 'body', 'is_published'])) {
                $briefing->emailed_at = null;
            }
        });
    }

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    protected $fillable = [
        'title',
        'briefing_month',
        'link_url',
        'body',
        'is_published',
        'emailed_at',
    ];

    protected $casts = [
        'briefing_month' => 'date',
        'is_published' => 'boolean',
        'emailed_at' => 'datetime',
    ];
}
