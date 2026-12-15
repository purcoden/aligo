{{--
    Blok hasil pesanan di email. Sumber SAMA dengan halaman pembayaran:
    CustomerFulfillmentPresenter (bukan catatan mentah provider).

    Variabel:
      $result         view-model presenter (present($transaction, true))
      $includeSecrets bool — false: nilai token/kode/akun TIDAK dicetak di email
                      (hanya tombol "Lihat Hasil" bertanda tangan).
--}}
@php
    $isDelivery = in_array($result['type'], ['TOKEN', 'CODE', 'LINK', 'ACCESS'], true);
@endphp

@if ($result['available'] && $isDelivery)
    <p style="margin:18px 0 6px 0;"><strong style="color:#ffffff;">{{ $result['title'] }}</strong></p>

    @if ($includeSecrets)
        <div class="panel" style="font-size:14px;color:#cbd5e1;">
            @if (in_array($result['type'], ['TOKEN', 'CODE'], true) && $result['value'])
                <p style="margin:0 0 8px 0;font-size:20px;letter-spacing:1px;font-family:Consolas,Menlo,monospace;color:#ffffff;word-break:break-all;">{{ $result['value'] }}</p>
            @endif

            @if ($result['type'] === 'LINK' && !empty($result['link']['url']))
                <p style="margin:0 0 8px 0;"><a href="{{ $result['link']['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#7fdb4d;word-break:break-all;">{{ $result['link']['url'] }}</a></p>
            @endif

            @foreach ($result['items'] as $item)
                @continue($result['type'] === 'CODE' && count($result['items']) === 1)
                <p style="margin:4px 0;">
                    <span style="color:#94a3b8;">{{ $item['label'] }}:</span>
                    @if (!empty($item['url']))
                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#7fdb4d;word-break:break-all;">{{ $item['value'] }}</a>
                    @else
                        <strong style="color:#ffffff;word-break:break-all;">{{ $item['value'] }}</strong>
                    @endif
                </p>
            @endforeach
        </div>
    @else
        <p style="margin:0;color:#b6c3d4;">Hasil pesanan siap. Buka tombol <strong style="color:#ffffff;">Lihat Hasil</strong> di bawah untuk melihatnya.</p>
    @endif

    @if (!empty($result['steps']))
        <ol style="margin:12px 0 0 18px;padding:0;color:#b6c3d4;font-size:13px;line-height:1.7;">
            @foreach ($result['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    @endif

    <p style="margin:14px 0 0 0;color:#b6c3d4;">
        Simpan email ini. Hasil pesanan juga tersimpan di halaman pesanan FAVOR.
    </p>
@elseif ($result['type'] === 'ASSISTED')
    <p style="margin:18px 0 6px 0;"><strong style="color:#ffffff;">Langkah berikutnya</strong></p>

    @if (!empty($result['steps']))
        <ol style="margin:0 0 0 18px;padding:0;color:#b6c3d4;font-size:13px;line-height:1.7;">
            @foreach ($result['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    @endif

    @foreach ($result['items'] as $item)
        <p style="margin:6px 0 0 0;color:#cbd5e1;"><span style="color:#94a3b8;">{{ $item['label'] }}:</span> <strong style="color:#ffffff;">{{ $item['value'] }}</strong></p>
    @endforeach

    @if (!empty($result['link']['url']))
        <p style="margin:6px 0 0 0;"><a href="{{ $result['link']['url'] }}" target="_blank" rel="noopener noreferrer" style="color:#7fdb4d;">{{ $result['link']['label'] }}</a></p>
    @endif
@elseif ($isDelivery)
    {{-- Sukses di provider, hasil belum bisa ditampilkan: TIDAK mengirim catatan mentah. --}}
    <p style="margin:18px 0 0 0;color:#b6c3d4;">{{ $result['message'] }}</p>
@endif
