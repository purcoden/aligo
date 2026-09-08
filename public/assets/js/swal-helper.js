/**
 * Global SweetAlert2 iOS Theme Helper
 * Digunakan untuk standarisasi UI di seluruh aplikasi.
 */

// 1. Konfigurasi Dasar (Style iOS)
const iosConfig = {
    showClass: {
        popup: 'ios-show-animation'
    },
    hideClass: {
        popup: 'ios-hide-animation'
    },
    customClass: {
        popup: 'ios-alert-popup',
        title: 'ios-alert-title',
        htmlContainer: 'ios-alert-text',
        confirmButton: 'ios-alert-btn-default',
        cancelButton: 'ios-alert-btn-cancel',
        actions: 'ios-alert-actions'
    },
    buttonsStyling: false,
    reverseButtons: true,
    allowOutsideClick: false
};

// 2. Helper: Loading Spinner
function showLoadingIos(message = 'Memproses...') {
    Swal.fire({
        ...iosConfig,
        title: message,
        showConfirmButton: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
}

// 2b. Helper: Loading Spinner (alias standar dipakai di seluruh modul admin).
// Dipanggil di banyak tempat sebagai showLoading('') — string kosong tetap
// harus jatuh ke pesan default, bukan title kosong tanpa teks.
function showLoading(message) {
    showLoadingIos(message && message.trim() ? message : 'Memproses...');
}

function hideLoading() {
    if (typeof Swal !== 'undefined' && Swal.isVisible && Swal.isVisible()) {
        Swal.close();
    }
}

// 3. Helper: Konfirmasi Aksi (Umum)
function confirmAction(options, callback) {
    Swal.fire({
        ...iosConfig,
        icon: options.icon || null,
        title: options.title || 'Apakah Anda yakin?',
        text: options.text || '',
        showCancelButton: true,
        confirmButtonText: options.confirmText || 'Ya',
        cancelButtonText: options.cancelText || 'Batal',
        customClass: {
            ...iosConfig.customClass,
            confirmButton: options.isDanger ? 'ios-alert-btn-danger' : 'ios-alert-btn-default'
        }
    }).then((result) => {
        if (result.isConfirmed) {
            callback();
        }
    });
}

// 4. Helper: Notifikasi Sukses
function toastSuccess(message) {
    Swal.fire({
        ...iosConfig,
        icon: 'success',
        iconColor: '#34c759',
        title: 'Berhasil',
        text: message,
        timer: 2000,
        showConfirmButton: false
    });
}

// 5. Helper: Form Submit (untuk Delete/Bulk Delete)
function submitActionForm(url, method, data = {}) {
    showLoadingIos();
    const form = document.createElement('form');
    form.action = url;
    form.method = 'POST';

    // Laravel CSRF & Method Spoofing
    const fields = { ...data, _method: method.toUpperCase() };

    for (const key in fields) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = fields[key];
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
}