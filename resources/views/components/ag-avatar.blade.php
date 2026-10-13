@props(['customer', 'size' => 'md'])

{{--
    Avatar pelanggan: maskot "Alibot" (SVG original, sprite
    public/assets/images/avatars/alibot.svg). Varian dipilih deterministik dari id
    akun (id % jumlah varian), jadi user baru langsung punya karakter tanpa kolom
    database dan karakternya sama di semua perangkat/sesi.

    Fallback tanpa JS: huruf inisial berada DI BAWAH gambar. Bila sprite gagal
    dimuat, <svg> kosong/transparan sehingga inisial (di atas latar gradient
    .ag-avatar) tetap terlihat. Dekoratif: nama selalu tampil di dekatnya.

    size: sm (28px) | md (36px) | lg (48px) | xl (88px).
--}}
@php
    $variants = max(1, (int) config('dashboard.avatar.variants', 8));
    $variant  = abs((int) ($customer->id ?? 0)) % $variants;
    $initial  = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) ($customer->name ?? '?'), 0, 1));
@endphp
<span {{ $attributes->class(['ag-avatar', 'ag-avatar--mascot', 'ag-avatar--' . $size]) }} aria-hidden="true">
    <span class="ag-avatar__initial">{{ $initial }}</span>
    <svg class="ag-avatar__art" viewBox="0 0 64 64" focusable="false"><use href="{{ asset('assets/images/avatars/alibot.svg') }}#alibot-{{ $variant }}"/></svg>
</span>
