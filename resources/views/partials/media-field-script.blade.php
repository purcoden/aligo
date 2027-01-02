{{-- Helper field gambar: pratinjau, drag & drop, dan pengecekan dimensi di
     sisi klien. Server tetap memvalidasi ulang (exact width/height, atau
     rasio kalau spec.ratios diisi — lihat ServiceCategoryController::rules()).

     spec.ratios (opsional): array pasangan [w,h] rasio yang diizinkan, mis.
     [[1,1],[2,3]]. Kalau diisi, field ini validasi RASIO (dengan toleransi
     pembulatan pixel), bukan dimensi pixel persis — dipakai kategori
     katalog. Field lain (banner/artikel) tidak mengisi ini sama sekali,
     jadi tetap jalur lama: exact width/height match, tidak berubah. --}}
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    window.MediaField = function(selector, spec) {
        const root = document.querySelector(selector);
        const input = root.querySelector('input[type="file"]');
        const preview = root.querySelector('.media-preview');
        const error = root.parentElement.querySelector('.media-error');
        const meta = root.parentElement.querySelector('.media-meta');
        const clear = meta ? meta.querySelector('[data-role="clear"]') : null;
        const dimensionsLabel = meta ? meta.querySelector('[data-role="dimensions"]') : null;

        function matchesAllowedRatio(width, height, ratios, tolerance) {
            const actual = width / height;
            return ratios.some(([rw, rh]) => Math.abs(actual - (rw / rh)) < tolerance);
        }

        let objectUrl = null;
        let removed = false;

        function showError(message) {
            if (!error) return;
            error.textContent = message || '';
            error.style.display = message ? 'block' : 'none';
        }

        function paint(url, dims) {
            if (url) {
                preview.src = url;
                root.classList.add('has-file');
                // Rasio pratinjau ikut rasio berkas yang benar-benar dipilih
                // (relevan untuk field dengan spec.ratios, mis. 1:1 vs 2:3) —
                // field exact-match (banner/artikel) tidak berubah karena
                // dims selalu sama dengan ukuran yang sudah pasti diterima.
                if (dims) preview.style.aspectRatio = `${dims.width} / ${dims.height}`;
            } else {
                preview.removeAttribute('src');
                root.classList.remove('has-file');
            }
            if (meta) meta.style.display = url ? 'flex' : 'none';
            if (dimensionsLabel) dimensionsLabel.textContent = dims ? `${dims.width} × ${dims.height} px` : '';
        }

        function revoke() {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
        }

        function measure(file) {
            return new Promise(resolve => {
                const url = URL.createObjectURL(file);
                const image = new Image();
                image.onload = () => {
                    resolve({
                        width: image.naturalWidth,
                        height: image.naturalHeight,
                        url
                    });
                };
                image.onerror = () => {
                    URL.revokeObjectURL(url);
                    resolve(null);
                };
                image.src = url;
            });
        }

        async function accept(file) {
            showError('');

            if (!file) return;

            if (file.size > spec.maxKb * 1024) {
                input.value = '';
                showError(`Ukuran berkas maksimal ${(spec.maxKb / 1024).toFixed(1)} MB.`);
                return;
            }

            const size = await measure(file);

            if (!size) {
                input.value = '';
                showError('Berkas tidak dapat dibaca sebagai gambar.');
                return;
            }

            if (spec.ratios && spec.ratios.length) {
                if (!matchesAllowedRatio(size.width, size.height, spec.ratios, spec.ratioTolerance || 0.02)) {
                    URL.revokeObjectURL(size.url);
                    input.value = '';
                    const ratioLabels = spec.ratios.map(([rw, rh]) => `${rw}:${rh}`).join(' atau ');
                    showError(
                        `Rasio gambar harus ${ratioLabels}. Berkas ini ${size.width} × ${size.height} px.`
                    );
                    return;
                }
            } else if (size.width !== spec.width || size.height !== spec.height) {
                URL.revokeObjectURL(size.url);
                input.value = '';
                showError(
                    `Ukuran gambar harus tepat ${spec.width} × ${spec.height} px. Berkas ini ${size.width} × ${size.height} px.`
                );
                return;
            }

            revoke();
            objectUrl = size.url;
            removed = false;
            paint(objectUrl, size);
        }

        root.addEventListener('click', () => input.click());

        input.addEventListener('change', event => accept(event.target.files[0]));

        ['dragenter', 'dragover'].forEach(name => root.addEventListener(name, event => {
            event.preventDefault();
            root.classList.add('is-dragging');
        }));

        ['dragleave', 'drop'].forEach(name => root.addEventListener(name, event => {
            event.preventDefault();
            root.classList.remove('is-dragging');
        }));

        root.addEventListener('drop', event => {
            const file = event.dataTransfer.files[0];
            if (!file) return;
            input.files = event.dataTransfer.files;
            accept(file);
        });

        if (clear) {
            clear.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                revoke();
                input.value = '';
                removed = true;
                showError('');
                paint(null);
            });
        }

        return {
            /** Isi ulang saat modal dibuka. */
            reset(existingUrl) {
                revoke();
                input.value = '';
                removed = false;
                showError('');

                if (!existingUrl) {
                    paint(null);
                    return;
                }

                // Ukur gambar yang sudah tersimpan supaya pratinjau memakai
                // rasio aslinya (relevan untuk field dengan spec.ratios,
                // yang sekarang bisa 1:1 ATAU 2:3, bukan satu rasio tetap).
                const probe = new Image();
                probe.onload = () => paint(existingUrl, { width: probe.naturalWidth, height: probe.naturalHeight });
                probe.onerror = () => paint(existingUrl);
                probe.src = existingUrl;
            },
            file() {
                return input.files[0] || null;
            },
            isEmpty() {
                return !root.classList.contains('has-file');
            },
            /** True bila pengguna menghapus gambar lama tanpa menggantinya. */
            isRemoved() {
                return removed && !input.files[0];
            },
            showError,
        };
    };
</script>
