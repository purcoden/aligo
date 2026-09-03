{{-- Helper field gambar: pratinjau, drag & drop, dan pengecekan dimensi di
     sisi klien. Server tetap memvalidasi ulang lewat aturan `dimensions:`. --}}
<script>
    window.MediaField = function(selector, spec) {
        const root = document.querySelector(selector);
        const input = root.querySelector('input[type="file"]');
        const preview = root.querySelector('.media-preview');
        const error = root.parentElement.querySelector('.media-error');
        const meta = root.parentElement.querySelector('.media-meta');
        const clear = meta ? meta.querySelector('[data-role="clear"]') : null;

        let objectUrl = null;
        let removed = false;

        function showError(message) {
            if (!error) return;
            error.textContent = message || '';
            error.style.display = message ? 'block' : 'none';
        }

        function paint(url) {
            if (url) {
                preview.src = url;
                root.classList.add('has-file');
            } else {
                preview.removeAttribute('src');
                root.classList.remove('has-file');
            }
            if (meta) meta.style.display = url ? 'flex' : 'none';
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

            if (size.width !== spec.width || size.height !== spec.height) {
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
            paint(objectUrl);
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
                paint(existingUrl || null);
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
