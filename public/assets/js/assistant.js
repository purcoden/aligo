/* Asisten ALIGO — perilaku chat melayang. Berdiri sendiri (bukan bagian bundle dist).
   Tidak ada kunci/rahasia di sini: semua panggilan lewat endpoint Laravel (data-endpoint). */
(function () {
  'use strict';

  var win = document.getElementById('ag-as-win');
  var launcher = document.getElementById('ag-as-launcher');
  if (!win || !launcher) return;

  var log = document.getElementById('ag-as-log');
  var form = document.getElementById('ag-as-form');
  var input = document.getElementById('ag-as-input');
  var sendBtn = document.getElementById('ag-as-send');
  var closeBtn = document.getElementById('ag-as-close');

  var endpoint = win.getAttribute('data-endpoint');
  var maxChars = parseInt(win.getAttribute('data-max'), 10) || 500;
  var wa = win.getAttribute('data-wa') || '';
    launcher.setAttribute('aria-label', 'Buka chat ALIGO');
  var HISTORY_SENT = 6;
  var REQUEST_TIMEOUT_MS = 30000;

  var history = [];   // {role:'user'|'assistant', content}
  var busy = false;
  var typingEl = null;

  var SUGGESTIONS = [
    'Cek harga top up',
    'Ada Flash Sale hari ini?',
    'Metode pembayaran apa saja?',
    'Hubungi CS WhatsApp'
  ];

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  /* Riwayat hanya hidup di memori halaman ini: tetap ada saat chat ditutup lalu dibuka lagi,
     dan otomatis hilang saat halaman di-refresh. Tidak ada yang disimpan di server maupun storage. */
  function save() { /* sengaja kosong: tidak ada persistensi lintas-refresh */ }
  function load() { history = []; }

  function scrollDown() { log.scrollTop = log.scrollHeight; }

  function addMessage(role, text, extraClass) {
    var row = document.createElement('div');
    row.className = 'ag-as-msg ag-as-msg--' + (role === 'user' ? 'user' : 'bot') + (extraClass ? ' ' + extraClass : '');
    var bubble = document.createElement('div');
    bubble.className = 'ag-as-bubble';
    bubble.textContent = text; // textContent: balasan tidak pernah diparse sebagai HTML
    row.appendChild(bubble);
    log.appendChild(row);
    scrollDown();
    return row;
  }

  function showTyping() {
    typingEl = document.createElement('div');
    typingEl.className = 'ag-as-msg ag-as-msg--bot';
    typingEl.innerHTML = '<div class="ag-as-bubble" aria-label="ALIGO sedang mengetik"><span class="ag-as-typing"><i></i><i></i><i></i></span></div>';
    log.appendChild(typingEl);
    scrollDown();
  }
  function hideTyping() {
    if (typingEl && typingEl.parentNode) typingEl.parentNode.removeChild(typingEl);
    typingEl = null;
  }

  function setBusy(v) {
    busy = v;
    sendBtn.disabled = v;
    win.setAttribute('aria-busy', v ? 'true' : 'false');
  }

  function renderChips() {
    var wrap = document.createElement('div');
    wrap.className = 'ag-as-chips';
    wrap.id = 'ag-as-chips';
    SUGGESTIONS.forEach(function (label) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'ag-as-chip';
      b.textContent = label;
      b.addEventListener('click', function () { send(label); });
      wrap.appendChild(b);
    });
    log.appendChild(wrap);
  }
  function removeChips() {
    var c = document.getElementById('ag-as-chips');
    if (c && c.parentNode) c.parentNode.removeChild(c);
  }

  function renderHero() {
    var hero = document.createElement('div');
    hero.className = 'ag-as-hero';
    var logo = document.createElement('span');
    logo.className = 'ag-as-hero__logo';
    var img = document.createElement('img');
    img.src = win.getAttribute('data-logo') || '';
    img.alt = '';
    logo.appendChild(img);
    var txt = document.createElement('p');
    txt.className = 'ag-as-hero__text';
    txt.textContent = 'Halo, saya ALIGO. Saya siap membantu seputar produk, harga, Flash Sale, checkout, dan pembayaran.';
    hero.appendChild(logo);
    hero.appendChild(txt);
    log.appendChild(hero);
  }

  function renderInitial() {
    log.innerHTML = '';
    renderHero();
    if (history.length === 0) {
      renderChips();
    } else {
      history.forEach(function (m) { addMessage(m.role, m.content); });
    }
  }

  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 110) + 'px';
  }

  function send(text) {
    text = (text || '').replace(/\s+$/, '');
    if (busy || !text.trim()) return;
    if (text.length > maxChars) text = text.slice(0, maxChars);

    removeChips();
    addMessage('user', text);
    var prior = history.slice(-HISTORY_SENT);
    history.push({ role: 'user', content: text });
    save();

    input.value = '';
    autosize();
    setBusy(true);
    showTyping();

    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, REQUEST_TIMEOUT_MS) : null;

    fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ message: text, history: prior }),
      signal: ctrl ? ctrl.signal : undefined
    })
      .then(function (res) {
        if (res.status === 429) {
          return { reply: 'Terlalu banyak pesan dalam waktu singkat. Mohon tunggu sebentar, lalu coba lagi.', error: true };
        }
        if (res.status === 419) {
          return { reply: 'Sesi halaman sudah kedaluwarsa. Mohon muat ulang halaman, lalu coba lagi.', error: true };
        }
        return res.json().then(function (data) {
          if (!data || typeof data.reply !== 'string') throw new Error('bad');
          return { reply: data.reply, error: !!data.fallback || !res.ok, transient: !res.ok || !!data.fallback };
        });
      })
      .catch(function () {
        return {
          reply: 'Maaf, koneksi ke ALIGO terputus. Silakan coba lagi' + (wa ? ', atau hubungi CS ALIGO lewat WhatsApp di ' + wa : '') + '.',
          error: true
        };
      })
      .then(function (r) {
        if (timer) clearTimeout(timer);
        hideTyping();
        addMessage('assistant', r.reply, r.error ? 'ag-as-msg--error' : '');
        // Jawaban gagal/cadangan tidak dimasukkan ke riwayat yang dikirim ulang.
        if (!r.error) {
          history.push({ role: 'assistant', content: r.reply });
        } else {
          history.pop(); // buang pertanyaan yang tak terjawab agar konteks tetap bersih
        }
        save();
        setBusy(false);
        input.focus();
      });
  }

  function open() {
    win.classList.add('is-open');
    document.body.classList.add('ag-as-open');
    launcher.setAttribute('aria-expanded', 'true');
    setTimeout(function () { input.focus(); scrollDown(); }, 60);
  }
  function close() {
    win.classList.remove('is-open');
    document.body.classList.remove('ag-as-open');
    launcher.setAttribute('aria-expanded', 'false');
    launcher.focus();
  }

  launcher.addEventListener('click', function () { win.classList.contains('is-open') ? close() : open(); });
  closeBtn.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && win.classList.contains('is-open')) close();
  });

  form.addEventListener('submit', function (e) { e.preventDefault(); send(input.value); });
  input.addEventListener('input', autosize);
  input.addEventListener('keydown', function (e) {
    // Enter kirim; Shift+Enter baris baru. Abaikan Enter saat komposisi IME.
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      send(input.value);
    }
  });

  load();
  renderInitial();
})();
