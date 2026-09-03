{{--
    Scanner QR Code — mengikuti pola yang sudah dipakai di halaman Kain Keluar
    (resources/views/kain/keluar/index.blade.php) supaya perilakunya konsisten
    di seluruh aplikasi:

      - Preview kamera tampil INLINE di dalam modal (div #qr-reader),
        bukan modal terpisah.
      - Tombol "Tutup Kamera" muncul di bawah preview saat kamera menyala.
      - Input di-set inputmode="none" agar keyboard HP tidak ikut muncul.
      - Satu instance Html5Qrcode dipakai ulang, dihentikan lewat
        getState() === 2 (SCANNING).

    Dipakai untuk Scan QR SPK (semua tahap) dan Scan QR Label Transfer Paper
    (tahap Printing).

    CATATAN: browser hanya mengizinkan kamera pada halaman https:// atau
    http://localhost.
--}}

<script src="https://unpkg.com/html5-qrcode"></script>

<style>
    #qr-reader {
        width: 100%;
        border-radius: 12px;
        overflow: hidden;
        border: none !important;
        margin-bottom: 15px;
        display: none;
        background: #000;
    }

    #qr-reader video {
        width: 100% !important;
        display: block;
    }

    /* Sembunyikan elemen bawaan library yang tidak dipakai */
    #qr-reader__dashboard_section_swaplink,
    #qr-reader img[alt="Info icon"] {
        display: none !important;
    }

    #qr-reader__dashboard_section {
        padding: 10px 14px !important;
        background: #fff;
    }

    #qr-reader__dashboard_section_csr button {
        background: #E62E8E !important;
        color: #fff !important;
        border: none !important;
        border-radius: 9px !important;
        padding: 7px 14px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
    }

    #btn-close-scanner {
        border-radius: 10px;
        font-weight: 600;
        font-size: 14px;
    }

    /* Kotak input scan: field terkunci + tombol kamera */
    .scan-box .form-control[readonly] {
        background-color: #f2f2f7;
        color: #1c1c1e;
        font-weight: 600;
    }

    .scan-box .btn-camera {
        background: #E62E8E;
        color: #fff;
        border: none;
        border-radius: 10px;
        padding: 9px 16px;
        font-weight: 600;
        white-space: nowrap;
    }

    .scan-box .btn-camera:hover {
        background: #c81f77;
        color: #fff;
    }
</style>

@push('js')
    <script>
        let html5QrScanner = null;
        let currentScanTarget = null;

        /**
         * Nyalakan kamera.
         *
         * @param {String} target  'spk' | 'transfer'
         */
        function startScanner(target) {
            currentScanTarget = target;

            // Cegah keyboard HP muncul saat field discan
            $('#scanInput, #bahanInput').attr('inputmode', 'none');
            $('#qr-reader').show();

            if (!html5QrScanner) html5QrScanner = new Html5Qrcode("qr-reader");

            html5QrScanner.start({
                        facingMode: "environment"
                    }, {
                        fps: 10,
                        qrbox: 250
                    },
                    onScanSuccess
                ).then(() => {
                    if ($('#btn-close-scanner').length === 0) {
                        $('<button id="btn-close-scanner" type="button" class="btn btn-danger w-100 mt-2 mb-3">' +
                                '<i class="fa-solid fa-xmark me-2"></i>Tutup Kamera' +
                                '</button>')
                            .insertAfter('#qr-reader');

                        $('#btn-close-scanner').on('click', function() {
                            stopScanner();
                        });
                    }
                })
                .catch((err) => {
                    console.error("Gagal start kamera: ", err);
                    $('#qr-reader').hide();
                    $('#btn-close-scanner').remove();

                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Kamera Gagal',
                        text: window.isSecureContext ?
                            'Pastikan izin kamera diberikan.' :
                            'Kamera diblokir browser karena halaman ini tidak memakai HTTPS.'
                    });
                });
        }

        function stopScanner() {
            $('#scanInput, #bahanInput').removeAttr('inputmode');

            if (html5QrScanner && html5QrScanner.getState() === 2) {
                return html5QrScanner.stop().then(() => {
                    $('#qr-reader').hide();
                    $('#btn-close-scanner').remove();
                });
            }

            $('#qr-reader').hide();
            $('#btn-close-scanner').remove();
            return Promise.resolve();
        }

        function onScanSuccess(decodedText) {
            stopScanner().then(() => {
                const code = String(decodedText).trim();

                if (currentScanTarget === 'spk') {
                    $('#scanInput').val(code);
                    verifyScanCode(code);
                    return;
                }

                // Target lain (mis. label transfer paper) ditangani tiap tahap.
                if (typeof onScanOther === 'function') {
                    onScanOther(currentScanTarget, code);
                }
            });
        }

        /** Kamera dimatikan begitu modal tahap ditutup. */
        $(document).on('hidden.bs.modal', '#stageModal', function() {
            stopScanner();
        });
    </script>
@endpush
