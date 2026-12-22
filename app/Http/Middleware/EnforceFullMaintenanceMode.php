<?php

namespace App\Http\Middleware;

use App\Models\SiteMaintenanceSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menegakkan Full Maintenance Mode untuk pengunjung publik.
 *
 * Pengecualian wajib agar sistem & transaksi berjalan tetap aman:
 * - Health check (/up)
 * - Callback/webhook pembayaran & fulfillment (/webhooks/*)
 * - Panel Admin (/admin, /admin/*) & admin yang sudah login pada guard 'web'
 */
class EnforceFullMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        // Jalur sistem kritis tidak pernah diblokir oleh Full Maintenance Mode.
        if (
            $request->is('up')
            || $request->is('webhooks/*')
            || $request->is('admin')
            || $request->is('admin/*')
        ) {
            return $next($request);
        }

        $setting = SiteMaintenanceSetting::current();

        if (! $setting->isFullMaintenanceActive()) {
            return $next($request);
        }

        // Admin yang sudah login di panel admin tetap dapat mengakses situs untuk verifikasi.
        if (Auth::guard('web')->check()) {
            return $next($request);
        }

        $headers = [
            'Retry-After' => '300',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ];

        if ($request->expectsJson() || $request->is('checkout', 'checkout/*')) {
            return response()->json([
                'message' => $setting->full_maintenance_message ?: SiteMaintenanceSetting::DEFAULT_MAINTENANCE_MESSAGE,
                'maintenance' => true,
            ], 503, $headers);
        }

        return response()->view('store.maintenance', [
            'setting' => $setting,
        ], 503, $headers);
    }
}
