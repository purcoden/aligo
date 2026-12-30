{{-- Ikon bendera vektor SVG 3:2 konsisten untuk 6 negara (ID, MY, TH, SG, JP, KR).
     Variabel: $code ('ID'|'MY'|'TH'|'SG'|'JP'|'KR'). --}}
@php
    $flagCode = strtoupper(trim((string) ($code ?? 'ID')));
@endphp
<svg class="ag-flag-icon" viewBox="0 0 24 16" width="20" height="14" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" data-flag-code="{{ $flagCode }}">
    @switch($flagCode)
        @case('ID')
            <rect width="24" height="8" fill="#CE1126"/>
            <rect y="8" width="24" height="8" fill="#FFFFFF"/>
            @break
        @case('MY')
            <rect width="24" height="16" fill="#FFFFFF"/>
            <rect y="0" width="24" height="1.14" fill="#CC0001"/>
            <rect y="2.28" width="24" height="1.14" fill="#CC0001"/>
            <rect y="4.57" width="24" height="1.14" fill="#CC0001"/>
            <rect y="6.85" width="24" height="1.14" fill="#CC0001"/>
            <rect y="9.14" width="24" height="1.14" fill="#CC0001"/>
            <rect y="11.42" width="24" height="1.14" fill="#CC0001"/>
            <rect y="13.71" width="24" height="2.29" fill="#CC0001"/>
            <rect width="12" height="9.14" fill="#010066"/>
            <circle cx="5.2" cy="4.57" r="2.7" fill="#FFCC00"/>
            <circle cx="6.0" cy="4.57" r="2.2" fill="#010066"/>
            <circle cx="8.3" cy="4.57" r="1.3" fill="#FFCC00"/>
            @break
        @case('TH')
            <rect width="24" height="16" fill="#A51931"/>
            <rect y="2.67" width="24" height="10.66" fill="#F4F5F8"/>
            <rect y="5.33" width="24" height="5.34" fill="#2D2A4A"/>
            @break
        @case('SG')
            <rect width="24" height="8" fill="#EF3340"/>
            <rect y="8" width="24" height="8" fill="#FFFFFF"/>
            <circle cx="5.8" cy="4" r="2.4" fill="#FFFFFF"/>
            <circle cx="6.6" cy="4" r="2.0" fill="#EF3340"/>
            <circle cx="8.7" cy="2.6" r="0.5" fill="#FFFFFF"/>
            <circle cx="7.6" cy="3.5" r="0.5" fill="#FFFFFF"/>
            <circle cx="9.8" cy="3.5" r="0.5" fill="#FFFFFF"/>
            <circle cx="8.0" cy="4.9" r="0.5" fill="#FFFFFF"/>
            <circle cx="9.4" cy="4.9" r="0.5" fill="#FFFFFF"/>
            @break
        @case('JP')
            <rect width="24" height="16" fill="#FFFFFF"/>
            <circle cx="12" cy="8" r="4.6" fill="#BC002D"/>
            @break
        @case('KR')
            <rect width="24" height="16" fill="#FFFFFF"/>
            <circle cx="12" cy="8" r="3.8" fill="#CD2E3A"/>
            <path d="M8.2 8 A3.8 3.8 0 0 0 15.8 8 A1.9 1.9 0 0 1 12 8 A1.9 1.9 0 0 0 8.2 8 Z" fill="#0047A0"/>
            <g stroke="#111111" stroke-width="0.9" stroke-linecap="square">
                <line x1="4.2" y1="3.4" x2="6.8" y2="1.8"/>
                <line x1="4.8" y1="4.5" x2="7.4" y2="2.9"/>
                <line x1="17.2" y1="1.8" x2="19.8" y2="3.4"/>
                <line x1="16.6" y1="2.9" x2="19.2" y2="4.5"/>
                <line x1="4.2" y1="12.6" x2="6.8" y2="14.2"/>
                <line x1="4.8" y1="11.5" x2="7.4" y2="13.1"/>
                <line x1="17.2" y1="14.2" x2="19.8" y2="12.6"/>
                <line x1="16.6" y1="13.1" x2="19.2" y2="11.5"/>
            </g>
            @break
    @endswitch
</svg>
