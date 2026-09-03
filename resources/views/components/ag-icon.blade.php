@props(['name' => 'info'])

{{--
    Pengganti ag_icon() milik situs statis. Path-nya ada di
    config('storefront.icons') supaya ikut config:cache dan tidak diparse ulang
    tiap render. Nama yang tidak dikenal jatuh ke 'info' — bukan SVG kosong,
    supaya salah ketik langsung kelihatan di halaman.
--}}
@php
    $paths = config('storefront.icons');
    $d = $paths[$name] ?? $paths['info'];
@endphp

<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}>{!! $d !!}</svg>
