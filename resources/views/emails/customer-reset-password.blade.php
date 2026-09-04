@component('mail::message')
# Reset Kata Sandi

Halo {{ $name }},

Kami menerima permintaan untuk mengatur ulang kata sandi akun ALIGO kamu.

@component('mail::button', ['url' => $url])
Atur Ulang Kata Sandi
@endcomponent

Tautan ini berlaku selama {{ $expire }} menit sejak email ini dikirim.

Kalau kamu tidak merasa meminta ini, abaikan saja email ini — kata sandi akun kamu tidak akan berubah.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent
