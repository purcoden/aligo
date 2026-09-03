{{-- Style field unggah gambar. Dipakai modal Banner dan Kategori Layanan. --}}
<style>
    .media-field {
        position: relative;
        border: 1.5px dashed rgba(60, 60, 67, .28);
        border-radius: 12px;
        background: #fff;
        padding: 14px;
        text-align: center;
        cursor: pointer;
        transition: border-color .2s ease, background .2s ease;
    }

    .media-field:hover,
    .media-field.is-dragging {
        border-color: #ec008c;
        background: rgba(236, 0, 140, .04);
    }

    .media-field input[type="file"] {
        display: none;
    }

    .media-field .media-placeholder {
        color: #8e8e93;
        font-size: 12.5px;
        line-height: 1.5;
        padding: 14px 0;
    }

    .media-field .media-placeholder i {
        display: block;
        font-size: 22px;
        margin-bottom: 6px;
        color: #c7c7cc;
    }

    .media-preview {
        display: none;
        max-width: 100%;
        border-radius: 9px;
        background: #f2f2f7;
        object-fit: contain;
    }

    .media-field.has-file .media-preview {
        display: block;
        margin: 0 auto;
    }

    .media-field.has-file .media-placeholder {
        display: none;
    }

    .media-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-top: 8px;
        font-size: 11.5px;
        color: #8e8e93;
    }

    .media-meta .btn-link {
        padding: 0;
        font-size: 11.5px;
        font-weight: 600;
        color: #ff3b30;
        text-decoration: none;
    }

    .media-error {
        display: none;
        margin-top: 8px;
        font-size: 11.5px;
        font-weight: 600;
        color: #ff3b30;
    }

    /* Pratinjau di dalam tabel */
    .row-thumb {
        border-radius: 8px;
        background: #f2f2f7;
        object-fit: cover;
        display: block;
    }

    .row-thumb.banner {
        width: 132px;
        height: 54px;
    }

    .row-thumb.portrait {
        width: 42px;
        height: 56px;
    }

    .thumb-empty {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: #f2f2f7;
        color: #c7c7cc;
        font-size: 14px;
    }

    .order-control {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .order-control .order-value {
        min-width: 26px;
        font-size: 12.5px;
        font-weight: 700;
        color: #1c1c1e;
    }

    .order-control .btn-order {
        width: 26px;
        height: 26px;
        border: 1px solid rgba(60, 60, 67, .15);
        border-radius: 8px;
        background: #fff;
        color: #3a3a3c;
        font-size: 11px;
        line-height: 1;
        transition: all .15s ease;
    }

    .order-control .btn-order:hover:not(:disabled) {
        background: #ec008c;
        border-color: #ec008c;
        color: #fff;
    }

    .order-control .btn-order:disabled {
        opacity: .35;
        cursor: not-allowed;
    }

    .link-cell {
        max-width: 260px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        display: inline-block;
        vertical-align: middle;
        font-size: 12.5px;
    }
</style>
