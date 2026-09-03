{{-- Detail transaksi --}}
<div class="modal fade modal-ios" id="trxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="trxTitle">Detail Transaksi</h6>
                <span class="modal-subtitle" id="trxSubtitle">-</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-group-title">Identitas</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Referensi</span>
                        <span class="value service-code text-pink-brand" id="trxReference">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">ID Provider</span>
                        <span class="value service-code" id="trxProviderId">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <span class="value" id="trxStatus">-</span>
                    </div>
                </div>

                <div class="ios-group-title">Pesanan</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Kode Layanan</span>
                        <span class="value service-code" id="trxCode">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Tujuan</span>
                        <span class="value" id="trxTarget">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxZoneRow">
                        <span class="label">Zone</span>
                        <span class="value" id="trxZone">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxAdditionalRow">
                        <span class="label">Data Tambahan</span>
                        <span class="value" id="trxAdditional">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Jumlah</span>
                        <span class="value" id="trxQuantity">-</span>
                    </div>
                </div>

                <div id="trxNoteWrap" class="d-none">
                    <div class="ios-group-title">Catatan Provider</div>
                    <div class="ios-group">
                        <div class="ios-item">
                            <span id="trxNote" style="font-size:13px; color:#3c3c43;"></span>
                        </div>
                    </div>
                </div>

                <div class="ios-group-title">Riwayat</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Dipesan</span>
                        <span class="value" id="trxCreated">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status Terakhir</span>
                        <span class="value" id="trxUpdated">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Oleh</span>
                        <span class="value" id="trxCreator">-</span>
                    </div>
                </div>

                <div class="ios-group-title">Nilai</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Harga Modal</span>
                        <span class="value" id="trxCost">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Harga Jual</span>
                        <span class="value" id="trxSell">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Margin</span>
                        <span class="value text-pink-brand" id="trxProfit">-</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Tutup</button>
            </div>

        </div>
    </div>
</div>
