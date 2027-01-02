@props([
    'action' => 'auth',
    'theme' => 'dark',
])

@php
    $turnstile = app(\App\Services\Security\TurnstileVerifier::class);
@endphp

@if ($turnstile->isEnabled())
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce

    <div class="ag-turnstile-wrap" style="margin: 12px 0; display: flex; justify-content: center; width: 100%; overflow: hidden;">
        <div class="cf-turnstile"
            data-sitekey="{{ $turnstile->siteKey() }}"
            data-action="{{ $action }}"
            data-theme="{{ $theme }}"
            data-language="id"
            data-size="flexible"></div>
    </div>
@endif
