<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class AppointmentStatusHistory extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'appointment_status_history';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Appointment status history is append-only.'));
        static::deleting(fn () => throw new LogicException('Appointment status history is append-only.'));
    }
}
