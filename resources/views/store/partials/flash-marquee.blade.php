{{--
    Section Flash Sale beranda (marquee + countdown).

    Menggantikan "Layanan Digital Terfavorit" (daftar tetap config/storefront.php 'quicklinks'
    tidak dihapus, hanya tidak dirender di sini). Dikelola di /admin/flash-sales. Tidak dirender
    sama sekali bila tidak ada item yang valid (nonaktif / belum mulai / berakhir / kuota habis)
    — lihat FlashSalePricing::homepageItems().

    SATU PRODUK = SATU KARTU: server hanya menulis daftar asli, tepat sekali. Pengulangan untuk
    animasi tanpa putus dikerjakan flash-sale.js dan HANYA bila daftar asli lebih lebar dari
    area marquee (satu salinan teknis, aria-hidden + inert). Bila semua kartu muat di layar
    tidak ada animasi dan tidak ada salinan. Countdown dihitung dari epoch server
    (data-server-now), bukan jam perangkat.

    $flashItems   item yang masih tersedia (menentukan section & countdown)
    $flashMarquee item yang ditampilkan (tersedia + yang kuotanya habis sebagai "Habis")
--}}
@if ($flashItems->isNotEmpty())
    @php
        $earliest = $flashItems->min(fn ($i) => $i->flashSale->ends_at->getTimestamp()) * 1000;
    @endphp
    <section class="ag-section ag-section--tight" data-role="flash-sale"
             data-server-now="{{ now()->getTimestamp() * 1000 }}" aria-labelledby="flash-sale-title">
        <div class="ag-shell">
            <div class="flash-panel">
                <div class="flash-head">
                    <div class="flash-head__text">
                        <h2 id="flash-sale-title">&#9889; Flash Sale</h2>
                        <p>Harga spesial, kuota terbatas. Buruan sebelum waktunya habis!</p>
                    </div>
                    <div class="flash-countdown" data-role="flash-countdown" data-end="{{ $earliest }}" role="timer"
                         aria-label="Sisa waktu Flash Sale">
                        <span class="flash-countdown__unit"><b data-unit="d">00</b><small>Hari</small></span>
                        <span class="flash-countdown__unit"><b data-unit="h">00</b><small>Jam</small></span>
                        <span class="flash-countdown__unit"><b data-unit="m">00</b><small>Menit</small></span>
                        <span class="flash-countdown__unit"><b data-unit="s">00</b><small>Detik</small></span>
                    </div>
                </div>

                <div class="flash-marquee" data-role="flash-marquee">
                    <div class="flash-track" data-role="flash-track">
                        <ul class="flash-half" data-role="flash-half" aria-label="Daftar produk Flash Sale">
                            @foreach ($flashMarquee as $item)
                                @include('store.partials.flash-card', ['item' => $item])
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endif
