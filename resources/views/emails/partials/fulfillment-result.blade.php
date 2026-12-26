@php
    $isDelivery = in_array($result['type'], ['TOKEN', 'CODE', 'LINK', 'ACCESS'], true);
@endphp

@if ($result['available'] && $isDelivery)
    <p style="margin:18px 0 6px 0;"><strong style="color:#F5F5F5;">{{ $result['title'] }}</strong></p>

    @if ($includeSecrets)
        <div class="panel" style="font-size:14px;color:#E2E8F0;border-color:#C6C62A;background-color:#0B1E30;">
            @if (in_array($result['type'], ['TOKEN', 'CODE'], true) && $result['value'])
                <p class="code-voucher" style="margin:0 0 8px 0;font-size:19px;letter-spacing:1px;font-family:'Courier New',Courier,monospace;color:#C6C62A;font-weight:800;word-break:break-all;user-select:all;-webkit-user-select:all;">{{ $result['value'] }}</p>
                <p style="margin:0 0 8px 0;font-size:11.5px;line-height:1.5;color:#94A3B8;">
                    Pilih atau tekan dan tahan kode untuk menyalin, atau salin cepat lewat tombol <strong style="color:#E2E8F0;">Lihat Detail Pesanan</strong> di bawah.
                </p>
            @endif

            @if ($result['type'] === 'LINK' && !empty($result['link']['url']))
                <p style="margin:0 0 8px 0;"><a href="{{ $result['link']['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;word-break:break-all;">{{ $result['link']['url'] }}</a></p>
            @endif

            @foreach ($result['items'] as $item)
                @continue($result['type'] === 'CODE' && count($result['items']) === 1)
                <p style="margin:4px 0;">
                    <span style="color:#B7B4B4;">{{ $item['label'] }}:</span>
                    @if (!empty($item['url']))
                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;word-break:break-all;">{{ $item['value'] }}</a>
                    @else
                        <strong style="color:#F5F5F5;word-break:break-all;">{{ $item['value'] }}</strong>
                    @endif
                </p>
            @endforeach
        </div>
    @else
        <p style="margin:0;color:#B7B4B4;">Hasil pesanan siap. Buka tombol <strong style="color:#F5F5F5;">Lihat Hasil</strong> di bawah untuk melihatnya.</p>
    @endif

    @if (!empty($result['steps']))
        <ol style="margin:12px 0 0 18px;padding:0;color:#B7B4B4;font-size:13px;line-height:1.7;">
            @foreach ($result['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    @endif

    <p style="margin:14px 0 0 0;color:#B7B4B4;">
        Simpan email ini. Hasil pesanan juga tersimpan di halaman pesanan {{ config('storefront.brand', 'ALIGO') }}.
    </p>
@elseif ($result['type'] === 'ASSISTED')
    <p style="margin:18px 0 6px 0;"><strong style="color:#F5F5F5;">Langkah berikutnya</strong></p>

    @if (!empty($result['steps']))
        <ol style="margin:0 0 0 18px;padding:0;color:#B7B4B4;font-size:13px;line-height:1.7;">
            @foreach ($result['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    @endif

    @foreach ($result['items'] as $item)
        <p style="margin:6px 0 0 0;color:#E2E8F0;"><span style="color:#B7B4B4;">{{ $item['label'] }}:</span> <strong style="color:#F5F5F5;">{{ $item['value'] }}</strong></p>
    @endforeach

    @if (!empty($result['link']['url']))
        <p style="margin:6px 0 0 0;"><a href="{{ $result['link']['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;">{{ $result['link']['label'] }}</a></p>
    @endif
@elseif ($isDelivery)
    <p style="margin:18px 0 0 0;color:#B7B4B4;">{{ $result['message'] }}</p>
@endif
