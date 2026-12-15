{{-- Modal detail layanan + pengaturan harga jual (gaya iOS, mengikuti
     dialog "Mulai Tahap" pada modul Produksi). --}}
<div class="modal fade modal-ios" id="serviceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="svcTitle">Detail Layanan</h6>
                <span class="modal-subtitle" id="svcGame">-</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Harga modal mengikuti tier <strong>{{ ucfirst(config('vipayment.price_tier', 'basic')) }}</strong>
                    dan berubah otomatis setiap sinkronisasi. Margin di bawah ini tidak ikut tertimpa.
                </div>

                <div class="ios-group-title">Informasi Layanan</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Gambar produk</span>
                        <span class="value d-inline-flex align-items-center gap-2"><span id="svcImage"></span><small class="text-muted" id="svcImageNote">-</small></span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Kode</span>
                        <span class="value service-code text-pink-brand" id="svcCode">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status Provider</span>
                        <span class="value" id="svcStatus">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Sinkron Terakhir</span>
                        <span class="value" id="svcSynced">-</span>
                    </div>
                </div>

                <div class="ios-group-title">Harga Modal</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Basic</span>
                        <span class="value" id="svcPriceBasic">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Premium</span>
                        <span class="value" id="svcPricePremium">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Special</span>
                        <span class="value" id="svcPriceSpecial">-</span>
                    </div>
                </div>

                <div id="svcMetaWrap" class="d-none">
                    <div class="ios-group-title">Detail Tambahan</div>
                    <div class="ios-group" id="svcMeta"></div>
                </div>

                <div id="svcDescWrap" class="d-none">
                    <div class="ios-group-title">Keterangan</div>
                    <div class="ios-group">
                        <ul class="ios-desc" id="svcDesc"></ul>
                    </div>
                </div>

                <div class="ios-group-title">Pengaturan Jual</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label>Grup Nominal</label>
                        <input type="text" id="svcNominalGroup" class="form-control" list="svcNominalGroupList"
                            maxlength="60" placeholder="Kosongkan untuk grup reguler (mis. Diamonds)">
                        <datalist id="svcNominalGroupList">
                            @foreach ($nominalGroups ?? [] as $group)
                                <option value="{{ $group }}"></option>
                            @endforeach
                        </datalist>
                        <span class="ios-hint">Nominal dengan grup yang sama akan tampil sebagai satu bagian di
                            halaman produk (mis. "Weekly Pass", "Monthly Bundle").</span>
                    </div>
                    <div class="ios-item">
                        <label>Jenis Margin</label>
                        <select id="svcMarginType" class="form-select">
                            <option value="percent">Persen (%)</option>
                            <option value="flat">Nominal (Rp)</option>
                        </select>
                    </div>
                    <div class="ios-item">
                        <label>Nilai Margin</label>
                        <input type="number" id="svcMarginValue" class="form-control" min="0" step="0.01"
                            value="0">
                        <span class="ios-hint" id="svcMarginHint">Harga jual dihitung dari harga modal.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Aktif di etalase</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="svcIsActive">
                            <span></span>
                        </label>
                    </div>
                </div>

                <div class="ios-price">
                    <div>
                        <div class="cap">Modal</div>
                        <div class="amount" id="svcBasePrice">-</div>
                    </div>
                    <i class="fa-solid fa-arrow-right" style="color:#c7c7cc;"></i>
                    <div class="text-end">
                        <div class="cap">Harga Jual</div>
                        <div class="amount sell" id="svcSellPrice">-</div>
                        <div id="svcProfit" class="mt-1">-</div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveService">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>
