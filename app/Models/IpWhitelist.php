<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpWhitelist extends Model
{
    use HasUuids;

    protected $fillable = [
        'ip_address',
        'note',
        'created_by',
        'created_by_name',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Alamat yang selalu diloloskan middleware, di samping daftar di config.
     *
     * @return array<int, string>
     */
    public static function addresses(): array
    {
        return static::query()->pluck('ip_address')->all();
    }
}
