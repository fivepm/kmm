(function () {
  'use strict';

  var cfgEl = document.getElementById('presensi-config');
  if (!cfgEl) {
    return;
  }

  var scanUrl = cfgEl.getAttribute('data-scan-url') || '';
  var manualUrl = cfgEl.getAttribute('data-manual-url') || '';
  var searchUrl = cfgEl.getAttribute('data-search-url') || '';
  var csrf = cfgEl.getAttribute('data-csrf') || '';

  var statusBadge = document.getElementById('scan-status-badge');
  var btnStart = document.getElementById('btn-scan-start');
  var btnStop = document.getElementById('btn-scan-stop');
  var lastCard = document.getElementById('last-scan-card');
  var lastFoto = document.getElementById('last-scan-foto');
  var lastNama = document.getElementById('last-scan-nama');
  var lastKelompok = document.getElementById('last-scan-kelompok');
  var lastPesan = document.getElementById('last-scan-pesan');

  var scanner = null;
  var requestInFlight = false;
  var lastToken = '';
  var lastTokenAt = 0;
  var DEBOUNCE_MS = 3500;

  function setStatus(text, isReady) {
    if (!statusBadge) return;
    statusBadge.textContent = text;
    statusBadge.className = isReady ? 'badge-success' : 'badge-warning';
  }

  function showResult(data) {
    var ok = data && data.status === 'success';
    var peserta = data && data.peserta ? data.peserta : null;

    if (lastCard && peserta) {
      lastCard.classList.remove('hidden');
      if (lastFoto) lastFoto.src = peserta.foto_url || '';
      if (lastNama) lastNama.textContent = peserta.nama || '-';
      if (lastKelompok) lastKelompok.textContent = peserta.kelompok || '-';
      if (lastPesan) {
        lastPesan.textContent = data.message || '';
        lastPesan.className = 'mt-1 text-xs font-semibold ' + (ok ? 'text-emerald-600' : 'text-rose-600');
      }
    }

    if (typeof window.Swal === 'undefined') {
      return;
    }

    if (ok) {
      window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: (peserta ? peserta.nama + ' (' + peserta.kelompok + ')' : 'Berhasil'),
        text: data.message || 'Presensi tercatat.',
        showConfirmButton: false,
        timer: 2500,
        timerProgressBar: true
      });
      return;
    }

    var html = '';
    if (peserta && peserta.foto_url) {
      html = '<div style="display:flex;align-items:center;gap:12px;justify-content:center;margin-bottom:8px;">' +
        '<img src="' + peserta.foto_url + '" alt="" style="width:48px;height:64px;object-fit:cover;border-radius:8px;">' +
        '<div style="text-align:left;"><strong>' + escapeHtml(peserta.nama || '') + '</strong><br><small>' + escapeHtml(peserta.kelompok || '') + '</small></div>' +
        '</div>';
    }
    html += '<p>' + escapeHtml((data && data.message) || 'Gagal memproses presensi.') + '</p>';

    window.Swal.fire({
      icon: 'warning',
      title: 'Presensi Ditolak',
      html: html,
      timer: 3000,
      showConfirmButton: true,
      confirmButtonText: 'OK'
    });
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function kirimScan(decodedText) {
    var now = Date.now();
    if (requestInFlight) {
      return;
    }
    if (decodedText === lastToken && (now - lastTokenAt) < DEBOUNCE_MS) {
      return;
    }

    lastToken = decodedText;
    lastTokenAt = now;
    requestInFlight = true;

    var form = new FormData();
    form.append('_token', csrf);
    form.append('qr_token', decodedText);

    fetch(scanUrl, {
      method: 'POST',
      headers: { 'Accept': 'application/json' },
      body: form
    })
      .then(function (res) { return res.json(); })
      .then(function (data) { showResult(data); })
      .catch(function () {
        showResult({ status: 'error', message: 'Gagal terhubung ke server.' });
      })
      .finally(function () {
        requestInFlight = false;
      });
  }

  function startCamera() {
    if (typeof window.Html5Qrcode === 'undefined') {
      setStatus('Pustaka QR tidak tersedia', false);
      return;
    }

    if (!scanner) {
      scanner = new window.Html5Qrcode('qr-reader');
    }

    scanner.start(
      { facingMode: 'environment' },
      { fps: 10, qrbox: { width: 240, height: 240 } },
      kirimScan,
      function () {}
    ).then(function () {
      setStatus('Kamera siaga', true);
      if (btnStart) btnStart.classList.add('hidden');
      if (btnStop) btnStop.classList.remove('hidden');
    }).catch(function () {
      setStatus('Kamera tidak tersedia / ditolak', false);
    });
  }

  function stopCamera() {
    if (!scanner) return;
    scanner.stop().then(function () {
      setStatus('Kamera dijeda', false);
      if (btnStart) btnStart.classList.remove('hidden');
      if (btnStop) btnStop.classList.add('hidden');
    }).catch(function () {});
  }

  if (btnStart) btnStart.addEventListener('click', startCamera);
  if (btnStop) btnStop.addEventListener('click', stopCamera);
  startCamera();

  // Pencarian peserta untuk input manual
  var searchInput = document.getElementById('manual-search');
  var btnSearch = document.getElementById('btn-manual-search');
  var selectPeserta = document.getElementById('manual-peserta-id');
  var manualForm = document.getElementById('manual-form');

  function cariPeserta() {
    if (!searchInput || !selectPeserta) return;
    var q = searchInput.value.trim();
    fetch(searchUrl + '?q=' + encodeURIComponent(q), {
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        selectPeserta.innerHTML = '';
        var items = (data && Array.isArray(data.items)) ? data.items : [];
        if (items.length === 0) {
          var emptyOpt = document.createElement('option');
          emptyOpt.value = '';
          emptyOpt.textContent = '-- Tidak ada muda-mudi cocok --';
          selectPeserta.appendChild(emptyOpt);
          return;
        }
        items.forEach(function (item) {
          var opt = document.createElement('option');
          opt.value = String(item.id);
          opt.textContent = item.nama + ' (' + item.kelompok + ')';
          selectPeserta.appendChild(opt);
        });
      })
      .catch(function () {});
  }

  if (btnSearch) btnSearch.addEventListener('click', cariPeserta);
  if (searchInput) {
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        cariPeserta();
      }
    });
  }

  if (manualForm) {
    manualForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!selectPeserta || !selectPeserta.value) {
        return;
      }
      var formData = new FormData(manualForm);
      fetch(manualUrl, {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: formData
      })
        .then(function (res) { return res.json(); })
        .then(function (data) { showResult(data); })
        .catch(function () {
          showResult({ status: 'error', message: 'Gagal menyimpan presensi manual.' });
        });
    });
  }
})();
