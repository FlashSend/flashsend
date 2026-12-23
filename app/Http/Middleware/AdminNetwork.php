<?php

namespace App\Http\Middleware;

use App\Services\Admin\CloudflareAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Da dove si può aprire l'area admin, login compreso: IP ammessi (ADMIN_ALLOWED_IPS) e
 * Cloudflare Access (ADMIN_ACCESS_*). Chi non passa vede un 404, come se l'area non esistesse.
 */
class AdminNetwork
{
    public function __construct(private readonly CloudflareAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('admin.allowed_ips');
        abort_if($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed), 404);

        if (CloudflareAccess::misconfigured()) {
            Log::error('Area admin chiusa: ADMIN_ACCESS_TEAM_DOMAIN e ADMIN_ACCESS_AUD vanno impostati entrambi.');
            abort(404);
        }
        abort_if(CloudflareAccess::enabled() && ! $this->access->allows($request), 404);

        return $next($request);
    }
}
