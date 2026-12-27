/* Formulir Kontak ALIGO -> pesan terformat -> wa.me (tanpa submit ke server). */
(function () {
    'use strict';

    var form = document.getElementById('ag-contact-form');
    if (!form) return;

    var cfg = {};
    try { cfg = JSON.parse(form.getAttribute('data-config') || '{}'); } catch (e) { cfg = {}; }

    var types = cfg.types || {};
    var waNumber = String(cfg.waNumber || '').replace(/\D+/g, '');
    var brand = cfg.brand || 'ALIGO';

    var typeEl = form.elements['tipe'];
    var nameEl = form.elements['nama'];
    var phoneEl = form.elements['whatsapp'];
    var emailEl = form.elements['email'];
    var invoiceEl = form.elements['invoice'];
    var descEl = form.elements['deskripsi'];
    var statusEl = document.getElementById('ag-contact-status');

    var emailRow = document.getElementById('ag-row-email');
    var invoiceRow = document.getElementById('ag-row-invoice');

    function currentSpec() {
        return types[typeEl.value] || null;
    }

    function setError(input, msg) {
        var row = input.closest('.ag-cf-row');
        var out = row ? row.querySelector('.ag-cf-error') : null;
        if (out) out.textContent = msg || '';
        input.setAttribute('aria-invalid', msg ? 'true' : 'false');
        if (row) row.classList.toggle('has-error', !!msg);
    }

    function applyType() {
        var spec = currentSpec();
        var showEmail = !!(spec && spec.email);
        var showInvoice = !!(spec && spec.invoice);

        emailRow.hidden = !showEmail;
        invoiceRow.hidden = !showInvoice;

        emailEl.required = !!(spec && spec.email === 'required');
        invoiceEl.required = showInvoice;

        var label = emailRow.querySelector('label');
        if (label) label.textContent = (spec && spec.email === 'required') ? 'Email *' : 'Email (opsional)';

        if (!showEmail) { emailEl.value = ''; setError(emailEl, ''); }
        if (!showInvoice) { invoiceEl.value = ''; setError(invoiceEl, ''); }
    }

    function normalizePhone(raw) {
        var d = String(raw || '').replace(/\D+/g, '');
        if (d.indexOf('0') === 0) d = '62' + d.slice(1);
        else if (d.indexOf('8') === 0) d = '62' + d;
        return d;
    }

    function validate() {
        var ok = true;
        var spec = currentSpec();

        if (!spec) {
            setError(typeEl, 'Pilih tipe laporan/permintaan terlebih dahulu.');
            ok = false;
        } else {
            setError(typeEl, '');
        }

        var name = nameEl.value.trim();
        if (name.length < 2) { setError(nameEl, 'Nama wajib diisi (minimal 2 karakter).'); ok = false; }
        else setError(nameEl, '');

        var phone = normalizePhone(phoneEl.value);
        if (!/^628\d{8,12}$/.test(phone)) {
            setError(phoneEl, 'Masukkan nomor WhatsApp Indonesia yang valid, contoh 081234567890.');
            ok = false;
        } else {
            setError(phoneEl, '');
        }

        if (spec && !emailRow.hidden) {
            var email = emailEl.value.trim();
            var emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email);
            if (spec.email === 'required' && email === '') { setError(emailEl, 'Email wajib diisi untuk tipe ini.'); ok = false; }
            else if (email !== '' && !emailOk) { setError(emailEl, 'Format email tidak valid.'); ok = false; }
            else setError(emailEl, '');
        }

        if (spec && !invoiceRow.hidden) {
            var inv = invoiceEl.value.trim();
            if (inv.length < 5) { setError(invoiceEl, 'Nomor transaksi/invoice wajib diisi.'); ok = false; }
            else setError(invoiceEl, '');
        }

        var desc = descEl.value.trim();
        if (desc.length < 10) { setError(descEl, 'Deskripsi wajib diisi (minimal 10 karakter).'); ok = false; }
        else setError(descEl, '');

        return ok;
    }

    function buildMessage() {
        var spec = currentSpec();
        var lines = [
            'Halo Admin ' + brand + ', saya ingin menyampaikan laporan/permintaan.',
            '',
            'Tipe: ' + spec.label,
            'Nama: ' + nameEl.value.trim(),
            'WhatsApp: ' + normalizePhone(phoneEl.value)
        ];
        var email = emailEl.value.trim();
        if (!emailRow.hidden && email) lines.push('Email: ' + email);
        var inv = invoiceEl.value.trim();
        if (!invoiceRow.hidden && inv) lines.push('Nomor Transaksi: ' + inv);
        lines.push('', 'Pesan:', descEl.value.trim());
        return lines.join('\n');
    }

    function buildUrl() {
        return 'https://wa.me/' + waNumber + '?text=' + encodeURIComponent(buildMessage());
    }

    typeEl.addEventListener('change', applyType);

    [nameEl, phoneEl, emailEl, invoiceEl, descEl, typeEl].forEach(function (el) {
        el.addEventListener('blur', function () { if (el.value !== '' || el === typeEl) validate(); });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!validate()) {
            statusEl.textContent = 'Periksa kembali kolom yang ditandai sebelum melanjutkan.';
            var firstErr = form.querySelector('.has-error input, .has-error select, .has-error textarea');
            if (firstErr) firstErr.focus();
            return;
        }
        if (!waNumber) {
            statusEl.textContent = 'Nomor WhatsApp resmi belum dikonfigurasi.';
            return;
        }
        statusEl.textContent = 'WhatsApp dibuka dengan pesan siap kirim. Tekan tombol kirim di WhatsApp untuk menyelesaikan.';
        window.open(buildUrl(), '_blank', 'noopener');
    });

    // Tipe otomatis terpilih dari ?tipe=<key> (mis. dari halaman /h2h)
    var preset = new URLSearchParams(window.location.search).get('tipe');
    if (preset && types[preset]) typeEl.value = preset;
    applyType();

    // Hook uji/QA tanpa membuka WhatsApp
    window.__agContact = { buildMessage: buildMessage, buildUrl: buildUrl, validate: validate };
})();
