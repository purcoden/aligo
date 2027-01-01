{{-- Circular country flag badge pojok kanan bawah khusus produk internasional.
     Menggunakan country mapping resmi ALIGO ($category->country_badge), overlay CSS/HTML
     tanpa memodifikasi gambar master/thumbnail sumber.
     Produk Indonesia (country_code null/'ID') tidak pernah merender elemen ini. --}}
@php
    $badge = $category->country_badge ?? null;
@endphp
@if ($badge)
    @if (($badge['code'] ?? '') === 'GLOBAL')
        <span class="aligo-global-badge"
              data-country-code="GLOBAL"
              title="{{ $badge['aria_label'] }}"
              aria-label="{{ $badge['aria_label'] }}">
            <svg class="aligo-global-badge__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9.5"/>
                <path d="M2.5 12h19"/>
                <path d="M12 2.5a14.5 14.5 0 0 1 0 19a14.5 14.5 0 0 1 0-19Z"/>
            </svg>
        </span>
    @else
    <span class="aligo-flag-circle aligo-flag-circle--{{ strtolower($badge['code']) }}"
          data-country-code="{{ $badge['code'] }}"
          title="{{ $badge['aria_label'] }}"
          aria-label="{{ $badge['aria_label'] }}">
        <svg class="aligo-flag-circle__svg" viewBox="0 0 36 36" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            @switch($badge['code'])
                @case('MY')
                    {{-- Malaysia (Jalur Gemilang) --}}
                    <rect width="36" height="36" fill="#FFFFFF"/>
                    <rect y="0" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="5.14" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="10.28" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="15.42" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="20.56" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="25.70" width="36" height="2.6" fill="#CC0001"/>
                    <rect y="30.84" width="36" height="5.16" fill="#CC0001"/>
                    <rect x="0" y="0" width="19" height="19" fill="#010066"/>
                    <circle cx="9.2" cy="10.2" r="5.0" fill="#FFCC00"/>
                    <circle cx="10.8" cy="10.2" r="4.1" fill="#010066"/>
                    <circle cx="14.6" cy="10.2" r="2.2" fill="#FFCC00"/>
                    @break
                @case('SG')
                    {{-- Singapore --}}
                    <rect width="36" height="18" fill="#EF3340"/>
                    <rect y="18" width="36" height="18" fill="#FFFFFF"/>
                    <circle cx="12.2" cy="11.2" r="5.0" fill="#FFFFFF"/>
                    <circle cx="14.0" cy="11.2" r="4.2" fill="#EF3340"/>
                    <circle cx="18.6" cy="8.2" r="1.05" fill="#FFFFFF"/>
                    <circle cx="16.2" cy="10.1" r="1.05" fill="#FFFFFF"/>
                    <circle cx="21.0" cy="10.1" r="1.05" fill="#FFFFFF"/>
                    <circle cx="17.1" cy="13.0" r="1.05" fill="#FFFFFF"/>
                    <circle cx="20.1" cy="13.0" r="1.05" fill="#FFFFFF"/>
                    @break
                @case('TH')
                    {{-- Thailand (Trairanga 1:1:2:1:1) --}}
                    <rect width="36" height="36" fill="#A51931"/>
                    <rect y="6" width="36" height="24" fill="#F4F5F8"/>
                    <rect y="12" width="36" height="12" fill="#2D2A4A"/>
                    @break
                @case('JP')
                    {{-- Japan (Nisshoki) --}}
                    <rect width="36" height="36" fill="#FFFFFF"/>
                    <circle cx="18" cy="18" r="8.2" fill="#BC002D"/>
                    @break
                @case('KR')
                    {{-- South Korea (Taegeukgi) --}}
                    <rect width="36" height="36" fill="#FFFFFF"/>
                    <path d="M18 10 A8 8 0 0 1 18 26 A4 4 0 0 1 18 18 A4 4 0 0 0 18 10 Z" fill="#CD2E3A"/>
                    <path d="M18 26 A8 8 0 0 1 18 10 A4 4 0 0 1 18 18 A4 4 0 0 0 18 26 Z" fill="#0047A0"/>
                    <g stroke="#111827" stroke-width="1.4" stroke-linecap="butt">
                        <line x1="6.5" y1="10.5" x2="11.0" y2="6.0"/>
                        <line x1="8.3" y1="12.3" x2="12.8" y2="7.8"/>
                        <line x1="25.0" y1="6.0" x2="29.5" y2="10.5"/>
                        <line x1="23.2" y1="7.8" x2="27.7" y2="12.3"/>
                        <line x1="6.5" y1="25.5" x2="11.0" y2="30.0"/>
                        <line x1="8.3" y1="23.7" x2="12.8" y2="28.2"/>
                        <line x1="25.0" y1="30.0" x2="29.5" y2="25.5"/>
                        <line x1="23.2" y1="28.2" x2="27.7" y2="23.7"/>
                    </g>
                    @break
                @case('ID')
                    {{-- Indonesia --}}
                    <rect width="36" height="18" fill="#CE1126"/>
                    <rect y="18" width="36" height="18" fill="#FFFFFF"/>
                    @break
            @endswitch
        </svg>
    </span>
    @endif
@endif
