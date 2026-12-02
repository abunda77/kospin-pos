<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class ActivityLog extends Model
{
    // Log bersifat append-only.
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'user_name', 'method', 'url', 'route_name',
        'status_code', 'ip_address', 'user_agent', 'referer',
        'duration_ms', 'error', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $query) use ($term) {
            $query->where('ip_address', 'like', "%{$term}%")
                ->orWhere('url', 'like', "%{$term}%")
                ->orWhere('user_name', 'like', "%{$term}%");
        });
    }

    public function scopeFilterStatus(Builder $query, ?string $group): Builder
    {
        return match ($group) {
            'success' => $query->whereBetween('status_code', [200, 299]),
            'redirect' => $query->whereBetween('status_code', [300, 399]),
            'client_error' => $query->whereBetween('status_code', [400, 499]),
            'server_error' => $query->where('status_code', '>=', 500),
            default => $query,
        };
    }

    public static function statusColor(int $statusCode): string
    {
        return match (true) {
            $statusCode >= 500 => 'danger',
            $statusCode >= 400 => 'warning',
            $statusCode >= 300 => 'info',
            default => 'success',
        };
    }

    /**
     * Kandidat blokir: IP dengan response 4xx/5xx terbanyak pada rentang waktu.
     * Hanya saran; tidak pernah memblokir otomatis.
     *
     * @return Builder<self>
     */
    public static function candidateQuery(): Builder
    {
        $hours = (int) config('ip-blocking.candidate_window_hours', 24);
        $minimum = (int) config('ip-blocking.candidate_min_failures', 5);

        return static::query()
            // max(id) dipakai sebagai primary key baris agregat agar tabel Filament stabil.
            ->selectRaw('max(id) as id, ip_address, count(*) as failures, max(created_at) as last_seen')
            ->where('status_code', '>=', 400)
            ->where('created_at', '>=', Carbon::now()->subHours($hours))
            ->whereNotIn('ip_address', BlockedIp::query()->select('ip_address'))
            ->whereNotIn('ip_address', IpWhitelist::query()->select('ip_address'))
            ->groupBy('ip_address')
            ->havingRaw('count(*) >= ?', [$minimum])
            ->orderByDesc('failures')
            ->limit((int) config('ip-blocking.candidate_limit', 10));
    }
}
