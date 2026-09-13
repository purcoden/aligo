@component('mail::message')
<h1>Reset Kata Sandi</h1>

<p>Halo {{ $name }},</p>

<p>Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ config('app.name') }} Anda.</p>

@component('mail::button', ['url' => $url])
Atur Ulang Kata Sandi
@endcomponent

<p>Tautan ini berlaku selama {{ $expire }} menit sejak email ini dikirim.</p>

<p>Jika Anda tidak merasa meminta ini, abaikan email ini — kata sandi akun Anda tidak akan berubah.</p>

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent