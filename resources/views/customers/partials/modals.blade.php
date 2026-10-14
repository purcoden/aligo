{{-- Modal tambah/ubah pelanggan storefront. --}}
<div class="modal fade modal-ios" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="custModalTitle">Tambah Pelanggan</h6>
                <span class="modal-subtitle">Akun storefront</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Akun ini terpisah dari user panel admin. Nomor WhatsApp disimpan dalam format 62xxx dan
                    dipakai sebagai identitas login alternatif.
                </div>

                <div class="ios-group-title">Identitas</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="custName">Nama Lengkap</label>
                        <input type="text" id="custName" class="form-control" maxlength="120"
                            placeholder="Masukkan nama lengkap">
                    </div>
                    <div class="ios-item">
                        <label for="custUsername">Username</label>
                        <input type="text" id="custUsername" class="form-control" maxlength="40"
                            placeholder="Masukkan username" autocomplete="off">
                    </div>
                    <div class="ios-item">
                        <label for="custEmail">Alamat Email</label>
                        <input type="email" id="custEmail" class="form-control" maxlength="190"
                            placeholder="Masukkan alamat email">
                    </div>
                    <div class="ios-item">
                        <label for="custPhone">No. WhatsApp</label>
                        <input type="text" id="custPhone" class="form-control" maxlength="24"
                            placeholder="Contoh: 081234567890">
                    </div>
                </div>

                <div class="ios-group-title">Keamanan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="custPassword">Kata Sandi</label>
                        <input type="password" id="custPassword" class="form-control" autocomplete="new-password"
                            placeholder="Masukkan kata sandi">
                        <span class="ios-hint" id="custPasswordHint">Minimal 8 karakter.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Akun Aktif</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="custIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>

                <div class="ios-group d-none" id="custStatsWrap">
                    <div class="ios-row">
                        <span class="label">Total Transaksi</span>
                        <span class="value" id="custStatsCount">0</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Login Terakhir</span>
                        <span class="value" id="custStatsLogin">-</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveCustomer">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>

{{-- Modal detail pelanggan (ikon mata) — cangkang yang sama dengan modal detail Layanan. --}}
<div class="modal fade modal-ios" id="customerDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="cdTitle">Detail Pelanggan</h6>
                <span class="modal-subtitle" id="cdSub">-</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-group-title">Informasi Pelanggan</div>
                <div class="ios-group">
                    <div class="ios-row"><span class="label">Email</span><span class="value" id="cdEmail">-</span></div>
                    <div class="ios-row"><span class="label">WhatsApp</span><span class="value" id="cdPhone">-</span></div>
                    <div class="ios-row"><span class="label">Jenis</span><span class="value" id="cdKind">-</span></div>
                </div>

                <div class="ios-group-title">Ringkasan</div>
                <div class="ios-group">
                    <div class="ios-row"><span class="label">Transaksi</span><span class="value" id="cdTrxCount">0</span></div>
                    <div class="ios-row"><span class="label">Lunas</span><span class="value" id="cdPaidCount">0</span></div>
                    <div class="ios-row"><span class="label">Total Bayar</span><span class="value text-pink-brand" id="cdPaidTotal">-</span></div>
                </div>

                <div class="ios-group-title">Kandidat Identitas Sama <span class="text-lowercase fw-normal">(belum terverifikasi)</span></div>
                <div class="ios-group" id="cdCandidates"></div>

                <div class="ios-group-title">Riwayat Transaksi</div>
                <div class="ios-group" id="cdTrx"></div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Tutup</button>
            </div>

        </div>
    </div>
</div>
