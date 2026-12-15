{{-- Modal pemesanan. Field yang tampil menyesuaikan katalog:
     game biasa (ID + zone), game joki (akun + password + data tambahan),
     prepaid (nomor tujuan), sosial media (target + jumlah). --}}
<div class="modal fade modal-ios" id="orderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title">Pesan Layanan</h6>
                <span class="modal-subtitle" id="ordServiceName">-</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Pesanan langsung diteruskan ke provider (Digiflazz), memotong saldo provider, dan tidak bisa dibatalkan.
                    Pastikan data tujuan sudah benar.
                </div>

                <div class="ios-group-title">Pelanggan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="ordCustomer">Atas Nama</label>
                        <input type="text" id="ordCustomerSearch" class="form-control" autocomplete="off"
                            placeholder="Ketik nama, username, atau nomor WhatsApp">
                        <input type="hidden" id="ordCustomerId">
                        <div id="ordCustomerResults" class="customer-results d-none"></div>
                        <span class="ios-hint" id="ordCustomerHint">
                            Kosongkan untuk pesanan tanpa akun — isi kontak di bawah.
                        </span>
                    </div>
                    <div class="ios-item" id="ordGuestWrap">
                        <label for="ordGuestName">Kontak Pembeli (opsional)</label>
                        <input type="text" id="ordGuestName" class="form-control mb-2" maxlength="120"
                            placeholder="Nama pembeli">
                        <input type="text" id="ordGuestPhone" class="form-control" maxlength="24"
                            placeholder="No. WhatsApp">
                    </div>
                </div>

                <div class="ios-group-title">Alasan Order Manual</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="ordReason">Alasan / catatan (wajib)</label>
                        <textarea id="ordReason" class="form-control" rows="2" maxlength="500"
                            placeholder="Mis. kompensasi pesanan gagal #FAV-XXXX, pembayaran tunai di toko"></textarea>
                        <span class="ios-hint">Order ini tidak dibayar lewat sistem, tidak dihitung sebagai omzet, dan tercatat atas nama Anda.</span>
                    </div>
                </div>

                <div class="ios-group-title">Tujuan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label id="ordTargetLabel">ID / Nomor Tujuan</label>
                        <input type="text" id="ordTarget" class="form-control" autocomplete="off">
                        <span class="ios-hint" id="ordTargetHint"></span>
                    </div>

                    <div class="ios-item d-none" id="ordZoneWrap">
                        <label id="ordZoneLabel">Server</label>
                        <input type="text" id="ordZone" class="form-control" autocomplete="off">
                    </div>

                    <div class="ios-item d-none" id="ordAdditionalWrap">
                        <label>Data Tambahan</label>
                        <input type="text" id="ordAdditional" class="form-control"
                            placeholder="Login|Nickname|Hero|Catatan" autocomplete="off">
                        <span class="ios-hint">Pisahkan setiap bagian dengan tanda |</span>
                    </div>

                    <div class="ios-item d-none" id="ordQuantityWrap">
                        <label>Jumlah</label>
                        <input type="number" id="ordQuantity" class="form-control" min="1" value="1">
                        <span class="ios-hint" id="ordQuantityHint"></span>
                    </div>
                </div>

                <div class="d-flex gap-2 mb-3 d-none" id="ordCheckWrap">
                    <button type="button" class="btn btn-ios-cancel flex-fill" id="btnCheckNickname"
                        style="border-radius:10px; padding:9px;">
                        <i class="fa-solid fa-user-check me-1"></i> Cek Nickname
                    </button>
                    <button type="button" class="btn btn-ios-cancel flex-fill" id="btnCheckStock"
                        style="border-radius:10px; padding:9px;">
                        <i class="fa-solid fa-boxes-stacked me-1"></i> <span id="btnCheckStockLabel">Cek Stok</span>
                    </button>
                </div>

                <div class="ios-price">
                    <div>
                        <div class="cap">Kode</div>
                        <div class="amount" id="ordServiceCode" style="font-size:14px;">-</div>
                    </div>
                    <div class="text-end">
                        <div class="cap">Total Harga Jual</div>
                        <div class="amount sell" id="ordTotal">-</div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSubmitOrder">
                    <i class="fa-solid fa-paper-plane me-1"></i> Pesan Sekarang
                </button>
            </div>

        </div>
    </div>
</div>

<style>
    .customer-results {
        margin-top: 6px;
        border: .55px solid rgba(60, 60, 67, .2);
        border-radius: 10px;
        background: #fff;
        max-height: 190px;
        overflow-y: auto;
    }

    .customer-results button {
        display: block;
        width: 100%;
        text-align: left;
        border: none;
        background: transparent;
        padding: 9px 12px;
        font-size: 13px;
        border-bottom: .55px solid #efeff4;
    }

    .customer-results button:last-child {
        border-bottom: none;
    }

    .customer-results button:hover {
        background: rgba(236, 0, 140, .06);
    }

    .customer-results .cr-meta {
        display: block;
        font-size: 11.5px;
        color: #8e8e93;
    }

    .customer-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: rgba(236, 0, 140, .08);
        color: #ec008c;
        border-radius: 8px;
        padding: 5px 10px;
        font-size: 12.5px;
        font-weight: 600;
        margin-top: 6px;
    }

    .customer-chip button {
        border: none;
        background: transparent;
        color: inherit;
        line-height: 1;
        padding: 0;
    }
</style>
