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
  var HISTORY_SENT = 6;
  var REQUEST_TIMEOUT_MS = 60000;
  // Jeda minimum agar indikator mengetik terasa natural. Hanya MENUTUPI respons yang terlalu cepat;
  // respons yang memang lambat tidak pernah ditambah delay buatan.
  var MIN_TYPING_MS = 700;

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

  /* Avatar balasan AI: logo ALIGO (data-logo dari Blade), bulat, di kiri bubble. */
  function botAvatar() {
    var ava = document.createElement('span');
    ava.className = 'ag-as-ava';
    var img = document.createElement('img');
    img.src = win.getAttribute('data-logo') || '';
    img.alt = '';
    img.width = 30;
    img.height = 30;
    ava.appendChild(img);
    return ava;
  }

  function addMessage(role, text, extraClass) {
    var row = document.createElement('div');
    row.className = 'ag-as-msg ag-as-msg--' + (role === 'user' ? 'user' : 'bot') + (extraClass ? ' ' + extraClass : '');
    var bubble = document.createElement('div');
    bubble.className = 'ag-as-bubble';
    bubble.textContent = text; // textContent: balasan tidak pernah diparse sebagai HTML
    if (role !== 'user') row.appendChild(botAvatar());
    row.appendChild(bubble);
    log.appendChild(row);
    scrollDown();
    return row;
  }

  function showTyping() {
    typingEl = document.createElement('div');
    typingEl.className = 'ag-as-msg ag-as-msg--bot';
    typingEl.appendChild(botAvatar());
    typingEl.insertAdjacentHTML('beforeend', '<div class="ag-as-bubble" aria-label="ALIGO sedang mengetik"><span class="ag-as-typing"><i></i><i></i><i></i></span></div>');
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
    input.readOnly = v; // tetap fokus (keyboard mobile tidak menutup), tapi tidak bisa diubah saat menunggu
    win.classList.toggle('is-busy', v);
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
    hero.appendChild(logo);
    var txt = document.createElement('p');
    txt.className = 'ag-as-hero__text';
    txt.textContent = 'Halo, saya ALIGO. Saya siap membantu seputar produk, harga, Flash Sale, checkout, dan pembayaran.';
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
    var startedAt = Date.now();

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
        var wait = Math.max(0, MIN_TYPING_MS - (Date.now() - startedAt));
        // Indikator dan balasan diganti dalam satu langkah sinkron: tidak ada celah kosong/tumpang tindih.
        setTimeout(function () { finish(r); }, wait);
      });
  }

  function finish(r) {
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
  }

  var menu = document.getElementById('ag-as-menu');
  var aiOpt = document.getElementById('ag-as-open-ai');

  /* Menu dukungan: FAB -> WhatsApp / Instagram / AI Support. Jendela AI baru terbuka dari "AI Support". */
  function setMenu(v) {
    if (!menu) return;
    menu.classList.toggle('is-open', v);
    launcher.classList.toggle('is-active', v);
    launcher.setAttribute('aria-expanded', v ? 'true' : 'false');
  }
  function menuOpen() { return !!menu && menu.classList.contains('is-open'); }

  function open() {
    setMenu(false);
    win.classList.add('is-open');
    document.body.classList.add('ag-as-open');
    setTimeout(function () { input.focus(); scrollDown(); }, 60);
  }
  function close() {
    win.classList.remove('is-open');
    document.body.classList.remove('ag-as-open');
    setMenu(true); // kembali ke floating + menu dukungan, bukan menghilangkan widget
    launcher.focus();
  }

  launcher.addEventListener('click', function () { setMenu(!menuOpen()); });
  if (aiOpt) aiOpt.addEventListener('click', open);
  closeBtn.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (win.classList.contains('is-open')) close();
    else if (menuOpen()) { setMenu(false); launcher.focus(); }
  });
  document.addEventListener('click', function (e) {
    if (menuOpen() && !menu.contains(e.target) && !launcher.contains(e.target) && !win.contains(e.target)) setMenu(false);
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
