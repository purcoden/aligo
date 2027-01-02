@section('title', 'Dekorasi Website')
<x-app-layout>
    <style>
        .st-card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 18px;
        }
        .st-theme-option {
            border: 2px solid #e5e7eb;
            border-radius: 14px;
            background: #fff;
            padding: 16px;
            cursor: pointer;
            transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .st-theme-option:hover {
            border-color: #94a3b8;
            transform: translateY(-2px);
        }
        .st-theme-option.is-selected {
            border-color: #0f172a;
            box-shadow: 0 10px 24px -12px rgba(15, 23, 42, .35);
            background: #f8fafc;
        }
        .st-preview-stage {
            background: #0d121c;
            border-radius: 12px;
            padding: 20px 16px 14px;
            display: flex;
            justify-content: center;
        }
        .st-mock-pcard {
            position: relative;
            width: 148px;
            border-radius: 12px;
            background: #141c2c;
            border: 1px solid rgba(255,255,255,.1);
            overflow: visible;
        }
        .st-mock-pcard__decor {
            position: absolute;
            top: -8px;
            left: -6px;
            height: 24px;
            width: auto;
            max-width: calc(100% + 12px);
            z-index: 5;
            pointer-events: none;
        }
        .st-mock-pcard__decor--festive {
            top: -12px;
            left: -7px;
            width: calc(100% + 14px);
            height: auto;
            max-height: 70px;
        }
        .st-mock-pcard__media {
            border-radius: 11px 11px 0 0;
            overflow: hidden;
            aspect-ratio: 3 / 4;
        }
        .st-mock-pcard__media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .st-mock-pcard__footer {
            padding: 8px 6px;
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            color: #f8fafc;
        }
    </style>

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Dekorasi Website (Seasonal Theme Manager)</h5>
                <span class="text-muted small">
                    Kelola dekorasi hari raya pada kartu produk ALIGO — maksimal satu tema aktif, atau nonaktifkan untuk tampilan normal.
                </span>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ url('/?preview_theme=none') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;">
                    <i class="fa-solid fa-eye me-1"></i> Preview Tampilan Normal
                </a>
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success shadow-sm" style="border-radius:12px;">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('seasonal-themes.update') }}">
            @csrf
            @method('PUT')

            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <div class="fw-bold mb-1">Status Dekorasi Kartu Produk</div>
                        <div class="text-muted small">
                            Jika dimatikan, seluruh dekorasi hari raya dihilangkan dan kartu produk tampil bersih/normal.
                        </div>
                    </div>
                    <div class="form-check form-switch fs-5 m-0">
                        <input class="form-check-input" type="checkbox" role="switch" name="is_enabled" id="is_enabled" value="1"
                            {{ old('is_enabled', $setting->is_enabled) ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold ms-1" for="is_enabled">Aktifkan Dekorasi</label>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="fw-bold mb-3">Pilih Tema Hari Raya (7 Tema Bawaan)</div>

                    <div class="st-card-grid">
                        @foreach ($themes as $key => $theme)
                            @php $selected = old('active_theme', $setting->active_theme) === $key; @endphp
                            <label class="st-theme-option {{ $selected ? 'is-selected' : '' }}" data-theme-card="{{ $key }}">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="radio" name="active_theme" value="{{ $key }}"
                                            class="form-check-input m-0" {{ $selected ? 'checked' : '' }}>
                                        <span class="fw-bold">{{ $theme['name'] }}</span>
                                    </div>
                                    <span style="width:12px;height:12px;border-radius:999px;background:{{ $theme['accent'] }};display:inline-block;"></span>
                                </div>

                                <div class="st-preview-stage">
                                    <div class="st-mock-pcard">
                                        <img class="st-mock-pcard__decor {{ $key !== 'christmas' ? 'st-mock-pcard__decor--festive' : '' }}"
                                             src="{{ asset($theme['asset']) }}?v={{ @filemtime(public_path($theme['asset'])) }}"
                                             alt="Dekorasi {{ $theme['name'] }}">
                                        <div class="st-mock-pcard__media">
                                            <img src="{{ asset('assets/aligo/products/wuthering-waves.webp') }}"
                                                 alt="Preview Kartu Produk ALIGO">
                                        </div>
                                        <div class="st-mock-pcard__footer">Wuthering Waves</div>
                                    </div>
                                </div>

                                <div class="small text-muted" style="line-height:1.4;">{{ $theme['description'] }}</div>

                                <div class="mt-auto pt-1 d-flex justify-content-between align-items-center">
                                    <a href="{{ url('/?preview_theme=' . $key) }}" target="_blank" rel="noopener"
                                       class="btn btn-sm btn-outline-primary w-100" style="border-radius:8px;">
                                        <i class="fa-solid fa-up-right-from-square me-1"></i> Preview di Katalog
                                    </a>
                                </div>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-dark px-4 py-2" style="border-radius:10px;">
                    <i class="fa-solid fa-floppy-disk me-2"></i> Simpan &amp; Terapkan Dekorasi
                </button>
            </div>
        </form>
    </div>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.querySelectorAll('input[name="active_theme"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                document.querySelectorAll('[data-theme-card]').forEach(function (card) {
                    card.classList.toggle('is-selected', card.getAttribute('data-theme-card') === radio.value);
                });
            });
        });
    </script>
</x-app-layout>
