<?php

namespace App\Http\Middleware;

use App\Services\Affiliate\AffiliateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menangkap parameter ?ref=CODE pada halaman publik (last-click attribution,
 * masa berlaku 30 hari sesuai pengaturan affiliate_settings).
 */
class CaptureReferralCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->filled('ref') && ! $request->is('admin', 'admin/*')) {
            $code = strtoupper(trim((string) $request->query('ref')));
            $existingCookie = strtoupper(trim((string) $request->cookie(AffiliateService::COOKIE_NAME, '')));
            $service = app(AffiliateService::class);
            $affiliate = $service->trackClick($code, (string) $request->ip(), $existingCookie !== '' ? $existingCookie : null);

            if ($affiliate !== null) {
                $days = max(1, (int) $service->settings()->attribution_days);
                Cookie::queue(
                    Cookie::make(
                        name: AffiliateService::COOKIE_NAME,
                        value: $affiliate->referral_code,
                        minutes: $days * 24 * 60,
                        path: '/',
                        domain: null,
                        secure: $request->isSecure(),
                        httpOnly: true,
                        raw: false,
                        sameSite: 'lax',
                    )
                );
            }
        }

        return $next($request);
    }
}
