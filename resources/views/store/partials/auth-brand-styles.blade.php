{{--
    Penataan logo & sistem warna pada halaman MASUK dan DAFTAR customer.
    VEINSTORE Color System (REA): #090C11 Canvas, #181F27 Card, #313C4C Input,
    #C6C62A Primary Gold Button (#10242C Ink), #0050C1 Focus Ring.
--}}
<style>
    body.ag-body--bare.ag-auth-page {
        justify-content: center;
        background: #090C11 !important;
        color: #F5F5F5 !important;
    }

    body.ag-body--bare.ag-auth-page .ag-bare-brand {
        padding: 20px 16px 0;
    }

    body.ag-body--bare.ag-auth-page .ag-bare-brand__link img {
        height: 84px;
        width: auto;
        max-width: 100%;
    }

    body.ag-body--bare.ag-auth-page > main { flex: 0 0 auto; }

    body.ag-body--bare.ag-auth-page .ag-auth { padding: 8px 16px 40px; }

    @media (min-width: 640px) {
        body.ag-body--bare.ag-auth-page .ag-bare-brand__link img { height: 96px; }
    }

    body.ag-body--bare.ag-auth-page .ag-auth__card {
        background: #181F27;
        border: 1px solid rgba(255, 255, 255, 0.10);
        border-radius: 14px;
        box-shadow: 0 20px 56px rgba(0, 0, 0, 0.55);
        color: #F5F5F5;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__head h1,
    body.ag-body--bare.ag-auth-page .ag-field__label {
        color: #F5F5F5;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__head p,
    body.ag-body--bare.ag-auth-page .ag-auth__footer,
    body.ag-body--bare.ag-auth-page .ag-field__hint {
        color: #B7B4B4;
    }

    body.ag-body--bare.ag-auth-page .ag-input {
        background: #313C4C;
        border: 1px solid rgba(255, 255, 255, 0.12);
        border-radius: 10px;
        color: #F5F5F5;
    }

    body.ag-body--bare.ag-auth-page .ag-input::placeholder {
        color: #B7B4B4;
    }

    body.ag-body--bare.ag-auth-page .ag-input:focus {
        border-color: #0050C1;
        box-shadow: 0 0 0 3px rgba(0, 80, 193, 0.35);
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary {
        background: #C6C62A;
        border: 1px solid transparent;
        border-radius: 10px;
        color: #10242C;
        font-weight: 700;
        box-shadow: 0 6px 18px rgba(198, 198, 42, 0.30);
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary:hover {
        background: #D7D73C;
        color: #10242C;
    }

    body.ag-body--bare.ag-auth-page .ag-btn--primary:active {
        background: #A9A920;
        color: #10242C;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__footer a,
    body.ag-body--bare.ag-auth-page .ag-field__aside-link {
        color: #C6C62A;
        font-weight: 600;
    }

    body.ag-body--bare.ag-auth-page .ag-auth__footer a:hover,
    body.ag-body--bare.ag-auth-page .ag-field__aside-link:hover {
        color: #D7D73C;
    }
</style>
