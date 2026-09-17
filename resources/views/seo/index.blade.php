@section('title', 'SEO')
<x-app-layout>

    @include('vipayment.partials.modal-styles')

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">SEO</h5>
                <span class="text-muted small">
                    Buat sitemap.xml &amp; robots.txt dari seluruh halaman publik {{ $baseUrl }}
                </span>
            </div>
        </div>

        @unless ($isSecure)
            <div class="alert alert-warning shadow-sm" style="border-radius:12px;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                APP_URL saat ini <strong>{{ $baseUrl }}</strong>, bukan https. Semua URL di sitemap akan memakai alamat ini —
                perbaiki <code>APP_URL</code> di <code>.env</code> lalu jalankan <code>php artisan config:clear</code>.
            </div>
        @endunless

        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="ios-group-title">Cakupan Sitemap</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Halaman statis</span>
                        <span class="value">{{ number_format($stats['static'], 0, ',', '.') }}</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Halaman produk</span>
                        <span class="value">{{ number_format($stats['products'], 0, ',', '.') }}</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Artikel terbit</span>
                        <span class="value">{{ number_format($stats['articles'], 0, ',', '.') }}</span>
                    </div>
                    <div class="ios-row">
                        <span class="label fw-bold">Total URL</span>
                        <span class="value fw-bold">{{ number_format($stats['total'], 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="d-flex flex-column flex-sm-row gap-2 mt-4">
                    <a href="{{ route('seo.sitemap') }}" class="btn btn-primary">
                        <i class="fa-solid fa-download me-1"></i> Download sitemap.xml
                    </a>
                    <a href="{{ route('seo.robots') }}" class="btn btn-outline-secondary">
                        <i class="fa-solid fa-download me-1"></i> Download robots.txt
                    </a>
                </div>

                <div class="ios-note mt-3">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Jalankan <code>php artisan seo:generate</code> di server untuk langsung
                    memperbarui <code>public/sitemap.xml</code> &amp; <code>robots.txt</code> —
                    perintah ini juga terjadwal otomatis tiap hari. Tombol download di atas
                    hanya untuk <strong>pratinjau isi file</strong>, bukan langkah wajib —
                    jangan unggah hasil download ke server secara manual, nanti bisa
                    menimpa file yang sudah dibuat command dengan versi yang lebih lama.
                    Kirim <code>{{ $baseUrl }}/sitemap.xml</code> di Google Search Console.
                </div>
            </div>
        </div>
    </div>

</x-app-layout>
