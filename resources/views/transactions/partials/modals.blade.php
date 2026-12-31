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

                <div class="ios-group-title">Pembeli</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Nama</span>
                        <span class="value" id="trxBuyerName">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Email</span>
                        <span class="value text-break" id="trxBuyerEmail">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">No. Telepon</span>
                        <span class="value" id="trxBuyerPhone">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Akun</span>
                        <span class="value" id="trxBuyerAccount">-</span>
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
                        <span class="label">Server</span>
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

                {{-- Panel Keputusan Harga Seller (Dynamic Seller Price Protection < Rp50) --}}
                <div id="trxPriceDecisionWrap" class="d-none">
                    <div class="ios-group-title text-danger">
                        <i class="fa-solid fa-shield-halved me-1"></i> Proteksi Kenaikan Harga Seller
                    </div>
                    <div class="ios-group" style="border:1.5px solid #dc3545;">
                        <div class="ios-row">
                            <span class="label">Status Keputusan</span>
                            <span class="value" id="pdStateBadge">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Seller / SKU</span>
                            <span class="value service-code" id="pdSellerSku">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Harga Jual Pelanggan</span>
                            <span class="value fw-semibold" id="pdSellPrice">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Modal Sebelumnya</span>
                            <span class="value text-muted" id="pdOriginalCost">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Modal Aktual Seller</span>
                            <span class="value fw-bold text-danger" id="pdActualCost">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Biaya Payment Gateway</span>
                            <span class="value" id="pdGatewayFee">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Biaya Variabel Lain</span>
                            <span class="value" id="pdOtherCosts">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Pendapatan Bersih ALIGO</span>
                            <span class="value fw-semibold" id="pdNetRevenue">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Keuntungan Bersih Aktual</span>
                            <span class="value fw-bold" id="pdNetProfit">-</span>
                        </div>

                        <div id="pdLossAlert" class="ios-item d-none" style="background:#fff5f5; border-top:1px solid #f5c2c7;">
                            <div class="small text-danger fw-semibold mb-1">
                                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                PERINGATAN KERUGIAN: Melanjutkan transaksi ini akan menimbulkan kerugian bersih sebesar <span id="pdLossAmount">Rp0</span> (tidak ada tagihan tambahan ke pelanggan).
                            </div>
                        </div>

                        <div id="pdEstimatedNotice" class="ios-item d-none" style="background:#fffbeb; border-top:1px solid #fde68a;">
                            <div class="small text-warning-emphasis mb-1">
                                <i class="fa-solid fa-circle-info me-1"></i>
                                Digiflazz menolak transaksi karena harga seller melebihi batas aman (RC 69). Jika ingin melanjutkan, masukkan harga modal aktual seller yang sudah diverifikasi di Digiflazz (opsional jika katalog sudah tersinkron):
                            </div>
                            <input type="number" min="1" class="form-control form-control-sm mt-1" id="pdOverrideActualCost"
                                   placeholder="Modal aktual terverifikasi (Rp) — kosongkan untuk pakai data sistem">
                        </div>

                        <div id="pdActionControls" class="ios-item d-none">
                            <div class="form-check mb-2 d-none" id="pdConfirmLossWrap">
                                <input class="form-check-input" type="checkbox" id="pdConfirmLossCheckbox">
                                <label class="form-check-label small text-danger fw-semibold" for="pdConfirmLossCheckbox">
                                    Saya memahami transaksi ini merugi dan menyetujui selisih biaya ditanggung ALIGO tanpa menagih pelanggan.
                                </label>
                            </div>
                            <div class="mb-2">
                                <input type="text" maxlength="500" class="form-control form-control-sm" id="pdAdminNote"
                                       placeholder="Catatan keputusan untuk LANJUTKAN (opsional)">
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-warning fw-bold flex-fill" id="btnPriceContinue"
                                        onclick="submitPriceDecision('continue')">
                                    <i class="fa-solid fa-check me-1"></i> LANJUTKAN
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary fw-bold flex-fill" id="btnPriceCancel"
                                        onclick="submitPriceDecision('cancel')">
                                    <i class="fa-solid fa-clock me-1"></i> JANGAN LANJUTKAN
                                </button>
                            </div>
                            <span class="ios-hint d-block mt-1">
                                LANJUTKAN: kirim ke seller/SKU yang sama setelah cek saldo Digiflazz. JANGAN LANJUTKAN: tanpa efek sistem — transaksi tetap menunggu keputusan admin untuk diputuskan nanti.
                            </span>
                        </div>

                        <div id="pdAuditTrail" class="ios-item d-none" style="background:#f8f9fa; font-size:12.5px;"></div>
                    </div>
                </div>

                {{-- Status Antrean Saldo Digiflazz (otomatis lanjut setelah deposit) --}}
                <div id="trxBalanceQueueWrap" class="d-none">
                    <div class="ios-group-title text-warning-emphasis">
                        <i class="fa-solid fa-hourglass-half me-1"></i> Antrean Saldo Digiflazz
                    </div>
                    <div class="ios-group" style="border:1.5px solid #f59e0b;">
                        <div class="ios-row">
                            <span class="label">Status Penanganan</span>
                            <span class="value" id="bqStatusBadge">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Waktu Kendala</span>
                            <span class="value" id="bqFailedAt">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Percobaan Otomatis</span>
                            <span class="value" id="bqAttempts">-</span>
                        </div>
                        <div class="ios-item">
                            <div class="small text-secondary mb-1" id="bqReason">-</div>
                            <span class="ios-hint d-block" id="bqAutoHint"></span>
                        </div>
                    </div>
                </div>

                {{-- Pengiriman Provider, Tombol Kirim Ulang & Riwayat Percobaan --}}
                <div id="trxProviderRetryWrap" class="d-none">
                    <div class="ios-group-title">Pengiriman Provider &amp; Kirim Ulang</div>
                    <div class="ios-group">
                        <div class="ios-row">
                            <span class="label">Ref. Provider</span>
                            <span class="value service-code" id="trxProviderRef">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Status Provider</span>
                            <span class="value" id="trxProviderOutcome">-</span>
                        </div>
                        <div class="ios-row d-none" id="trxProviderApiRespRow">
                            <span class="label">Respons API</span>
                            <span class="value text-break" id="trxProviderApiResp" style="font-size:12.5px;">-</span>
                        </div>
                        <div class="ios-row d-none" id="trxProviderSnRow">
                            <span class="label">SN / Token</span>
                            <span class="value service-code text-break" id="trxProviderSn">-</span>
                        </div>
                        <div class="ios-item d-none" id="trxRetryActionRow">
                            <button type="button" class="btn btn-ios-warning w-100 fw-semibold" id="btnRetryFailedTrx"
                                    onclick="retryFailedFromDetail()">
                                <i class="fa-solid fa-paper-plane me-1"></i> Kirim Ulang
                            </button>
                            <button type="button" class="btn btn-ios-secondary w-100 fw-semibold d-none" id="btnCheckAmbiguousTrx"
                                    onclick="refreshStatus(currentTrxId)">
                                <i class="fa-solid fa-rotate me-1"></i> Cek Status Provider (Ref Sama)
                            </button>
                            <span class="ios-hint d-block mt-1" id="trxRetryHint"></span>
                        </div>
                    </div>

                    <div id="trxAttemptHistoryWrap" class="d-none">
                        <div class="ios-group-title">Riwayat Percobaan Provider</div>
                        <div class="ios-group" id="trxAttemptHistoryList"></div>
                    </div>

                    <div id="trxReplacementWrap" class="d-none">
                        <div class="ios-group-title" id="trxReplacementTitle">Fulfillment Replacement (Internal ALIGO)</div>
                        <div class="ios-group" id="trxReplacementBody"></div>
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

                <div class="ios-group-title">Pembayaran</div>
                <div class="ios-group">
                    <div class="ios-row">
                        <span class="label">Status Bayar</span>
                        <span class="value" id="trxPaymentStatus">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Kanal</span>
                        <span class="value" id="trxPaymentGroup">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxTripayRefRow">
                        <span class="label">Ref. Gateway</span>
                        <span class="value font-monospace" id="trxTripayRef">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxMerchantRefRow">
                        <span class="label">Merchant Ref</span>
                        <span class="value font-monospace" id="trxMerchantRef">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxPayCodeRow">
                        <span class="label">Kode Bayar / VA</span>
                        <span class="value font-monospace" id="trxPayCode">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxPaymentExpiredRow">
                        <span class="label">Batas Bayar</span>
                        <span class="value" id="trxPaymentExpired">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxPaidAtRow">
                        <span class="label">Dibayar</span>
                        <span class="value" id="trxPaidAt">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxTripaySyncRow">
                        <span class="label">Duitku</span>
                        <span class="value">
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;" onclick="syncGatewayPayment()">
                                <i class="fa-solid fa-rotate me-1"></i> Cek Status
                            </button>
                        </span>
                    </div>
                    <div class="ios-row d-none" id="trxPaymentFeeRow">
                        <span class="label">Biaya Layanan</span>
                        <span class="value" id="trxPaymentFee">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxUniqueCodeRow">
                        <span class="label">Kode Unik</span>
                        <span class="value text-pink-brand" id="trxUniqueCode">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxLatePaymentRow">
                        <span class="label">Pembayaran Terlambat</span>
                        <span class="value text-danger">Bukti dikirim setelah batas waktu. Pastikan dana sudah masuk sebelum menyetujui.</span>
                    </div>
                    <div class="ios-row d-none" id="trxManualAccountRow">
                        <span class="label">Rekening Tujuan</span>
                        <span class="value" id="trxManualAccount">-</span>
                    </div>
                    <div class="ios-row d-none" id="trxPaymentRejectRow">
                        <span class="label">Alasan Ditolak</span>
                        <span class="value text-danger" id="trxPaymentReject">-</span>
                    </div>
                </div>

                {{-- Status & Audit Trail Refund (terpisah dari payment_status & fulfillment status) --}}
                <div class="ios-group mt-3 d-none" id="trxRefundSection">
                    <div class="ios-row">
                        <span class="label">Status Refund</span>
                        <span class="value"><span class="badge bg-info text-dark" id="trxRefundStatusBadge">Dana Dikembalikan</span></span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Nominal Refund</span>
                        <span class="value fw-semibold" id="trxRefundAmount">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Mode / Metode</span>
                        <span class="value" id="trxRefundMethod">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Waktu Refund</span>
                        <span class="value" id="trxRefundedAt">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Referensi Bukti</span>
                        <span class="value" id="trxRefundReference">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Pelaksana</span>
                        <span class="value" id="trxRefundActor">-</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Alasan Refund</span>
                        <span class="value" id="trxRefundReason">-</span>
                    </div>
                </div>

                {{-- Form Konfirmasi Refund Manual via WhatsApp (muncul untuk transaksi paid yang belum Refund) --}}
                <div class="ios-group mt-3 d-none" id="trxManualRefundFormWrap">
                    <div class="ios-item">
                        <div class="fw-semibold mb-1">Konfirmasi Refund Manual (WhatsApp)</div>
                        <div class="ios-hint mb-2">Refund diproses manual di luar sistem via WhatsApp. Status utama tetap <strong>Gagal</strong> sampai dana benar-benar dikembalikan ke pelanggan.</div>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="number" min="1" class="form-control form-control-sm" id="manualRefundAmount" placeholder="Nominal Refund (IDR)">
                            </div>
                            <div class="col-6">
                                <input type="text" maxlength="64" class="form-control form-control-sm" id="manualRefundMethod" placeholder="Metode (mis. DANA / BCA via WA)">
                            </div>
                            <div class="col-12">
                                <input type="text" maxlength="120" class="form-control form-control-sm" id="manualRefundReference" placeholder="Referensi / Bukti Refund (opsional jika tersedia)">
                            </div>
                            <div class="col-12">
                                <input type="text" maxlength="500" class="form-control form-control-sm" id="manualRefundReason" placeholder="Alasan Refund (wajib)">
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="manualRefundConfirmed">
                                    <label class="form-check-label small" for="manualRefundConfirmed">
                                        Saya memastikan dana sudah benar-benar dikembalikan ke pelanggan via WhatsApp/manual.
                                    </label>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="button" class="btn btn-sm btn-outline-primary w-100" id="btnSubmitManualRefund" onclick="submitManualRefund()">
                                    <i class="fa-solid fa-rotate-left me-1"></i> Konfirmasi Status Refund
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Muncul HANYA saat payment_status = awaiting_verification (lihat
                     fillModal() di transactions/index.blade.php). Verifikasi bukti
                     transfer manual — lihat VipTransactionController::verifyPayment()/
                     rejectPayment() & PaymentService::approveManualTransfer()/rejectManualTransfer(). --}}
                <div id="trxVerifyWrap" class="d-none">
                    <div class="ios-group-title">Konfirmasi dari Pelanggan</div>
                    <div class="ios-group">
                        <div class="ios-row">
                            <span class="label">Nama Pengirim</span>
                            <span class="value" id="trxSenderName">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Bank / E-Wallet</span>
                            <span class="value" id="trxSenderBank">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Nominal Ditransfer</span>
                            <span class="value" id="trxTransferAmount">-</span>
                        </div>
                        <div class="ios-row">
                            <span class="label">Tanggal Transfer</span>
                            <span class="value" id="trxTransferDate">-</span>
                        </div>
                        <div class="ios-row d-none" id="trxTransferNoteRow">
                            <span class="label">Catatan Pelanggan</span>
                            <span class="value" id="trxTransferNote">-</span>
                        </div>
                    </div>

                    {{-- Peringatan selisih: nominal yang diklaim pelanggan tidak
                         sama dengan tagihan. Bukan penghalang — kadang memang
                         wajar (biaya transfer antar-bank dipotong dari nominal,
                         pelanggan membulatkan) — tapi wajib terlihat sebelum
                         admin menekan Setujui. --}}
                    <div id="trxTransferDiffAlert" class="alert alert-warning d-none"
                         style="border-radius:10px; font-size:12.5px; padding:10px 12px;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        <span id="trxTransferDiffText"></span>
                    </div>

                    <div class="ios-group-title">Bukti Transfer</div>
                    <div class="ios-group">
                        <div class="ios-item">
                            <a id="trxProofLink" href="#" target="_blank" rel="noopener">
                                <img id="trxProofImage" src="" alt="Bukti transfer"
                                     style="max-width:100%; border-radius:10px; border:1px solid #eee; display:block;">
                            </a>
                            <span class="ios-hint">Klik gambar untuk memperbesar di tab baru.</span>
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-2">
                        <button type="button" class="btn btn-ios-confirm flex-fill" id="btnVerifyPayment">
                            <i class="fa-solid fa-check me-1"></i> Setujui
                        </button>
                        <button type="button" class="btn btn-ios-danger flex-fill" id="btnRejectPayment">
                            <i class="fa-solid fa-xmark me-1"></i> Tolak
                        </button>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Tutup</button>
            </div>

        </div>
    </div>
</div>

{{-- Alasan penolakan bukti transfer — modal terpisah supaya admin wajib
     mengisi alasan (pelanggan akan melihat pesan ini lewat email). --}}
<div class="modal fade modal-ios" id="rejectPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px;">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Tolak Bukti Transfer</h6>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="rejectReason">Alasan Penolakan</label>
                        <textarea id="rejectReason" class="form-control" rows="3"
                                  placeholder="Mis. nominal tidak sesuai / bukti tidak jelas / rekening tujuan salah"></textarea>
                        <span class="ios-hint">Pelanggan menerima alasan ini lewat email.</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-danger" id="btnConfirmRejectPayment">
                    <i class="fa-solid fa-xmark me-1"></i> Tolak Bukti
                </button>
            </div>
        </div>
    </div>
</div>
