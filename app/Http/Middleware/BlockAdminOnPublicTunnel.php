<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengaman saat lingkungan LOKAL dibuka ke internet lewat Cloudflare Tunnel.
 *
 * Panel admin di lingkungan lokal memakai akun uji yang kredensialnya ada di repo, jadi
 * /admin tidak boleh terjangkau dari tunnel publik. Request yang datang lewat Cloudflare
 * (header CF-Connecting-IP / CF-Ray ditambahkan edge dan tidak bisa dihilangkan klien)
 * ke /admin dijawab 404. Akses langsung ke 127.0.0.1 (tanpa header itu) tetap normal.
 *
 * Hanya aktif bila APP_ENV=local; produksi tidak terpengaruh. Bisa dimatikan sadar-sadar
 * dengan FAVOR_ALLOW_PUBLIC_ADMIN=true.
 */
class BlockAdminOnPublicTunnel
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('local')
            && !config('security.allow_public_admin')
            && ($request->headers->has('CF-Connecting-IP') || $request->headers->has('CF-Ray'))
            && $request->is('admin', 'admin/*')) {
            abort(404);
        }

        return $next($request);
    }
}
