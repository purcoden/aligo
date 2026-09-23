{{--
    Halaman error untuk pelanggan. Berdiri sendiri (tanpa layout storefront,
    tanpa query DB): saat gangguan justru DB/cache yang mungkin bermasalah,
    dan header storefront memanggil keduanya. Pesan sengaja tidak menyebut
    penyebab teknis — detailnya ada di log.
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0b1622">
    <title>@yield('title') — ALIGO</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px 16px;background:#0b1622;color:#eaf2fb;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
        .card{width:100%;max-width:420px;padding:32px 24px;text-align:center;background:#14263a;border:1px solid rgba(255,255,255,.12);border-radius:20px}
        .mark{width:44px;height:44px;margin:0 auto 16px;border-radius:50%;display:grid;place-items:center;background:rgba(127,219,77,.12);color:#7fdb4d;font-weight:700;font-size:20px}
        h1{margin:0 0 8px;font-size:20px;line-height:1.3}
        p{margin:0 0 22px;color:#8ea4bc;font-size:15px}
        .actions{display:flex;flex-wrap:wrap;gap:10px;justify-content:center}
        a,button{min-height:44px;padding:0 20px;display:inline-flex;align-items:center;border:0;border-radius:10px;font:600 14px system-ui,sans-serif;cursor:pointer;text-decoration:none;background:#7fdb4d;color:#0d2110}
        a.ghost{background:transparent;color:#eaf2fb;box-shadow:inset 0 0 0 1px rgba(255,255,255,.16)}
    </style>
</head>
<body>
    <main class="card">
        <div class="mark" aria-hidden="true">!</div>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @hasSection('retry')
                <a href="{{ url()->current() }}">Coba lagi</a>
                <a class="ghost" href="{{ url('/') }}">Ke Beranda</a>
            @else
                <a href="{{ url('/') }}">Ke Beranda</a>
            @endif
        </div>
    </main>
</body>
</html>
