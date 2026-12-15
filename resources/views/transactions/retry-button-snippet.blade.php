{{--
    Snippet untuk resources/views/transactions/index.blade.php.

    View aslinya tidak saya sertakan penuh — kemungkinan besar sudah Anda
    modifikasi setelah paket sebelumnya. Tempel tiga bagian di bawah ke
    tempat yang sesuai, mengikuti pola tombol "Refresh Status" yang sudah ada.
--}}

{{-- ============================================================
     1. Tombol di kolom Aksi tabel — HANYA tampil untuk transaksi
        gagal terkirim (status error, trx_id kosong). Taruh persis
        di sebelah tombol Refresh Status yang sudah ada.
     ============================================================ --}}
<script>
    // Sisipkan blok ini ke dalam fungsi yang merender kolom Aksi,
    // sebagai kondisi tambahan sebelum/sesudah tombol refresh.
    function retryButtonHtml(row) {
        // Hanya tampil bila: belum pernah terkirim ke provider (trx_id kosong)
        // DAN statusnya error DAN sudah lunas/manual — persis validasi server.
        const canRetry = !row.trx_id && row.status === 'error' &&
            ['paid', 'manual'].includes(row.payment_status);

        if (!canRetry) return '';

        return `<button type="button" class="icon-action text-warning" title="Kirim Ulang ke Provider"
                    onclick="retryTransaction(${row.id})">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>`;
    }

    function retryTransaction(id) {
        confirmAction({
            title: 'Kirim Ulang ke Provider?',
            text: 'Pastikan saldo provider (Digiflazz) sudah cukup sebelum mengirim ulang. Pembayaran pelanggan sudah diverifikasi — ini hanya mencoba lagi mengirim pesanannya ke provider.',
            confirmText: 'Ya, Kirim Ulang'
        }, () => {
            showLoadingIos('Mengirim ulang ke provider...');

            $.ajax({
                url: `${window.vipRoutes ? window.vipRoutes.item : '{{ route('transactions.index') }}'}/${id}/retry`,
                type: 'POST',
                data: { _token: csrfToken },
                timeout: 120000,
                success: function(res) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: res.trx_id ? 'success' : 'info',
                        title: res.trx_id ? 'Berhasil' : 'Diproses',
                        text: res.message
                    }).then(() => reloadTable());
                },
                error: function(xhr) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Gagal',
                        text: xhr.responseJSON?.message || 'Terjadi kesalahan.'
                    });
                }
            });
        });
    }
</script>

{{-- ============================================================
     2. Route yang dipakai di atas. Pastikan objek window.vipRoutes
        (atau variabel routes serupa yang dipakai view Anda) sudah
        berisi base URL /transactions/item — samakan dengan pola
        yang dipakai tombol Refresh Status yang sudah ada.
     ============================================================ --}}

{{--
    Contoh bila view Anda memakai variabel `routes.item` seperti pola
    modul lain (bukan window.vipRoutes):

    const routes = {
        ...,
        item: "{{ route('transactions.index') }}",
    };

    Lalu panggilan AJAX di atas diganti: `${routes.item}/${id}/retry`
--}}
