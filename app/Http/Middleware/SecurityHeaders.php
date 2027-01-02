<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web.
 *
 * Content-Security-Policy dipasang dua lapis:
 *
 *  1. ENFORCED (tetap seperti sebelumnya): hanya direktif yang aman tanpa
 *     menyentuh perilaku halaman — frame-ancestors, base-uri, object-src,
 *     form-action.
 *  2. REPORT-ONLY (config/security.php): kebijakan yang membatasi script/
 *     style/img/font/connect. Storefront dibuat ketat (script-src 'self' +
 *     nonce, tanpa 'unsafe-inline'); panel admin masih memakai 'unsafe-inline'
 *     karena ratusan handler inline (onclick=...) dan <script> inline, plus
 *     beberapa CDN ber-SRI. Karena Report-Only, tidak ada yang rusak; pelanggaran
 *     yang muncul di console dipakai untuk memutuskan kapan boleh di-enforce.
 *
 * Nonce per-request tersedia di $request->attributes 'csp_nonce' untuk
 * <script nonce="..."> inline.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);

        $response = $next($request);

        $enforced = "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'";

        $headers = [
            'Permissions-Policy'         => 'camera=(), microphone=(), geolocation=(), payment=(self)',
            // same-origin-allow-popups: jendela yang kita buka tetap bisa
            // dipakai (mis. tautan pembayaran), tapi jendela asing tidak
            // mendapat referensi ke window kita.
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];

        // Di production, Nginx (/etc/nginx/sites-enabled/aligo.conf) sudah memasang
        // 3 header dasar ini dengan `always` pada seluruh respons (termasuk aset statis),
        // sehingga tidak diduplikasi oleh middleware Laravel.
        if (! app()->environment('production')) {
            $headers['X-Frame-Options']        = 'SAMEORIGIN';
            $headers['X-Content-Type-Options'] = 'nosniff';
            $headers['Referrer-Policy']        = 'strict-origin-when-cross-origin';
        }

        $isAdmin = $request->is('admin', 'admin/*');
        $enforceThisRoute = (bool) config('security.csp_enforce')
            || (! $isAdmin && (bool) config('security.csp_enforce_storefront', true));

        $tightened = $enforceThisRoute ? $this->policy($request, $nonce) : null;
        $headers['Content-Security-Policy'] = $tightened ?? $enforced;

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        if (config('security.csp_report_only') && ! $enforceThisRoute) {
            $headers['Content-Security-Policy-Report-Only'] = $this->policy($request, $nonce);
        }

        foreach ($headers as $name => $value) {
            if (!$response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function policy(Request $request, string $nonce): string
    {
        $admin = $request->is('admin', 'admin/*');

        $imgOrigins = array_values(array_unique(array_filter(array_merge(
            [
                $this->origin((string) config('filesystems.disks.r2.url')),
                $this->origin((string) config('filesystems.disks.r2_public.url')),
            ],
            (array) config('security.csp_extra_img_origins', [])
        ))));

        $img = trim("'self' data: blob: " . implode(' ', $imgOrigins));

        $turnstileRoute = app(\App\Services\Security\TurnstileVerifier::class)->isEnabled()
            && $request->is('masuk', 'daftar', 'lupa-password', 'admin/login');

        if ($admin) {
            // Panel admin: seluruh inline handler sudah dimigrasi ke delegated
            // event listener dan seluruh <script> inline menggunakan csp_nonce.
            $cdn = 'https://code.jquery.com https://cdn.datatables.net https://cdnjs.cloudflare.com';
            $turnstileScript = $turnstileRoute ? ' https://challenges.cloudflare.com' : '';

            $directives = [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}' {$cdn}{$turnstileScript}",
                "style-src 'self' 'unsafe-inline' {$cdn} https://fonts.googleapis.com https://fonts.bunny.net",
                "img-src {$img}",
                "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net https://cdnjs.cloudflare.com",
                "connect-src 'self'",
            ];

            if ($turnstileRoute) {
                $directives[] = "frame-src 'self' https://challenges.cloudflare.com";
            }
        } else {
            // Storefront: tanpa event handler inline; skrip inline eksekusi
            // hanya lewat nonce. style= inline masih dipakai (atribut style).
            $ga4Id = trim((string) config('storefront.ga4_measurement_id', ''));
            $ga4Enabled = config('storefront.ga4_enabled');
            $ga4Active = $ga4Id !== '' && ($ga4Enabled === null ? app()->environment('production') : (bool) $ga4Enabled);

            $scriptSrc = "script-src 'self' 'nonce-{$nonce}'"
                . ($ga4Active ? ' https://www.googletagmanager.com' : '')
                . ($turnstileRoute ? ' https://challenges.cloudflare.com' : '');
            $connectSrc = "connect-src 'self'" . ($ga4Active ? ' https://www.google-analytics.com https://region1.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com' : '');
            $imgSrc = "img-src {$img}" . ($ga4Active ? ' https://www.google-analytics.com https://*.google-analytics.com' : '');

            $isCustomerDashboard = $request->is('dashboard', 'dashboard/*');
            $styleSrc = "style-src 'self' 'unsafe-inline'" . ($isCustomerDashboard ? ' https://fonts.googleapis.com' : '');
            $fontSrc = "font-src 'self' data:" . ($isCustomerDashboard ? ' https://fonts.gstatic.com' : '');

            $directives = [
                "default-src 'self'",
                $scriptSrc,
                $styleSrc,
                $imgSrc,
                $fontSrc,
                $connectSrc,
            ];

            if ($turnstileRoute) {
                $directives[] = "frame-src 'self' https://challenges.cloudflare.com";
            }
        }

        $directives[] = "frame-ancestors 'self'";
        $directives[] = "base-uri 'self'";
        $directives[] = "object-src 'none'";
        $directives[] = "form-action 'self'";

        return implode('; ', $directives);
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        return isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : null;
    }
}
