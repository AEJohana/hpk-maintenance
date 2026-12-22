<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class MachineStandby extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'trnks_machine_standbys';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'machine_id' => 'integer',
        'set_by' => 'integer',
        'resumed_by' => 'integer',
        'verified_by' => 'integer',
        'started_on' => 'date',
        'ended_on' => 'date',
        'resumed_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function setter()
    {
        return $this->belongsTo(User::class, 'set_by');
    }

    public function resumer()
    {
        return $this->belongsTo(User::class, 'resumed_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->where('verification_status', '!=', self::STATUS_CANCELLED);
    }

    public function scopeOngoing(Builder $query): Builder
    {
        return $query->notCancelled()->whereNull('ended_on');
    }

    public function scopeActiveOn(Builder $query, Carbon|string $date): Builder
    {
        $day = $date instanceof Carbon ? $date->toDateString() : (string) $date;

        return $query->notCancelled()
            ->whereDate('started_on', '<=', $day)
            ->where(function (Builder $q) use ($day) {
                $q->whereNull('ended_on')
                    ->orWhereDate('ended_on', '>=', $day);
            });
    }

    public function coversDate(Carbon $date): bool
    {
        if ($this->verification_status === self::STATUS_CANCELLED) {
            return false;
        }

        $day = $date->copy()->startOfDay();
        if (! $this->started_on || $this->started_on->copy()->startOfDay()->gt($day)) {
            return false;
        }

        if ($this->ended_on && $this->ended_on->copy()->startOfDay()->lt($day)) {
            return false;
        }

        return true;
    }

    public function isPendingVerification(): bool
    {
        return $this->verification_status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return match ($this->verification_status) {
            self::STATUS_VERIFIED => 'Terverifikasi',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => 'Menunggu Verifikasi',
        };
    }
}
