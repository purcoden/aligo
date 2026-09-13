@props(['url' => null])
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center" style="padding: 24px 40px !important;">
{{ $slot }}
<p>
&copy; {{ date('Y') }} {{ config('app.name') }}. Semua hak dilindungi. &nbsp;|&nbsp;
<a href="{{ config('storefront.whatsapp.link') }}">Hubungi Kami</a>
</p>
<p style="color:#c4c4c8;">
Email tidak masuk ke Kotak Masuk? Periksa folder Spam/Promosi dan tandai sebagai "Bukan Spam".
</p>
</td>
</tr>
</table>
</td>
</tr>