{{ strtoupper($brand) }}

Halo {{ $name }},

@if ($isChange)
Gunakan kode berikut untuk memverifikasi alamat email baru akun {{ $brand }} kamu:
@else
Gunakan kode berikut untuk memverifikasi alamat email akun {{ $brand }} kamu:
@endif


    {{ $code }}


Kode berlaku {{ $ttl }} menit dan hanya bisa dipakai sekali.
Jangan bagikan kode ini kepada siapa pun, termasuk yang mengaku dari {{ $brand }}.

Jika kamu tidak merasa mendaftar atau meminta kode ini, abaikan email ini.
Ada pertanyaan? Balas email ini atau hubungi {{ $replyTo }}.
