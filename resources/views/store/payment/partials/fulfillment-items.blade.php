{{--
    Baris label/nilai hasil pesanan. Semua nilai di-escape; URL sudah divalidasi
    (https saja) di parser. Nilai rahasia (kata sandi/PIN) disembunyikan dan
    hanya tampil saat diketuk.

    Variabel: $items (array item presenter), $bare (tanpa pembungkus daftar)
--}}
@if (!empty($items))
    <dl class="ag-result__list">
        @foreach ($items as $item)
            <div class="ag-result__row">
                <dt>{{ $item['label'] }}</dt>
                <dd>
                    @if (!empty($item['secret']))
                        <span data-role="secret-mask" class="ag-mono">••••••••</span>
                        <span data-role="secret-value" class="ag-mono" hidden>{{ $item['value'] }}</span>
                        <button type="button" class="ag-result__mini" data-role="secret-toggle" aria-pressed="false">Tampilkan</button>
                    @elseif (!empty($item['url']))
                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" class="ag-result__link">{{ $item['value'] }}</a>
                    @else
                        <span class="ag-mono">{{ $item['value'] }}</span>
                    @endif

                    @if (!empty($item['copy']) && $item['value'] !== null)
                        <button type="button" class="ag-result__mini" data-copy="{{ $item['value'] }}" aria-label="Salin {{ $item['label'] }}">Salin</button>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
