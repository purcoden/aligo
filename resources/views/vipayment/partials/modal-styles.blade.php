{{-- Design system modal iOS modul Services.
     Mengikuti produksi/partials/stage-modal-styles + operator-prompt:
     header putih transparan judul di tengah, badan abu #f2f2f7 berisi
     kartu putih bergrup, footer tombol memenuhi lebar. --}}
<style>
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

    /* ---------- Header ---------- */
    .modal-ios .modal-header {
        position: relative;
        background-color: rgba(247, 247, 250, .92);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-bottom: .55px solid rgba(60, 60, 67, .15);
        padding: 14px 46px;
        display: block;
        text-align: center;
    }

    .modal-ios .modal-title {
        font-size: 16px;
        font-weight: 600;
        color: #000;
        letter-spacing: -.3px;
        line-height: 1.3;
        margin: 0;
    }

    .modal-ios .modal-subtitle {
        display: block;
        font-size: 12px;
        color: #8e8e93;
        margin-top: 2px;
    }

    .modal-ios .btn-close-ios {
        position: absolute;
        top: 12px;
        right: 14px;
        width: 30px;
        height: 30px;
        border: none;
        border-radius: 50%;
        background: #e3e3e8;
        color: #8e8e93;
        font-size: 15px;
        line-height: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all .2s ease;
    }

    .modal-ios .btn-close-ios:hover {
        background: #d1d1d6;
        color: #3a3a3c;
    }

    /* ---------- Badan ---------- */
    .modal-ios .modal-body {
        padding: 16px;
        background-color: #f2f2f7;
        max-height: 68vh;
        overflow-y: auto;
    }

    .ios-note {
        font-size: 12.5px;
        color: #3c3c43;
        line-height: 1.45;
        background: linear-gradient(135deg, rgba(230, 46, 142, .1), rgba(0, 122, 255, .08));
        border-radius: 12px;
        padding: 12px 14px;
        margin-bottom: 14px;
    }

    .ios-group-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #8e8e93;
        padding: 0 4px 6px;
    }

    .ios-group {
        background: #fff;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 14px;
    }

    .ios-item {
        padding: 13px 14px;
        border-bottom: .55px solid #efeff4;
    }

    .ios-item:last-child {
        border-bottom: none;
    }

    .ios-item label {
        display: flex;
        align-items: center;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: #8e8e93;
        margin-bottom: 6px;
    }

    /* Baris data: label kiri, nilai kanan */
    .ios-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        background: #fff;
        border-bottom: .55px solid #efeff4;
        font-size: 14px;
    }

    .ios-row:last-child {
        border-bottom: none;
    }

    .ios-row .label {
        color: #3c3c43;
        flex: 0 0 auto;
    }

    .ios-row .value {
        font-weight: 500;
        color: #000;
        text-align: right;
        min-width: 0;
        word-break: break-word;
    }

    .modal-ios .form-control,
    .modal-ios .form-select {
        width: 100%;
        border: .55px solid rgba(60, 60, 67, .2);
        border-radius: 10px;
        background-color: #fff;
        padding: 10px 12px;
        font-size: 14px;
        color: #1c1c1e;
        transition: all .2s ease;
    }

    .modal-ios .form-select {
        padding-right: 32px;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%238e8e93'%3e%3cpath d='M4.5 6.5 8 10l3.5-3.5z'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 10px center;
        background-size: 18px;
    }

    .modal-ios .form-control:focus,
    .modal-ios .form-select:focus {
        outline: none;
        border-color: #E62E8E;
        box-shadow: 0 0 0 3px rgba(230, 46, 142, .15);
    }

    .ios-hint {
        display: block;
        font-size: 11.5px;
        color: #8e8e93;
        margin-top: 6px;
    }

    /* Toggle iOS */
    .ios-switch {
        position: relative;
        width: 46px;
        height: 28px;
        flex: 0 0 auto;
    }

    .ios-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .ios-switch span {
        position: absolute;
        inset: 0;
        background: #e5e5ea;
        border-radius: 28px;
        cursor: pointer;
        transition: background .25s ease;
    }

    .ios-switch span::before {
        content: "";
        position: absolute;
        width: 24px;
        height: 24px;
        left: 2px;
        top: 2px;
        background: #fff;
        border-radius: 50%;
        box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
        transition: transform .25s cubic-bezier(.16, 1, .3, 1);
    }

    .ios-switch input:checked+span {
        background: #34c759;
    }

    .ios-switch input:checked+span::before {
        transform: translateX(18px);
    }

    .ios-switch input:disabled+span {
        opacity: .5;
        cursor: not-allowed;
    }

    /* Kartu ringkasan harga */
    .ios-price {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #fff;
        border-radius: 12px;
        padding: 14px;
    }

    .ios-price .cap {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: #8e8e93;
        margin-bottom: 3px;
    }

    .ios-price .amount {
        font-size: 17px;
        font-weight: 700;
        color: #1c1c1e;
        letter-spacing: -.3px;
    }

    .ios-price .amount.sell {
        color: #E62E8E;
    }

    .ios-desc {
        margin: 0;
        padding: 12px 14px 12px 30px;
        background: #fff;
        font-size: 13px;
        color: #3c3c43;
        line-height: 1.5;
    }

    .ios-desc li+li {
        margin-top: 6px;
    }

    /* ---------- Footer ---------- */
    .modal-ios .modal-footer {
        background-color: rgba(255, 255, 255, .85);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-top: .55px solid rgba(60, 60, 67, .15);
        padding: 12px 16px;
        display: flex;
        gap: 10px;
    }

    .modal-ios .modal-footer .btn {
        flex: 1;
        margin: 0;
        border-radius: 10px;
        font-weight: 500;
        font-size: 14px;
        padding: 10px 16px;
        letter-spacing: -.2px;
        border: none;
        box-shadow: none;
        transition: all .2s ease;
    }

    .modal-ios .btn-ios-cancel {
        background-color: #e5e5ea;
        color: #007aff;
    }

    .modal-ios .btn-ios-cancel:hover {
        background-color: #d1d1d6;
        color: #007aff;
    }

    .modal-ios .btn-ios-confirm {
        background-color: #E62E8E;
        color: #fff;
    }

    .modal-ios .btn-ios-confirm:hover {
        background-color: #c81f77;
        color: #fff;
    }

    .modal-ios .btn:disabled {
        background-color: #e5e5ea !important;
        color: #b0b0b5 !important;
        opacity: 1;
        cursor: not-allowed;
    }
</style>
