(function () {
  'use strict';

  // Menu mobile
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // Salin kode
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var el = document.querySelector(btn.getAttribute('data-copy'));
      if (!el) return;
      var text = el.textContent.trim();
      var done = function () {
        var old = btn.textContent;
        btn.textContent = 'Tersalin ✔';
        setTimeout(function () { btn.textContent = old; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { fallback(text, done); });
      } else {
        fallback(text, done);
      }
    });
  });
  function fallback(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); cb(); } catch (e) { /* abaikan */ }
    document.body.removeChild(ta);
  }

  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // Penghitung karakter
  document.querySelectorAll('[data-counter]').forEach(function (ta) {
    var out = document.querySelector(ta.getAttribute('data-counter'));
    if (!out) return;
    var upd = function () { out.textContent = ta.value.length.toLocaleString('id-ID'); };
    ta.addEventListener('input', upd);
    upd();
  });

  // Validasi berkas di sisi klien (server tetap memvalidasi ulang)
  var fileInput = document.getElementById('bukti');
  var list = document.getElementById('file-list');
  if (fileInput && list) {
    fileInput.addEventListener('change', function () {
      var maxFiles = parseInt(fileInput.getAttribute('data-max-files'), 10) || 4;
      var maxMB = parseInt(fileInput.getAttribute('data-max-mb'), 10) || 5;
      var okTypes = ['image/jpeg', 'image/png', 'image/webp'];
      list.innerHTML = '';
      var files = Array.prototype.slice.call(fileInput.files);
      var problem = false;
      if (files.length > maxFiles) {
        problem = true;
        addLine('Maksimal ' + maxFiles + ' berkas. Kurangi pilihan Anda.', true);
      }
      files.forEach(function (f) {
        var bad = false;
        var msg = f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)';
        if (okTypes.indexOf(f.type) === -1) { bad = true; msg += ' — format tidak didukung'; }
        else if (f.size > maxMB * 1048576) { bad = true; msg += ' — melebihi ' + maxMB + ' MB'; }
        if (bad) problem = true;
        addLine(msg, bad);
      });
      if (problem) {
        fileInput.value = '';
        addLine('Pilihan berkas dikosongkan. Silakan pilih ulang.', true);
      }
    });
  }
  function addLine(text, bad) {
    var li = document.createElement('li');
    li.textContent = text;
    if (bad) li.className = 'bad';
    list.appendChild(li);
  }

  // Konfirmasi aksi berbahaya
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Templat balasan (admin)
  document.querySelectorAll('[data-template-select]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var o = sel.options[sel.selectedIndex];
      var ta = document.getElementById(sel.getAttribute('data-target'));
      if (!ta || !o || !o.getAttribute('data-body')) return;
      ta.value = o.getAttribute('data-body');
      ta.focus();
      sel.selectedIndex = 0;
    });
  });

  // Anti-spam proof-of-work (dihitung di browser, tanpa layanan pihak ketiga)
  document.querySelectorAll('form[data-pow]').forEach(function (form) {
    var bits = parseInt(form.getAttribute('data-pow'), 10) || 0;
    var chIn = form.querySelector('input[name="pow_ch"]');
    var nIn = form.querySelector('input[name="pow_n"]');
    var btn = form.querySelector('[data-pow-btn]');
    if (!bits || !chIn || !nIn) return;
    var encoder = new TextEncoder();
    var solving = false;

    function zeroBits(buf) {
      var a = new Uint8Array(buf), n = 0;
      for (var i = 0; i < a.length; i++) {
        if (a[i] === 0) { n += 8; continue; }
        for (var k = 7; k >= 0; k--) {
          if ((a[i] >> k) & 1) return n;
          n++;
        }
      }
      return n;
    }

    async function solve(ch) {
      var n = 0;
      for (;;) {
        var jobs = [];
        for (var i = 0; i < 256; i++) {
          jobs.push(crypto.subtle.digest('SHA-256', encoder.encode(ch + ':' + (n + i))));
        }
        var res = await Promise.all(jobs);
        for (var j = 0; j < res.length; j++) {
          if (zeroBits(res[j]) >= bits) return n + j;
        }
        n += 256;
      }
    }

    form.addEventListener('submit', function (ev) {
      if (nIn.value !== '') return;
      ev.preventDefault();
      if (solving) return;
      if (!window.crypto || !crypto.subtle) {
        window.alert('Browser Anda tidak mendukung verifikasi anti-spam. Gunakan browser yang lebih baru dan akses situs lewat HTTPS.');
        return;
      }
      solving = true;
      var label = btn ? btn.textContent : '';
      if (btn) { btn.disabled = true; btn.textContent = 'Memverifikasi…'; }
      solve(chIn.value).then(function (n) {
        nIn.value = String(n);
        form.submit();
      }, function () {
        solving = false;
        if (btn) { btn.disabled = false; btn.textContent = label; }
      });
    });
  });

  // Keluar cepat: tombol atau tekan Esc tiga kali
  var quickExit = function (ev) {
    if (ev) ev.preventDefault();
    try { window.open('https://www.google.com', '_blank', 'noopener'); } catch (e) { /* abaikan */ }
    window.location.replace('https://www.google.com');
  };
  document.querySelectorAll('[data-quick-exit]').forEach(function (a) {
    a.addEventListener('click', quickExit);
  });
  var escCount = 0, escTimer = null;
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    escCount++;
    clearTimeout(escTimer);
    escTimer = setTimeout(function () { escCount = 0; }, 1200);
    if (escCount >= 3) quickExit();
  });

  // Gulir obrolan ke pesan terbaru
  document.querySelectorAll('[data-chat]').forEach(function (c) { c.scrollTop = c.scrollHeight; });
})();
