@component('mail::message')
# Reset Kata Sandi

Halo {{ $name }},

Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ config('app.name') }} Anda.

@component('mail::button', ['url' => $url])
Atur Ulang Kata Sandi
@endcomponent

Tautan ini berlaku selama {{ $expire }} menit sejak email ini dikirim.

Jika Anda tidak merasa meminta ini, abaikan email ini — kata sandi akun Anda tidak akan berubah.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent