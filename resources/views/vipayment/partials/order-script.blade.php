{{-- Logika pemesanan, dipakai halaman Layanan dan halaman Transaksi.
     Membutuhkan: jQuery, SweetAlert2 + helper iOS, dan window.vipRoutes. --}}
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (function() {
        let orderService = null;

        function money(v) {
            return 'Rp' + Number(v || 0).toLocaleString('id-ID');
        }

        function fieldError(xhr) {
            const errors = xhr.responseJSON?.errors;
            const first = errors ? Object.values(errors)[0]?.[0] : null;
            return first || xhr.responseJSON?.message || 'Terjadi kesalahan.';
        }

        function show(el, visible) {
            $(el).toggleClass('d-none', !visible);
        }

        /** Bentuk form ditentukan katalog, bukan sebaliknya. */
        function configureForm(s) {
            const isGame = s.kind === 'game';
            const isJoki = isGame && !!s.joki;
            const isSocial = s.kind === 'social';

            $('#ordTarget, #ordZone, #ordAdditional').val('');
            $('#ordQuantity').val(s.min || 1);

            if (isJoki) {
                $('#ordTargetLabel').text('Email / Username Akun');
                $('#ordTargetHint').text('Akun yang akan dikerjakan joki.');
                $('#ordZoneLabel').text('Password Akun');
            } else if (isGame) {
                $('#ordTargetLabel').text('User ID');
                $('#ordTargetHint').text('ID akun game tujuan.');
                $('#ordZoneLabel').text('Server (opsional)');
            } else if (isSocial) {
                $('#ordTargetLabel').text('Link / Username Target');
                $('#ordTargetHint').text('Sesuai ketentuan layanan.');
            } else {
                $('#ordTargetLabel').text('Nomor Tujuan');
                $('#ordTargetHint').text('Nomor pelanggan atau nomor HP.');
            }

            // Cek nickname hanya tersedia untuk segelintir game yang didukung
            // provider; kode game-nya dipetakan di config/vipayment.php.
            const canNickname = isGame && !isJoki && !!s.nickname;
            const canStock = isGame && !isJoki && !!s.stock_check;

            if (canNickname && s.nickname.zone_required) {
                $('#ordZoneLabel').text('Server');
                $('#ordZone').attr('placeholder', 'Wajib untuk cek nickname');
            } else {
                $('#ordZone').removeAttr('placeholder');
            }

            show('#ordZoneWrap', isGame);
            show('#ordAdditionalWrap', isJoki);
            show('#ordQuantityWrap', isSocial || isJoki);
            show('#ordCheckWrap', canNickname || canStock);
            show('#btnCheckNickname', canNickname);
            show('#btnCheckStock', canStock);

            // Angka hasil rotasi terakhir (vipayment:sync-stock) supaya operator
            // tidak perlu menembak provider hanya untuk melihat sisa stok. Tombol
            // tetap ada: yang ditampilkan di sini bisa berumur beberapa menit.
            $('#btnCheckStockLabel').text(
                canStock && s.stock !== null && s.stock !== undefined ?
                `Stok: ${Number(s.stock).toLocaleString('id-ID')}` :
                'Cek Stok'
            );

            $('#ordQuantityHint').text(
                s.min || s.max ?
                `Rentang ${Number(s.min || 1).toLocaleString('id-ID')} - ${Number(s.max || 0).toLocaleString('id-ID')}` :
                ''
            );

            updateTotal();
        }

        function updateTotal() {
            if (!orderService) return;
            const qty = $('#ordQuantityWrap').hasClass('d-none') ? 1 : Math.max(1, Number($('#ordQuantity').val() ||
                1));
            // Harga Sosial Media per 1000 unit (lihat VipService::sellPriceFor()).
            const unit = orderService.kind === 'social' ? 1000 : 1;
            $('#ordTotal').text(money(Math.ceil(orderService.sell_price * qty / unit)));
        }

        /**
         * Dipanggil dari halaman Layanan. Properti service yang dipakai:
         * id, kind, code, name, sell_price, lalu joki / min / max bila ada.
         */
        window.openOrderModal = function(service) {
            orderService = service;
            resetCustomerPicker();
            $('#ordServiceName').text(service.name);
            $('#ordServiceCode').text(service.code);
            configureForm(service);
            $('#orderModal').modal('show');
        };

        // ------------------------------------------------------------------
        // Pemilih pelanggan (hanya jalur admin — storefront memakai token)
        // ------------------------------------------------------------------
        let selectedCustomer = null;

        function resetCustomerPicker() {
            selectedCustomer = null;
            $('#ordCustomerId').val(''); $('#ordReason').val('');
            $('#ordCustomerSearch').val('').removeClass('d-none');
            $('#ordCustomerResults').addClass('d-none').empty();
            $('.customer-chip').remove();
            $('#ordGuestWrap').removeClass('d-none');
            $('#ordGuestName, #ordGuestPhone').val('');
        }

        function pickCustomer(customer) {
            selectedCustomer = customer;
            $('#ordCustomerId').val(customer.id);
            $('#ordCustomerSearch').addClass('d-none');
            $('#ordCustomerResults').addClass('d-none').empty();
            $('.customer-chip').remove();

            $('#ordCustomerSearch').after(
                `<span class="customer-chip"><i class="fa-solid fa-user"></i> ${escapeHtml(customer.name)}
                 <button type="button" data-action="clear-order-customer"><i class="fa-solid fa-xmark"></i></button></span>`
            );

            // Kontak sudah melekat pada akun, jadi field tamu tidak relevan lagi.
            $('#ordGuestWrap').addClass('d-none');
        }

        window.clearOrderCustomer = resetCustomerPicker;
        $(document).on('click', '[data-action="clear-order-customer"]', resetCustomerPicker);

        function escapeHtml(v) {
            return String(v ?? '').replace(/[&<>"']/g, m => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            } [m]));
        }

        function searchCustomers(term) {
            if (!window.vipRoutes.customerSearch) return;

            $.ajax({
                url: window.vipRoutes.customerSearch,
                type: 'GET',
                data: {
                    q: term
                },
                headers: {
                    'Accept': 'application/json'
                },
                success: function(res) {
                    const box = $('#ordCustomerResults').empty();

                    if (!res.data.length) {
                        box.append('<div class="p-2 text-muted" style="font-size:12.5px;">Tidak ditemukan</div>')
                            .removeClass('d-none');
                        return;
                    }

                    res.data.forEach(c => {
                        box.append(
                            `<button type="button" data-id="${c.id}">${escapeHtml(c.name)}
                             <span class="cr-meta">${escapeHtml(c.username)} &middot; ${escapeHtml(c.phone)}</span></button>`
                        ).data(`c${c.id}`, c);
                    });

                    box.removeClass('d-none');
                },
                error: () => $('#ordCustomerResults').addClass('d-none')
            });
        }

        function submitOrder() {
            if (!orderService) return;

            const target = $('#ordTarget').val().trim();
            if (!target) {
                Swal.fire({
                    ...iosConfig,
                    icon: 'warning',
                    title: 'Belum lengkap',
                    text: 'Data tujuan wajib diisi.'
                });
                return;
            }

            const reason = ($('#ordReason').val() || '').trim();
            if (reason.length < 10) {
                Swal.fire({
                    ...iosConfig,
                    icon: 'warning',
                    title: 'Belum lengkap',
                    text: 'Alasan order manual wajib diisi (minimal 10 karakter).'
                });
                return;
            }

            const qtyVisible = !$('#ordQuantityWrap').hasClass('d-none');

            confirmAction({
                title: 'Kirim Pesanan?',
                text: `${orderService.name} ke ${target} — ${$('#ordTotal').text()}. Saldo akan terpotong dan pesanan tidak bisa dibatalkan.`,
                confirmText: 'Ya, Pesan'
            }, () => {
                const btn = $('#btnSubmitOrder').prop('disabled', true);
                showLoadingIos('Mengirim pesanan...');

                $.ajax({
                    url: window.vipRoutes.order,
                    type: 'POST',
                    data: {
                        _token: window.vipRoutes.csrf,
                        service_id: orderService.id,
                        target: target,
                        zone: $('#ordZone').val(),
                        additional_data: $('#ordAdditional').val(),
                        quantity: qtyVisible ? $('#ordQuantity').val() : 1,
                        customer_id: $('#ordCustomerId').val() || '',
                        customer_name: $('#ordGuestName').val(),
                        customer_phone: $('#ordGuestPhone').val(),
                        reason: reason,
                    },
                    timeout: 120000,
                    success: function(res) {
                        Swal.close();
                        $('#orderModal').modal('hide');
                        Swal.fire({
                                ...iosConfig,
                                icon: 'success',
                                title: 'Pesanan Terkirim',
                                text: res.message
                            })
                            .then(() => {
                                if (typeof window.onOrderPlaced === 'function') window
                                    .onOrderPlaced(res);
                            });
                    },
                    error: function(xhr) {
                        Swal.close();
                        Swal.fire({
                            ...iosConfig,
                            icon: 'error',
                            title: 'Gagal',
                            text: fieldError(xhr)
                        });
                    },
                    complete: () => btn.prop('disabled', false)
                });
            });
        }

        function checkNickname() {
            const target = $('#ordTarget').val().trim();
            if (!orderService || !target) return;

            showLoadingIos('Mengecek nickname...');

            $.ajax({
                url: `${window.vipRoutes.item}/${orderService.id}/nickname`,
                type: 'POST',
                data: {
                    _token: window.vipRoutes.csrf,
                    target: target,
                    zone: $('#ordZone').val()
                },
                success: function(res) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'success',
                        title: 'Akun Ditemukan',
                        text: res.message
                    });
                },
                error: function(xhr) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Tidak Ditemukan',
                        text: fieldError(xhr)
                    });
                }
            });
        }

        function checkStock() {
            if (!orderService) return;

            showLoadingIos('Mengecek stok...');

            $.ajax({
                url: `${window.vipRoutes.item}/${orderService.id}/stock`,
                type: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                success: function(res) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: res.available ? 'info' : 'warning',
                        title: 'Stok Layanan',
                        text: res.message
                    });
                },
                error: function(xhr) {
                    Swal.close();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Gagal',
                        text: fieldError(xhr)
                    });
                }
            });
        }

        $(function() {
            $('#ordQuantity').on('input', updateTotal);

            let customerTimer;
            $('#ordCustomerSearch').on('keyup', function() {
                const term = $(this).val().trim();
                clearTimeout(customerTimer);

                if (term.length < 2) {
                    $('#ordCustomerResults').addClass('d-none').empty();
                    return;
                }

                customerTimer = setTimeout(() => searchCustomers(term), 350);
            });

            $('#ordCustomerResults').on('click', 'button[data-id]', function() {
                const id = Number($(this).data('id'));
                pickCustomer($('#ordCustomerResults').data(`c${id}`));
            });

            $('#btnSubmitOrder').on('click', submitOrder);
            $('#btnCheckNickname').on('click', checkNickname);
            $('#btnCheckStock').on('click', checkStock);
        });
    })();
</script>
