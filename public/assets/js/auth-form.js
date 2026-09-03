/**
 * auth-form.js — interaksi halaman Masuk & Daftar.
 *
 * Sebelumnya ditulis inline di kedua Blade. Dipindah ke berkas eksternal
 * karena situs produksi memasang Content-Security-Policy "script-src 'self'",
 * yang memblokir semua script inline sehingga tombol tampil/sembunyi kata
 * sandi tidak pernah berfungsi.
 *
 * Satu berkas untuk dua halaman: tiap bagian dijaga pemeriksaan elemen, jadi
 * halaman Masuk (yang tidak punya kolom konfirmasi) melewatinya begitu saja.
 */
(function () {
  'use strict';

  function wireToggle(toggleSelector, inputId) {
    var toggle = document.querySelector(toggleSelector);
    var input = document.getElementById(inputId);

    if (!toggle || !input) return;

    toggle.addEventListener('click', function () {
      var showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      toggle.classList.toggle('is-visible', !showing);
    });
  }

  /**
   * Validasi cocok-tidaknya konfirmasi kata sandi. Server tetap memvalidasi
   * ulang lewat rule 'confirmed' — ini murni supaya pengguna tahu sebelum
   * menekan submit, bukan satu-satunya pertahanan.
   */
  function wireConfirmMatch() {
    var password = document.getElementById('password');
    var confirm = document.getElementById('password_confirmation');
    var errorEl = document.querySelector('[data-role="confirm-error"]');

    if (!password || !confirm || !errorEl) return;

    function validate() {
      var mismatch = confirm.value.length > 0 && password.value !== confirm.value;

      errorEl.hidden = !mismatch;
      errorEl.textContent = mismatch ? 'Konfirmasi Kata Sandi tidak sama dengan Kata Sandi.' : '';
      confirm.setCustomValidity(mismatch ? errorEl.textContent : '');
    }

    password.addEventListener('input', validate);
    confirm.addEventListener('input', validate);
    confirm.addEventListener('blur', validate);
  }

  document.addEventListener('DOMContentLoaded', function () {
    wireToggle('[data-role="password-toggle"]', 'password');
    wireToggle('[data-role="confirm-password-toggle"]', 'password_confirmation');
    wireConfirmMatch();
  });
})();
