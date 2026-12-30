{{-- Ribbon bendera diagonal pojok kiri atas khusus produk internasional.
     Bendera MEMENUHI 100% bidang diagonal hingga tepi (full-bleed, tanpa garis/border emas,
     0 inset, 0 padding, 0 teks) dengan rasio bendera asli & drop-shadow halus.
     Produk Indonesia (country_code null/'ID') tidak pernah merender elemen ini. --}}
@php
    $badge = $category->country_badge ?? null;
    $uid = null;
    if ($badge) {
        $seq = ($GLOBALS['aligo_flag_ribbon_seq'] ?? 0) + 1;
        $GLOBALS['aligo_flag_ribbon_seq'] = $seq;
        $uid = 'flag-' . strtolower($badge['code']) . '-' . ($category->id ?? 'x') . '-' . $seq;
    }
@endphp
@if ($badge)
    <span class="aligo-flag-ribbon aligo-flag-ribbon--{{ strtolower($badge['code']) }}"
          data-country-code="{{ $badge['code'] }}"
          title="{{ $badge['aria_label'] }}"
          aria-label="{{ $badge['aria_label'] }}">
        <svg class="aligo-flag-ribbon__svg"
             style="clip-path: polygon(0 0, 100% 0, 0 100%); -webkit-clip-path: polygon(0 0, 100% 0, 0 100%);"
             viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <defs>
                <clipPath id="{{ $uid }}-ribbon-clip">
                    <polygon points="0,0 100,0 0,100"/>
                </clipPath>
            </defs>
            {{-- Full-bleed edge-to-edge vector flag filling 100% of diagonal corner (NO gold/yellow border, NO inset, true aspect ratio) --}}
            <g clip-path="url(#{{ $uid }}-ribbon-clip)">
                @switch($badge['code'])
                    @case('MY')
                        {{-- Malaysia (Jalur Gemilang): true 2:1 ratio, rotated -45deg, full-bleed edge-to-edge --}}
                        <g transform="translate(29, 29) rotate(-45)">
                            <rect x="-80" y="-40" width="160" height="80" fill="#FFFFFF"/>
                            <rect x="-80" y="-40" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="-28.58" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="-17.16" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="-5.74" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="5.68" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="17.10" width="160" height="5.71" fill="#CC0001"/>
                            <rect x="-80" y="28.52" width="160" height="11.48" fill="#CC0001"/>
                            <rect x="-48" y="-40" width="58" height="45.68" fill="#010066"/>
                            <circle cx="-21" cy="-16" r="11.5" fill="#FFCC00"/>
                            <circle cx="-17.2" cy="-16" r="9.5" fill="#010066"/>
                            <circle cx="-7" cy="-16" r="5.2" fill="#FFCC00"/>
                        </g>
                        @break
                    @case('SG')
                        {{-- Singapore: true 3:2 ratio, red top / white bottom + crescent & 5 stars full-bleed --}}
                        <g transform="translate(31, 31) rotate(-45)">
                            <rect x="-75" y="-50" width="150" height="50" fill="#EF3340"/>
                            <rect x="-75" y="0" width="150" height="50" fill="#FFFFFF"/>
                            <circle cx="-14.5" cy="-17" r="11.2" fill="#FFFFFF"/>
                            <circle cx="-10.6" cy="-17" r="9.6" fill="#EF3340"/>
                            <circle cx="0.2" cy="-23.2" r="2.2" fill="#FFFFFF"/>
                            <circle cx="-5.0" cy="-19.0" r="2.2" fill="#FFFFFF"/>
                            <circle cx="5.4" cy="-19.0" r="2.2" fill="#FFFFFF"/>
                            <circle cx="-3.1" cy="-12.6" r="2.2" fill="#FFFFFF"/>
                            <circle cx="3.5" cy="-12.6" r="2.2" fill="#FFFFFF"/>
                        </g>
                        @break
                    @case('TH')
                        {{-- Thailand (Trairanga): exact 1:1:2:1:1 stripe proportion, full-bleed edge-to-edge --}}
                        <g transform="translate(33, 33) rotate(-45)">
                            <rect x="-80" y="-42" width="160" height="84" fill="#A51931"/>
                            <rect x="-80" y="-28" width="160" height="56" fill="#F4F5F8"/>
                            <rect x="-80" y="-14" width="160" height="28" fill="#2D2A4A"/>
                        </g>
                        @break
                    @case('JP')
                        {{-- Japan (Nisshoki): pure white field filling 100% of ribbon + crisp centered crimson sun disc --}}
                        <rect x="0" y="0" width="100" height="100" fill="#FFFFFF"/>
                        <circle cx="34" cy="34" r="17.5" fill="#BC002D"/>
                        @break
                @endswitch
            </g>
        </svg>
    </span>
@endif
