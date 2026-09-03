{{-- CSS modal iOS untuk tahap produksi (detail tugas + popup input). --}}
<style>
    /* ================================================= */
    /* IOS MODAL & COMPONENTS DESIGN SYSTEM              */
    /* (mengikuti template produksi/design-prep/modals)  */
    /* ================================================= */

    .modal.modal-ios .modal-dialog {
        transform: scale(.95);
        transition: transform .25s cubic-bezier(.16, 1, .3, 1), opacity .25s ease;
        opacity: 0;
    }

    .modal.modal-ios.show .modal-dialog {
        transform: scale(1);
        opacity: 1;
    }

    .modal-ios .modal-content {
        background-color: #f2f2f7;
        border-radius: 20px;
        border: none;
        box-shadow: 0 20px 40px rgba(0, 0, 0, .15);
        overflow: hidden;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    }

    .modal-ios .modal-header {
        background-color: rgba(255, 255, 255, .85);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-bottom: .55px solid rgba(60, 60, 67, .15);
        padding: 14px 16px;
    }

    .modal-ios .modal-title {
        font-size: 16px;
        font-weight: 600;
        color: #000;
        letter-spacing: -.3px;
    }

    .modal-ios .modal-body {
        padding: 16px;
        background-color: #f2f2f7;
    }

    .modal-ios .modal-footer {
        background-color: rgba(255, 255, 255, .85);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-top: .55px solid rgba(60, 60, 67, .15);
        padding: 12px 16px;
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }

    .modal-ios .modal-footer .btn {
        flex: 1;
        margin: 0;
        white-space: nowrap;
    }

    /* Grouped list */
    .detail-row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 14px;
        background: #fff;
        border-bottom: .55px solid #efeff4;
        font-size: 14px;
    }

    .detail-row:first-child {
        border-radius: 10px 10px 0 0;
    }

    .detail-row:last-child {
        border-radius: 0 0 10px 10px;
        border-bottom: none;
    }

    .detail-row .label {
        color: #3c3c43;
        flex: 0 0 auto;
    }

    .detail-row .value {
        font-weight: 500;
        color: #000;
        text-align: right;
        min-width: 0;
        word-break: break-word;
    }

    /* Segmented control */
    .modal-ios .nav-pills {
        background: #e3e3e8;
        padding: 3px;
        border-radius: 9px;
        display: flex;
        margin-bottom: 14px !important;
    }

    .modal-ios .nav-pills .nav-item {
        flex: 1 1 0;
        min-width: 0;
    }

    .modal-ios .nav-pills .nav-link {
        display: block;
        width: 100%;
        text-align: center;
        color: #3c3c43;
        font-size: 12.5px;
        font-weight: 500;
        border-radius: 7px;
        padding: 6px 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: all .2s ease;
    }

    .modal-ios .nav-pills .nav-link.active {
        background: #E62E8E;
        color: #fff;
        font-weight: 600;
        box-shadow: 0 3px 8px rgba(0, 0, 0, .12);
    }

    .item-row-mini {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        background: #fff;
        border-radius: 10px;
        margin-bottom: 6px;
        font-size: 13.5px;
        border: .55px solid rgba(0, 0, 0, .04);
    }

    .item-row-mini .item-name {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .item-row-mini .item-length {
        flex: 0 0 84px;
        text-align: right;
        white-space: nowrap;
        color: #8e8e93;
    }

    .modal-ios .form-control {
        border-radius: 10px;
        border: .55px solid rgba(60, 60, 67, .2);
        background-color: #fff;
        padding: 10px 12px;
        font-size: 14px;
        color: #1c1c1e;
        transition: all .2s ease;
    }

    .modal-ios .form-control:focus {
        border-color: #E62E8E;
        box-shadow: 0 0 0 3px rgba(230, 46, 142, .15);
    }

    .modal-ios .btn {
        border-radius: 10px;
        font-weight: 500;
        font-size: 14px;
        padding: 9px 16px;
        letter-spacing: -.2px;
    }

    .modal-ios .btn-ios-secondary {
        background-color: #e5e5ea;
        color: #007aff;
        border: none;
    }

    .modal-ios .btn-ios-secondary:hover {
        background-color: #d1d1d6;
    }

    .modal-ios .btn-ios-pink-shadow {
        background-color: #E62E8E;
        color: #fff;
        border: none;
    }

    .modal-ios .btn-ios-pink-shadow:hover {
        background-color: #c81f77;
        color: #fff;
    }

    .modal-ios .btn-ios-danger {
        background-color: rgba(255, 59, 48, .12);
        color: #ff3b30;
        border: none;
    }

    .modal-ios .btn-ios-danger:hover {
        background-color: #ff3b30;
        color: #fff;
    }

    .modal-ios .btn-ios-success {
        background-color: #34c759;
        color: #fff;
        border: none;
    }

    .modal-ios .btn-ios-success:hover {
        background-color: #248a3d;
        color: #fff;
    }

    .modal-ios .btn:disabled,
    .modal-ios .btn.disabled {
        background-color: #e5e5ea !important;
        color: #b0b0b5 !important;
        opacity: 1;
        cursor: not-allowed;
        box-shadow: none;
    }

    /* ================================================= */
    /* PANEL CETAK DOKUMEN (khusus SPK Prep)             */
    /* ================================================= */
    .print-group {
        background: #fff;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 14px;
    }

    .print-group-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #8e8e93;
        padding: 0 4px 6px;
    }

    .print-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-bottom: .55px solid #efeff4;
    }

    .print-item:last-child {
        border-bottom: none;
    }

    .print-item .pi-icon {
        flex: 0 0 34px;
        width: 34px;
        height: 34px;
        border-radius: 9px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        background: rgba(230, 46, 142, .1);
        color: #E62E8E;
    }

    .print-item .pi-text {
        flex: 1 1 auto;
        min-width: 0;
    }

    .print-item .pi-label {
        font-size: 13.5px;
        font-weight: 600;
        color: #1c1c1e;
    }

    .print-item .pi-note {
        font-size: 11.5px;
        color: #8e8e93;
        margin-top: 2px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .print-item .pi-note.warn {
        color: #ff9500;
        white-space: normal;
    }

    .print-item .btn-cetak {
        flex: 0 0 auto;
        border: none;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 700;
        padding: 7px 13px;
        background: rgba(0, 122, 255, .12);
        color: #007aff;
        white-space: nowrap;
        transition: all .18s ease;
    }

    .print-item .btn-cetak:hover:not(:disabled) {
        background: #007aff;
        color: #fff;
    }

    .print-item .btn-cetak:disabled {
        background: #f2f2f7;
        color: #b0b0b5;
        cursor: not-allowed;
    }

    /* ================================================= */
    /* CHECKLIST (grouped list + iOS switch)             */
    /* ================================================= */
    .chk-group {
        background: #fff;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 14px;
    }

    .chk-item {
        padding: 14px;
        border-bottom: .55px solid #efeff4;
    }

    .chk-item:last-child {
        border-bottom: none;
    }

    .chk-head {
        display: flex;
        align-items: flex-start;
        gap: 12px;
    }

    .chk-text {
        flex: 1 1 auto;
        min-width: 0;
    }

    .chk-label {
        font-size: 14px;
        font-weight: 600;
        color: #1c1c1e;
        line-height: 1.35;
    }

    .chk-help {
        font-size: 12px;
        color: #8e8e93;
        margin-top: 3px;
        line-height: 1.35;
    }

    .chk-done-meta {
        font-size: 11.5px;
        color: #34c759;
        margin-top: 5px;
        font-weight: 600;
    }

    .ios-switch {
        position: relative;
        flex: 0 0 auto;
        width: 50px;
        height: 30px;
        display: inline-block;
    }

    .ios-switch input {
        opacity: 0;
        width: 0;
        height: 0;
        position: absolute;
    }

    .ios-switch .slider {
        position: absolute;
        inset: 0;
        background: #e9e9ea;
        border-radius: 30px;
        transition: background .25s ease;
        cursor: pointer;
    }

    .ios-switch .slider::before {
        content: '';
        position: absolute;
        height: 26px;
        width: 26px;
        left: 2px;
        top: 2px;
        background: #fff;
        border-radius: 50%;
        box-shadow: 0 2px 4px rgba(0, 0, 0, .2);
        transition: transform .25s cubic-bezier(.16, 1, .3, 1);
    }

    .ios-switch input:checked+.slider {
        background: #34c759;
    }

    .ios-switch input:checked+.slider::before {
        transform: translateX(20px);
    }

    .ios-switch input:disabled+.slider {
        opacity: .5;
        cursor: not-allowed;
    }

    .stage-banner {
        background: linear-gradient(135deg, rgba(230, 46, 142, .1), rgba(0, 122, 255, .08));
        border-radius: 12px;
        padding: 12px 14px;
        margin-bottom: 14px;
        font-size: 12.5px;
        color: #3c3c43;
    }

    .stage-banner b {
        color: #1c1c1e;
    }

    .timeline-note {
        background: #fff;
        border-radius: 12px;
        padding: 12px 14px;
        font-size: 13px;
    }
</style>

<style>
    /* ================================================= */
    /* KOMPONEN TAMBAHAN: BATCH, CHIP, SCANNER, PICKER   */
    /* Dipakai tahap Printing / Press / QC / Delivery    */
    /* ================================================= */
    .modal-ios .form-select,
    .modal-ios textarea.form-control {
        border-radius: 10px;
        border: .55px solid rgba(60, 60, 67, .2);
        background-color: #fff;
        padding: 10px 12px;
        font-size: 14px;
        color: #1c1c1e;
    }

    .modal-ios .form-select:focus,
    .modal-ios textarea.form-control:focus {
        border-color: #E62E8E;
        box-shadow: 0 0 0 3px rgba(230, 46, 142, .15);
    }

    .field-label {
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: #8e8e93;
        margin-bottom: 5px;
        display: block;
    }

    .field-hint {
        font-size: 11.5px;
        color: #8e8e93;
        margin-top: 5px;
        display: block;
    }

    .form-card {
        background: #fff;
        border-radius: 12px;
        padding: 14px;
        margin-bottom: 14px;
    }

    .form-card+.form-card {
        margin-top: 0;
    }

    /* --- Scan QR --- */
    .scan-box {
        display: flex;
        gap: 8px;
        align-items: stretch;
    }

    .scan-box .form-control {
        flex: 1 1 auto;
    }

    .scan-box .btn {
        flex: 0 0 auto;
        padding: 9px 14px;
    }

    .scan-status {
        display: none;
        margin-top: 8px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 9px;
        padding: 7px 10px;
    }

    .scan-status.ok {
        display: block;
        background: rgba(52, 199, 89, .12);
        color: #248a3d;
    }

    .scan-status.bad {
        display: block;
        background: rgba(255, 59, 48, .12);
        color: #ff3b30;
    }

    /* --- Pemilih design (multi) --- */
    .design-picker {
        border: .55px solid rgba(60, 60, 67, .2);
        border-radius: 10px;
        max-height: 190px;
        overflow-y: auto;
        background: #fff;
    }

    .design-opt {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-bottom: .55px solid #f2f2f7;
        cursor: pointer;
        font-size: 13.5px;
    }

    .design-opt:last-child {
        border-bottom: none;
    }

    .design-opt:hover {
        background: #fafafd;
    }

    .design-opt input {
        width: 17px;
        height: 17px;
        accent-color: #E62E8E;
        flex: 0 0 auto;
    }

    .design-opt .d-name {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .design-opt .d-meta {
        flex: 0 0 auto;
        color: #8e8e93;
        font-size: 11.5px;
        white-space: nowrap;
    }

    .design-opt.is-done .d-name {
        color: #8e8e93;
        text-decoration: line-through;
    }

    .picker-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        margin-bottom: 6px;
    }

    .picker-toolbar .link-mini {
        background: none;
        border: none;
        color: #007aff;
        font-size: 12px;
        font-weight: 600;
        padding: 0;
    }

    /* --- Daftar batch tersimpan --- */
    .batch-card {
        background: #fff;
        border-radius: 12px;
        padding: 12px 14px;
        margin-bottom: 8px;
        border: .55px solid rgba(0, 0, 0, .04);
    }

    .batch-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 6px;
    }

    .batch-no {
        font-size: 12px;
        font-weight: 800;
        color: #E62E8E;
        letter-spacing: .3px;
    }

    .batch-meta {
        font-size: 12px;
        color: #3c3c43;
        line-height: 1.5;
    }

    .batch-meta b {
        color: #1c1c1e;
    }

    .chip {
        display: inline-block;
        background: #f2f2f7;
        color: #3c3c43;
        border-radius: 6px;
        padding: 2px 7px;
        font-size: 11px;
        font-weight: 600;
        margin: 2px 3px 0 0;
    }

    .chip.green {
        background: rgba(52, 199, 89, .14);
        color: #248a3d;
    }

    .chip.blue {
        background: rgba(0, 122, 255, .12);
        color: #007aff;
    }

    .btn-icon-mini {
        border: none;
        background: transparent;
        color: #ff3b30;
        width: 26px;
        height: 26px;
        border-radius: 7px;
        flex: 0 0 auto;
    }

    .btn-icon-mini:hover {
        background: rgba(255, 59, 48, .1);
    }

    /* --- Baris input hasil QC per design --- */
    .qc-row {
        background: #fff;
        border-radius: 12px;
        padding: 12px 14px;
        margin-bottom: 8px;
        border: .55px solid rgba(0, 0, 0, .04);
    }

    .qc-row .qc-name {
        font-size: 13.5px;
        font-weight: 700;
        color: #1c1c1e;
        margin-bottom: 8px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .empty-note {
        text-align: center;
        color: #8e8e93;
        font-size: 12.5px;
        padding: 14px 0;
    }
</style>

<style>
    /* Area input nilai pada checklist (mis. link bukti kirim Delivery). */
    .chk-value-area {
        margin-top: 12px;
        padding-top: 12px;
        border-top: .55px dashed #e5e5ea;
    }

    .chk-saved-link {
        display: inline-flex;
        align-items: flex-start;
        gap: 6px;
        font-size: 12.5px;
        color: #007aff;
        word-break: break-all;
        margin-top: 8px;
    }
</style>
