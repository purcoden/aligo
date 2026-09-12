@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if (trim($slot) === config('app.name'))
{{-- Logo dimuat dari URL absolut produksi, bukan asset() lokal: klien email
     mengunduh gambar dari internet, bukan dari server yang me-render Blade,
     jadi APP_URL lokal/staging akan menghasilkan gambar rusak di inbox. --}}
<img src="{{ config('mail-notifications.logo_url') }}"
     class="logo"
     alt="{{ config('app.name') }}"
     height="40"
     style="height:40px;max-height:40px;width:auto;display:block;margin:0 auto;border:0;">
@else
{{ $slot }}
@endif
</a>
</td>
</tr>
