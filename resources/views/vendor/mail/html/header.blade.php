@props(['url'])
<tr>
<td class="header">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="header-row">
<tr>
<td align="left" style="vertical-align:middle;">
<a href="{{ $url }}" style="display: inline-block;">
@if (trim($slot) === config('app.name'))
{{-- Logo dimuat dari URL absolut produksi --}}
<img src="{{ config('mail-notifications.logo_url') }}"
     class="logo"
     alt="{{ config('app.name') }}"
     height="38"
     style="height:38px;max-height:38px;width:auto;display:block;border:0;">
@else
<span style="color:#ffffff;font-size:18px;font-weight:700;">{{ $slot }}</span>
@endif
</a>
</td>
<td align="right" class="header-title" style="vertical-align:middle;">
{{ $emailTitle ?? '' }}
</td>
</tr>
</table>
</td>
</tr>