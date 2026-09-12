@props(['url' => null])
<tr>
<td>
<table class="footer" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="footer-inner" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding:0 30px;">
<img src="{{ config('mail-notifications.logo_url') }}"
     alt="{{ config('app.name') }}"
     height="30"
     style="height:30px;max-height:30px;width:auto;display:block;margin:0 auto 14px;border:0;">
{{ $slot }}
<p>
&copy; {{ date('Y') }} {{ config('app.name') }}. Semua hak dilindungi.<br>
Butuh bantuan? Hubungi kami via
<a href="{{ config('storefront.whatsapp.link') }}">WhatsApp</a>.
</p>
<p style="color:#8b9bb4;">
Belum melihat email penting dari kami di Kotak Masuk? Periksa folder Spam / Junk / Promosi,
lalu tandai sebagai &quot;Bukan Spam&quot; agar email berikutnya masuk normal.
</p>
<p style="color:#71829e;">
Email ini dikirim otomatis oleh sistem {{ config('app.name') }}. Mohon tidak membalas email ini.
</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>