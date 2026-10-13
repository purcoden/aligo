{{--
    Kartu statistik dashboard. Warna HANYA di kotak ikon (nada $tone), bukan garis
    di sisi kartu: kartu tetap netral (border tipis, radius token).
    Variabel: $icon, $label, $value, $tone (neutral|warning|info|success|danger).
--}}
<div class="ag-stat ag-stat--{{ $tone ?? 'neutral' }}">
    <span class="ag-stat__icon" aria-hidden="true"><x-ag-icon :name="$icon" /></span>
    <div class="ag-stat__body">
        <p class="ag-stat__label">{{ $label }}</p>
        <p class="ag-stat__value">{{ $value }}</p>
    </div>
</div>
