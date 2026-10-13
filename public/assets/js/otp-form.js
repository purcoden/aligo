/* ALIGO — halaman verifikasi kode OTP.
   - Hitung mundur masa berlaku kode dan jeda "Kirim ulang" (nilai awal dari server;
     server tetap yang memutuskan: tombol hanya nonaktif di sisi tampilan).
   - Kolom kode: hanya angka, tempel dengan spasi/strip dibersihkan, panjang dibatasi.
   - Mencegah kirim ganda formulir.
   Tidak mengirim apa pun otomatis, dan tidak ada inline script (CSP script-src 'self'). */
(function () {
  'use strict';

  var root = document.querySelector('[data-js="otp-form"]');
  if (!root) return;

  function pad(n) { return n < 10 ? '0' + n : String(n); }
  function fmt(sec) { return pad(Math.floor(sec / 60)) + ':' + pad(sec % 60); }

  /* ---- kolom kode ---- */
  var input = root.querySelector('[data-role="otp-input"]');
  if (input) {
    var length = parseInt(input.getAttribute('data-length'), 10) || 6;

    input.addEventListener('input', function () {
      var cleaned = input.value.replace(/\D+/g, '').slice(0, length);
      if (cleaned !== input.value) input.value = cleaned;
    });
  }

  /* ---- hitung mundur ---- */
  var expires = root.querySelector('[data-role="otp-expires"]');
  var resend = root.querySelector('[data-role="otp-resend"]');
  var resendTimer = root.querySelector('[data-role="otp-resend-timer"]');

  var expireLeft = expires ? parseInt(expires.getAttribute('data-seconds'), 10) || 0 : 0;
  var resendLeft = resend ? parseInt(resend.getAttribute('data-seconds'), 10) || 0 : 0;

  if (expireLeft > 0 || resendLeft > 0) {
    var tick = setInterval(function () {
      if (expires && expireLeft > 0) {
        expireLeft -= 1;
        expires.textContent = fmt(expireLeft);
        if (expireLeft === 0 && expires.parentNode) {
          expires.parentNode.textContent = 'Kode sudah kedaluwarsa. Kirim ulang untuk mendapatkan kode baru.';
        }
      }

      if (resend && resendLeft > 0) {
        resendLeft -= 1;
        if (resendLeft > 0) {
          if (resendTimer) resendTimer.textContent = fmt(resendLeft);
        } else {
          resend.disabled = false;
          resend.textContent = 'Kirim ulang kode';
        }
      }

      if (expireLeft <= 0 && resendLeft <= 0) clearInterval(tick);
    }, 1000);
  }

  /* ---- cegah kirim ganda ---- */
  root.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-submitting') === '1') {
        e.preventDefault();
        return;
      }
      form.setAttribute('data-submitting', '1');
    });
  });
})();
