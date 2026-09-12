@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-info">i</td>
<td class="status-text-cell">
<h1>Reset Kata Sandi</h1>
<p>Permintaan atur ulang kata sandi untuk akun Anda</p>
</td>
</tr>
</table>

Halo **{{ $name }}**,

Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ config('app.name') }} Anda. Klik tombol di bawah untuk melanjutkan proses reset.

@component('mail::button', ['url' => $url, 'color' => 'primary'])
Atur Ulang Kata Sandi
@endcomponent

Tautan ini berlaku selama **{{ $expire }} menit** sejak email ini dikirim. Setelah itu, Anda perlu mengajukan permintaan reset baru.

Jika Anda tidak merasa melakukan permintaan ini, abaikan email ini — kata sandi akun Anda tidak akan berubah dan akun Anda tetap aman.

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent