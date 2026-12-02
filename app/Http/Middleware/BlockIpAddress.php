<?php

namespace App\Http\Middleware;

use App\Models\BlockedIp;
use App\Models\IpWhitelist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockIpAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('ip-blocking.enabled')) {
            return $next($request);
        }

        $ip = (string) ($request->ip() ?? '');

        if ($ip === '' || $this->isWhitelisted($ip)) {
            return $next($request);
        }

        $blocked = BlockedIp::query()
            ->active()                    // is_active + belum kedaluwarsa
            ->where('ip_address', $ip)    // kolom unique -> indeks dipakai
            ->first();

        if (! $blocked) {
            return $next($request);
        }

        $blocked->registerHit();          // bukti trafik yang tertahan

        abort(403, 'Akses dari alamat IP Anda diblokir. Hubungi administrator.');
    }

    protected function isWhitelisted(string $ip): bool
    {
        if (in_array($ip, (array) config('ip-blocking.whitelist', []), true)) {
            return true;
        }

        // Daftar putih yang dikelola admin dari panel Blocked IPs.
        return in_array($ip, IpWhitelist::addresses(), true);
    }
}
