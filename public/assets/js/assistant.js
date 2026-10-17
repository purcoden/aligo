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
  var HISTORY_SENT = 6;   // selaras dengan assistant.limits.history_items
  // Konteks percakapan: disimpan di sessionStorage TAB ini (hilang saat tab ditutup), kedaluwarsa setelah
  // CONTEXT_TTL_MS tanpa aktivitas, dan dibatasi MAX_STORED giliran. Tidak pernah dikirim/disimpan di server selain
  // sebagai riwayat per pesan (yang dibuang setelah request).
  var STORE_KEY = 'ag_as_ctx_v1';
  var CONTEXT_TTL_MS = 30 * 60 * 1000;
  var MAX_STORED = 12;
  var MAX_CONTENT = 1800;
  var REQUEST_TIMEOUT_MS = 60000;
  // Jeda minimum agar indikator mengetik terasa natural. Hanya MENUTUPI respons yang terlalu cepat;
  // respons yang memang lambat tidak pernah ditambah delay buatan.
  var MIN_TYPING_MS = 700;
  // Jeda tampilan antara "Terkirim" dan "Dibaca" agar tiap status sempat terbaca. Pacing saja: hanya
  // berjalan SETELAH server mengirim event `started`; tanpa event itu status tidak pernah maju.
  var READ_DELAY_MS = 600;

  var history = [];   // {role:'user'|'assistant', content}
  var lastActivity = null;   // ms epoch aktivitas terakhir; null = belum ada
  var busy = false;
  var typingEl = null;
  var requestSeq = 0;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  /* Riwayat bertahan saat chat ditutup-dibuka dan saat halaman di-refresh, selama tab sama dan belum kedaluwarsa.
     Semua akses storage dibungkus try/catch: tanpa storage (mode privat, diblokir) chat tetap berjalan tanpa persistensi. */
  function store() {
    try { return typeof sessionStorage !== 'undefined' && sessionStorage ? sessionStorage : null; } catch (e) { return null; }
  }
  function validTurn(m) {
    return m && (m.role === 'user' || m.role === 'assistant') && typeof m.content === 'string' && m.content.length > 0 && m.content.length <= MAX_CONTENT;
  }
  function save() {
    lastActivity = Date.now();
    var s = store();
    if (!s) return;
    try {
      if (!history.length) { s.removeItem(STORE_KEY); return; }
      s.setItem(STORE_KEY, JSON.stringify({ t: lastActivity, h: history.slice(-MAX_STORED) }));
    } catch (e) { /* kuota penuh/diblokir: abaikan */ }
  }
  function load() {
    history = [];
    var s = store();
    if (!s) return;
    try {
      var raw = s.getItem(STORE_KEY);
      if (!raw) return;
      var d = JSON.parse(raw);
      if (!d || typeof d.t !== 'number' || !Array.isArray(d.h) || Date.now() - d.t > CONTEXT_TTL_MS) { s.removeItem(STORE_KEY); return; }
      history = d.h.filter(validTurn).slice(-MAX_STORED);
      lastActivity = d.t;
    } catch (e) {
      history = [];
      try { s.removeItem(STORE_KEY); } catch (e2) { /* abaikan */ }
    }
  }
  /* Konteks yang menganggur melewati masa berlaku tidak lagi dikirim ke model (pesan di layar tetap terlihat). */
  function expireIfIdle() {
    if (history.length && lastActivity !== null && Date.now() - lastActivity > CONTEXT_TTL_MS) {
      history = [];
      var s = store();
      try { if (s) s.removeItem(STORE_KEY); } catch (e) { /* abaikan */ }
    }
  }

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
    if (role !== 'user') {
      row.appendChild(botAvatar());
      row.appendChild(bubble);
    } else {
      // Pesan pengguna: gelembung + baris status (Mengirim… / Terkirim / Dibaca) di bawahnya.
      var col = document.createElement('div');
      col.className = 'ag-as-col';
      col.appendChild(bubble);
      row.appendChild(col);
    }
    log.appendChild(row);
    scrollDown();
    return row;
  }

  /* Status pesan pengguna. Hanya bergerak maju (sending -> sent -> read); 'failed' final.
     'sent' = server menerima & memvalidasi pesan; 'read' = server mulai memproses. Keduanya HANYA
     dari event backend (lihat AssistantController), tidak pernah dari timer. */
  var STATUS_TEXT = { sending: 'Mengirim…', sent: 'Terkirim', read: 'Dibaca', failed: 'Gagal terkirim' };
  var STATUS_RANK = { sending: 0, sent: 1, read: 2 };

  function setStatus(row, state) {
    if (!row) return;
    var cur = row.getAttribute('data-status');
    if (cur === 'failed') return;
    if (state !== 'failed' && cur && STATUS_RANK[state] <= STATUS_RANK[cur]) return;
    var el = row._statusEl;
    if (!el) {
      el = document.createElement('div');
      el.className = 'ag-as-status';
      row._statusEl = el;
      row.firstChild.appendChild(el);
    }
    row.setAttribute('data-status', state);
    el.setAttribute('data-state', state);
    el.textContent = STATUS_TEXT[state];
    scrollDown();
  }

  function showTyping() {
    typingEl = document.createElement('div');
    typingEl.className = 'ag-as-msg ag-as-msg--bot';
    typingEl.appendChild(botAvatar());
    // Hanya tiga titik, tanpa teks (aria-hidden: status sibuk disampaikan lewat aria-busy pada jendela).
    var bubble = document.createElement('div');
    bubble.className = 'ag-as-bubble';
    var dots = document.createElement('span');
    dots.className = 'ag-as-typing';
    dots.setAttribute('aria-hidden', 'true');
    for (var i = 0; i < 3; i++) dots.appendChild(document.createElement('i'));
    bubble.appendChild(dots);
    typingEl.appendChild(bubble);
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
    txt.textContent = 'Selamat datang di Live Chat ALIGO. Ada yang dapat kami bantu?';
    hero.appendChild(txt);
    log.appendChild(hero);
  }

  function renderInitial() {
    log.innerHTML = '';
    renderHero();
    history.forEach(function (m) { addMessage(m.role, m.content); });
  }

  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 110) + 'px';
  }

  /* Respons server: JSON biasa (ditolak sebelum diproses: limit, sesi, validasi) atau aliran NDJSON
     dengan event berurutan received -> started -> reply. onEvent dipanggil begitu tiap event tiba. */
  function readStream(res, onEvent) {
    var reader = res.body.getReader();
    var decoder = new TextDecoder();
    var buf = '';
    function handle(line) {
      line = line.trim();
      if (!line) return;
      var ev;
      try { ev = JSON.parse(line); } catch (e) { return; }
      if (ev && typeof ev.type === 'string') onEvent(ev);
    }
    function pump() {
      return reader.read().then(function (chunk) {
        if (chunk.done) { handle(buf + decoder.decode()); return; }
        buf += decoder.decode(chunk.value, { stream: true });
        var nl;
        while ((nl = buf.indexOf('\n')) >= 0) {
          handle(buf.slice(0, nl));
          buf = buf.slice(nl + 1);
        }
        return pump();
      });
    }
    return pump();
  }

  function send(text) {
    text = (text || '').replace(/\s+$/, '');
    if (busy || !text.trim()) return;
    if (text.length > maxChars) text = text.slice(0, maxChars);

    var row = addMessage('user', text);
    setStatus(row, 'sending');
    expireIfIdle();
    var prior = history.slice(-HISTORY_SENT);
    history.push({ role: 'user', content: text });
    save();

    input.value = '';
    autosize();
    setBusy(true);
    var token = ++requestSeq;   // hasil request lama/terlambat tidak boleh menimpa request aktif
    var done = false;
    var sentAt = 0;          // kapan "Terkirim" tampil
    var startedSeen = false; // server sudah mengonfirmasi pemrosesan dimulai
    var readShown = false;
    var typingAt = 0;        // kapan titik tampil
    var readTimer = null;

    // "Dibaca" lalu titik tiga, dalam satu langkah, hanya bila server sudah mengirim `started`.
    function revealRead() {
      if (readShown || !startedSeen || token !== requestSeq) return;
      readShown = true;
      if (readTimer) { clearTimeout(readTimer); readTimer = null; }
      setStatus(row, 'read');
      showTyping();
      typingAt = Date.now();
    }

    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, REQUEST_TIMEOUT_MS) : null;

    function settle(r) {
      if (done || token !== requestSeq) return;
      done = true;
      if (timer) clearTimeout(timer);
      if (readTimer) { clearTimeout(readTimer); readTimer = null; }
      revealRead();   // balasan datang sebelum jeda selesai: tampilkan "Dibaca" dulu (server memang sudah memproses)
      // Titik hanya ada bila "Dibaca" sudah tampil; tanpa titik tidak ada yang perlu ditunggu.
      var wait = typingAt ? Math.max(0, MIN_TYPING_MS - (Date.now() - typingAt)) : 0;
      // Indikator dan balasan diganti dalam satu langkah sinkron: tidak ada celah kosong/tumpang tindih.
      setTimeout(function () { finish(r, row); }, wait);
    }

    var reply = null;
    function onEvent(ev) {
      if (done || token !== requestSeq) return;
      if (ev.type === 'received') { setStatus(row, 'sent'); if (!sentAt) sentAt = Date.now(); }
      else if (ev.type === 'started') {
        setStatus(row, 'sent');
        if (!sentAt) sentAt = Date.now();
        if (startedSeen) return;
        startedSeen = true;
        readTimer = setTimeout(revealRead, Math.max(0, READ_DELAY_MS - (Date.now() - sentAt)));
      }
      else if (ev.type === 'reply' && typeof ev.reply === 'string') reply = { reply: ev.reply, error: !!ev.fallback };
    }

    fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/x-ndjson, application/json',
        'X-CSRF-TOKEN': csrf(),
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ message: text, history: prior }),
      signal: ctrl ? ctrl.signal : undefined
    })
      .then(function (res) {
        var type = (res.headers && res.headers.get && res.headers.get('Content-Type')) || '';
        if (res.ok && type.indexOf('ndjson') >= 0 && res.body && res.body.getReader) {
          return readStream(res, onEvent).then(function () {
            if (!reply) throw new Error('incomplete');
            return reply;
          });
        }
        if (res.status === 429) {
          return { reply: 'Terlalu banyak pesan dalam waktu singkat. Mohon tunggu sebentar, lalu coba lagi.', error: true };
        }
        if (res.status === 419) {
          return { reply: 'Sesi halaman sudah kedaluwarsa. Mohon muat ulang halaman, lalu coba lagi.', error: true };
        }
        return res.json().then(function (data) {
          if (!data || typeof data.reply !== 'string') throw new Error('bad');
          return { reply: data.reply, error: !!data.fallback || !res.ok };
        });
      })
      .catch(function () {
        return {
          reply: 'Maaf, koneksi ke ALIGO terputus. Silakan periksa koneksi internet Anda' + (wa ? ', atau hubungi CS ALIGO lewat WhatsApp di ' + wa : '') + '.',
          error: true
        };
      })
      .then(settle);
  }

  function finish(r, row) {
    hideTyping();
    // Pesan yang tak pernah dikonfirmasi server (ditolak/timeout/putus) ditandai gagal;
    // yang sudah Terkirim/Dibaca tetap apa adanya.
    var st = row && row.getAttribute('data-status');
    if (st === 'sending') setStatus(row, 'failed');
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
