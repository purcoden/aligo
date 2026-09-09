@props(['value' => '', 'icons' => true])

{{--
    Nama layanan siap tampil. Emoji marketing provider (⚡ 🔥 ⛔ 💧 …) diganti
    ikon SVG dari icon system Aligo lewat App\Support\ServiceLabel; emoji lain
    (reaksi Love/Angry, bendera) hanya dibuang. Pakai di storefront/customer.
    `:icons="false"` -> teks bersih saja, tanpa ikon.
--}}
@php($parsed = \App\Support\ServiceLabel::parse($value))
@if ($icons && $parsed['badges'])<span class="ag-svc-badges" aria-hidden="true">@foreach ($parsed['badges'] as $badge)<x-ag-icon :name="$badge" class="ag-svc-badge" :data-badge="$badge" />@endforeach</span>@endif{{ $parsed['clean'] }}
