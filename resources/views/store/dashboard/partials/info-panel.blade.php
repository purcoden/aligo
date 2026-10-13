{{--
    Panel "Informasi Terbaru". Struktur mengikuti panel referensi (judul + "Lihat
    semua", kartu dengan scroll internal, entri berbadge + tanggal + judul + 1-3
    baris isi, dipisah garis tipis). Isi entri dirakit App\Support\DashboardInfoFeed
    dari data nyata; tidak ada teks promo/klaim yang ditulis di view ini.

    Variabel: $feed (array entri).
--}}
<aside class="ag-home__info" aria-labelledby="dash-info-title">
<div class="ag-info">
    <div class="ag-info__head">
        <h2 id="dash-info-title">Informasi Terbaru</h2>
        <a href="{{ route('storefront.articles.index') }}" class="ag-link-more">Lihat semua</a>
    </div>

    <div class="ag-info__card">
        @if ($feed === [])
            <p class="ag-info__empty">Belum ada informasi terbaru.</p>
        @else
            <div class="ag-info__scroll" role="region" aria-label="Daftar informasi terbaru" tabindex="0">
                @foreach ($feed as $entry)
                    <article class="ag-info__item">
                        <span class="ag-pill ag-pill--{{ $entry['tone'] }}">
                            <x-ag-icon :name="$entry['icon']" />{{ $entry['badge'] }}
                        </span>

                        @if ($entry['date_label'])
                            <p class="ag-info__date">{{ $entry['date_label'] }}</p>
                        @endif

                        <h3 class="ag-info__title">{{ $entry['title'] }}</h3>

                        @foreach ($entry['body'] as $line)
                            <p class="ag-info__line">{{ $line }}</p>
                        @endforeach

                        @if ($entry['link'])
                            <a href="{{ $entry['link']['href'] }}" class="ag-link-more"
                               @if (! empty($entry['link']['external'])) target="_blank" rel="noopener noreferrer" @endif>{{ $entry['link']['label'] }}</a>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>
</aside>
