@props(['url' => null])
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
{{ $slot }}
<p style="margin-top:16px;">
&copy; {{ date('Y') }} {{ config('app.name') }}. Semua hak dilindungi.<br>
Butuh bantuan? Hubungi kami via
<a href="{{ config('storefront.whatsapp.link') }}" style="color:#a66a00;">WhatsApp</a>.
</p>
<p class="spam-note" style="margin-top:10px;color:#b0b6bf;font-size:11px;">
Belum melihat email penting dari kami di Kotak Masuk? Coba periksa folder Spam / Junk / Promosi,
lalu tandai sebagai "Bukan Spam" agar email berikutnya masuk normal.
</p>
<p style="margin-top:10px;color:#b8bec9;font-size:11px;">
Email ini dikirim otomatis oleh sistem {{ config('app.name') }}. Mohon tidak membalas email ini.
</p>
</td>
</tr>
</table>
</td>
</tr>
