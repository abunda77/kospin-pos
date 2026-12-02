<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedIp extends Model
{
    use HasUuids;

    protected $fillable = [
        'ip_address',
        'reason',
        'blocked_by',
        'blocked_by_name',
        'blocked_until',
        'is_active',
        'hits',
        'last_hit_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'hits' => 'integer',
            'blocked_until' => 'datetime',
            'last_hit_at' => 'datetime',
        ];
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /** Hanya entri yang benar-benar menolak request saat ini. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $query) {
                $query->whereNull('blocked_until')
                    ->orWhere('blocked_until', '>', now());
            });
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $query) use ($term) {
            $query->where('ip_address', 'like', "%{$term}%")
                ->orWhere('reason', 'like', "%{$term}%")
                ->orWhere('blocked_by_name', 'like', "%{$term}%");
        });
    }

    /** Filter dropdown: active / expired / inactive. */
    public function scopeFilterState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            'active' => $query->active(),
            'expired' => $query->where('is_active', true)
                ->whereNotNull('blocked_until')
                ->where('blocked_until', '<=', now()),
            'inactive' => $query->where('is_active', false),
            default => $query,
        };
    }

    public function isExpired(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isPast();
    }

    public function isCurrentlyBlocking(): bool
    {
        return $this->is_active && ! $this->isExpired();
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'Nonaktif',
            $this->isExpired() => 'Kedaluwarsa',
            $this->blocked_until !== null => 'Aktif (sementara)',
            default => 'Aktif (permanen)',
        };
    }

    public function statusColor(): string
    {
        return match (true) {
            ! $this->is_active => 'gray',
            $this->isExpired() => 'warning',
            $this->blocked_until !== null => 'info',
            default => 'danger',
        };
    }

    /** Dipanggil middleware setiap kali request ditolak. */
    public function registerHit(): void
    {
        $this->increment('hits', 1, ['last_hit_at' => now()]);
    }
}
