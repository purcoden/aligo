@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if (trim($slot) === config('app.name'))
<img src="{{ config('mail-notifications.logo_url') }}"
     class="logo"
     alt="{{ config('app.name') }}"
     height="32"
     style="height:32px;max-height:32px;width:auto;display:block;border:0;">
@else
<span style="color:#18181b;font-size:16px;font-weight:700;">{{ $slot }}</span>
@endif
</a>
</td>
</tr>