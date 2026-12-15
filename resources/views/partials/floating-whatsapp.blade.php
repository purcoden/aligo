{{-- Official Floating WhatsApp Button — Public Pages Only (Excluded on Auth Pages) --}}
@php
    $isAuthPage = str_contains($bodyClass ?? '', 'ag-auth-page')
        || request()->routeIs(
            'login',
            'register',
            'password.*',
            'verification.*',
            'customer.login',
            'customer.register',
            'customer.password.*',
            'customer.verification.*'
        )
        || request()->is(
            'masuk',
            'masuk/*',
            'daftar',
            'daftar/*',
            'login',
            'register',
            'lupa-sandi',
            'lupa-sandi/*',
            'reset-sandi',
            'reset-sandi/*',
            'verifikasi',
            'verifikasi/*'
        );

    $waOfficialLink = config('storefront.whatsapp.link');
    $waHref = filled($waOfficialLink) ? $waOfficialLink : route('storefront.contact');
@endphp

@if (! $isAuthPage && filled($waHref))
    <a href="{{ $waHref }}"
       @if (filled($waOfficialLink)) target="_blank" rel="noopener noreferrer" @endif
       class="fv-wa-float"
       aria-label="Hubungi WhatsApp ALIGO"
       title="Hubungi WhatsApp ALIGO">
        <svg viewBox="0 0 32 32" width="30" height="30" fill="#FFFFFF" aria-hidden="true" focusable="false">
            <path d="M16.004 2.667C8.64 2.667 2.667 8.64 2.667 16.004c0 2.352.616 4.645 1.787 6.664L2.667 29.333l6.827-1.787a13.27 13.27 0 0 0 6.51 1.707c7.36 0 13.329-5.973 13.329-13.249 0-7.364-5.969-13.337-13.329-13.337zm0 24.347c-2.067 0-4.088-.56-5.853-1.613l-.42-.253-4.053 1.06 1.08-3.953-.273-.433a10.97 10.97 0 0 1-1.68-5.821c0-6.08 4.947-11.027 11.027-11.027 2.947 0 5.713 1.147 7.793 3.233a10.94 10.94 0 0 1 3.233 7.794c0 6.08-4.947 11.013-11.027 11.013zm6.047-8.247c-.333-.167-1.96-.967-2.267-1.08-.307-.107-.527-.167-.747.167-.22.333-.853 1.08-1.047 1.3-.193.22-.387.247-.72.08-.333-.167-1.4-.513-2.667-1.647-.987-.88-1.653-1.967-1.847-2.3-.193-.333-.02-.513.147-.68.147-.147.333-.387.5-.58.167-.193.22-.333.333-.553.113-.22.053-.413-.027-.58-.08-.167-.747-1.8-1.027-2.467-.267-.647-.547-.56-.747-.567l-.64-.013c-.22 0-.58.08-.887.413-.307.333-1.16 1.133-1.16 2.767s1.187 3.213 1.353 3.433c.167.22 2.34 3.573 5.667 5.013.793.34 1.407.547 1.887.7.793.253 1.513.213 2.087.133.633-.093 1.96-.8 2.233-1.573.28-.773.28-1.433.193-1.573-.08-.14-.3-.22-.633-.387z"/>
        </svg>
    </a>
@endif
