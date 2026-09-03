{{-- CSS halaman antrian tahap produksi. Dipakai bersama oleh Printing,
     Press, QC & Packing, Delivery, dan Monitoring agar tampilannya
     persis sama dengan Design/SPK/Fabric Prep. --}}
<style>
    .ios-input {
        background: rgba(120, 120, 128, 0.12) !important;
    }

    .btn-ios-danger {
        background: rgba(220, 53, 69, .1);
        color: #dc3545;
        border: 1px solid rgba(220, 53, 69, .2);
        border-radius: 10px;
        font-weight: 600;
        transition: all .2s;
    }

    .btn-ios-danger:hover {
        background: #dc3545;
        color: #fff;
    }

    .btn-ios-secondary {
        background: rgba(108, 117, 125, .1);
        color: #6c757d;
        border: 1px solid rgba(108, 117, 125, .2);
        border-radius: 10px;
        font-weight: 600;
    }

    .btn-ios-secondary:hover {
        background: #6c757d;
        color: #fff;
    }

    .btn-ios-pink-shadow {
        background: rgba(236, 0, 140, .08);
        color: #ec008c;
        font-weight: 600;
        transition: all .2s ease;
    }

    .btn-ios-pink-shadow:hover {
        background: #ec008c;
        color: #fff !important;
        border-color: #ec008c;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: #ec008c !important;
        box-shadow: 0 0 0 .25rem rgba(236, 0, 140, .1) !important;
    }

    .ios-input-group .form-control {
        border-radius: 0 10px 10px 0;
    }

    .ios-input-group .input-group-text {
        border-radius: 10px 0 0 10px;
    }

    .text-pink-brand {
        color: #ec008c !important;
    }

    .stats-badge-ios {
        display: flex;
        align-items: center;
        background: rgba(255, 255, 255, .9);
        border: 1px solid rgba(236, 0, 140, .2);
        border-radius: 16px;
        padding: 8px 16px;
        min-width: 160px;
    }

    .stats-icon {
        width: 36px;
        height: 36px;
        background: rgba(236, 0, 140, .1);
        color: #ec008c;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        margin-right: 12px;
    }

    .stats-label {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #8e8e93;
        font-weight: 600;
    }

    .stats-value {
        font-size: 16px;
        font-weight: 700;
        color: #1c1c1e;
    }

    .stats-value small {
        font-size: 12px;
        font-weight: 400;
        color: #3a3a3c;
    }

    .stage-table th,
    .stage-table td {
        white-space: nowrap;
        vertical-align: middle;
    }

    /* --- Tombol Mulai di kolom aksi --- */
    .btn-mulai {
        border: none;
        border-radius: 9px;
        font-size: 11.5px;
        font-weight: 700;
        padding: 5px 12px;
        letter-spacing: .2px;
        white-space: nowrap;
        transition: all .18s ease;
    }

    .btn-mulai.start {
        background: #ec008c;
        color: #fff;
        box-shadow: 0 2px 6px rgba(236, 0, 140, .3);
    }

    .btn-mulai.start:hover {
        background: #c81f77;
        color: #fff;
        transform: translateY(-1px);
    }

    .btn-mulai.resume {
        background: rgba(0, 122, 255, .12);
        color: #007aff;
    }

    .btn-mulai.resume:hover {
        background: #007aff;
        color: #fff;
    }

    .icon-action {
        border: none;
        background: transparent;
        width: 28px;
        height: 28px;
        border-radius: 8px;
        transition: all .15s ease;
    }

    .icon-action:hover {
        background: rgba(0, 0, 0, .05);
    }

    .stage-pill {
        font-size: 10.5px;
        font-weight: 700;
        border-radius: 7px;
        padding: 3px 8px;
        border: 1px solid;
        display: inline-block;
    }

    .stage-pill.belum {
        background: #f2f2f7;
        color: #8e8e93;
        border-color: #d1d1d6;
    }

    .stage-pill.on-progress {
        background: #e8f6fb;
        color: #0b7285;
        border-color: #b6ecfa;
    }

    .stage-pill.done {
        background: #e8f9ee;
        color: #1d7a33;
        border-color: #bdedc9;
    }

    .progress-mini {
        height: 5px;
        border-radius: 4px;
        background: #ececf1;
        overflow: hidden;
        width: 68px;
        display: inline-block;
        vertical-align: middle;
    }

    .progress-mini>span {
        display: block;
        height: 100%;
        background: #ec008c;
        transition: width .3s ease;
    }

    /* --- Kartu mobile --- */
    .mobile-task-card {
        border-radius: 14px;
        border: none;
        box-shadow: 0 2px 10px rgba(0, 0, 0, .06);
    }

    .mobile-task-card .mtc-row {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 4px;
    }

    .mobile-task-card .mtc-key {
        color: #8e8e93;
        font-size: 12px;
        flex: 0 0 auto;
    }

    .mobile-task-card .mtc-val {
        font-size: 12.5px;
        font-weight: 600;
        text-align: right;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .mobile-task-card .mtc-actions {
        display: flex;
        gap: 6px;
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #f0f0f3;
    }

    .mobile-task-card .mtc-actions .btn {
        flex: 1;
        border-radius: 9px;
        font-size: 12px;
        padding: 7px 8px;
    }

    .mobile-task-card .mtc-actions .btn-icon {
        flex: 0 0 44px;
    }

    @media (max-width:575.98px) {
        .btn-group-wrapper .btn {
            width: 100%;
        }
    }
</style>
