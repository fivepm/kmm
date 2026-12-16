(function () {
  'use strict';

  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

  var scanPanel = document.getElementById('scan-panel');
  var pinPanel = document.getElementById('pin-panel');
  var buatPinPanel = document.getElementById('buat-pin-panel');
  var lockedPanel = document.getElementById('locked-panel');
  var qrReaderEl = document.getElementById('qr-reader');
  var qrShell = document.querySelector('.qr-reader-shell');
  var btnStart = document.getElementById('btn-start-camera');
  var btnStop = document.getElementById('btn-stop-camera');
  var qrFile = document.getElementById('qr-file');
  var scanStatus = document.getElementById('scan-status');
  var pinForm = document.getElementById('pin-form');
  var pinInput = document.getElementById('pin-input');
  var pinStatus = document.getElementById('pin-status');
  var btnBackScan = document.getElementById('btn-back-scan');
  var buatPinForm = document.getElementById('buat-pin-form');
  var buatPinInput = document.getElementById('buat-pin-input');
  var buatPinConfirm = document.getElementById('buat-pin-confirm');
  var buatPinStatus = document.getElementById('buat-pin-status');
  var btnBackScan3 = document.getElementById('btn-back-scan-3');
  var lockedMessage = document.getElementById('locked-message');
  var btnResetPin = document.getElementById('btn-reset-pin');
  var btnBackScan2 = document.getElementById('btn-back-scan-2');

  var scanner = null;
  var scanning = false;
  var handling = false;
  var lastToken = '';
  var lastTokenAt = 0;

  function fireAlert(options) {
    if (typeof window.Swal !== 'undefined') {
      return window.Swal.fire(options);
    }
    return Promise.resolve();
  }

  function showLoginSuccess(redirectUrl, message) {
    if (typeof window.Swal === 'undefined') {
      window.location.href = redirectUrl;
      return;
    }

    window.Swal.fire({
      icon: 'success',
      title: 'Berhasil Masuk',
      text: message || 'Mengalihkan ke halaman utama...',
      timer: 1300,
      timerProgressBar: true,
      showConfirmButton: false,
      allowOutsideClick: false,
      allowEscapeKey: false
    }).then(function () {
      window.location.href = redirectUrl;
    });
  }

  function setScanStatus(text) {
    if (scanStatus) {
      scanStatus.textContent = text || '';
    }
  }

  function setScanning(active) {
    scanning = active;
    if (qrShell) {
      qrShell.setAttribute('data-scanning', active ? 'true' : 'false');
    }
    if (btnStart) {
      btnStart.classList.toggle('hidden', active);
    }
    if (btnStop) {
      btnStop.classList.toggle('hidden', !active);
    }
  }

  function showPanel(panel) {
    [scanPanel, pinPanel, buatPinPanel, lockedPanel].forEach(function (el) {
      if (el) {
        el.classList.add('hidden');
      }
    });
    if (panel) {
      panel.classList.remove('hidden');
    }
  }

  async function stopCamera() {
    if (!scanner || !scanning) {
      return;
    }
    try {
      await scanner.stop();
      scanner.clear();
    } catch (e) {
      // abaikan
    }
    setScanning(false);
  }

  async function startCamera() {
    if (scanning || handling) {
      return;
    }
    if (typeof window.Html5Qrcode === 'undefined') {
      fireAlert({ icon: 'error', title: 'Kamera tidak tersedia', text: 'Library pemindai QR gagal dimuat.' });
      return;
    }

    if (!scanner) {
      scanner = new window.Html5Qrcode('qr-reader');
    }

    try {
      await scanner.start(
        { facingMode: 'environment' },
        {
          fps: 10,
          qrbox: function (viewfinderWidth, viewfinderHeight) {
            var minEdge = Math.min(viewfinderWidth, viewfinderHeight);
            var size = Math.max(180, Math.floor(minEdge * 0.7));
            return { width: size, height: size };
          }
        },
        function (decodedText) {
          handleDecoded(decodedText);
        },
        function () {
          // abaikan error pembacaan frame
        }
      );
      setScanning(true);
      setScanStatus('Arahkan kamera ke QR code pribadi Anda.');
    } catch (error) {
      var message = error && error.message ? String(error.message) : 'Pastikan izin kamera diberikan dan koneksi HTTPS aktif.';
      fireAlert({ icon: 'error', title: 'Gagal membuka kamera', text: message });
    }
  }

  function handleDecoded(token) {
    var clean = (token || '').trim();
    if (!clean || handling) {
      return;
    }

    var now = Date.now();
    if (clean === lastToken && now - lastTokenAt < 3000) {
      return;
    }
    lastToken = clean;
    lastTokenAt = now;

    submitToken(clean);
  }

  async function submitToken(token) {
    handling = true;
    setScanStatus('Memeriksa QR...');

    try {
      var response = await fetch('/auth/qr', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ token: token })
      });
      var data = await response.json();

      if (response.ok && data.status === 'success') {
        if (data.next === 'pin' || data.next === 'buat_pin') {
          await stopCamera();
          setScanStatus('');

          if (data.next === 'buat_pin') {
            showPanel(buatPinPanel);
            if (buatPinInput) {
              buatPinInput.value = '';
              buatPinInput.focus();
            }
            if (buatPinConfirm) {
              buatPinConfirm.value = '';
            }
            if (buatPinStatus) {
              buatPinStatus.textContent = '';
            }
            return;
          }

          showPanel(pinPanel);
          if (pinInput) {
            pinInput.value = '';
            pinInput.focus();
          }
          return;
        }
        if (data.redirect) {
          await stopCamera();
          showLoginSuccess(data.redirect, data.message);
          return;
        }
      }

      setScanStatus(data.message || 'QR tidak dikenali.');
      fireAlert({
        icon: 'error',
        title: 'QR tidak valid',
        text: data.message || 'QR tidak dikenali atau akun tidak aktif.'
      });
    } catch (error) {
      setScanStatus('Terjadi kesalahan koneksi.');
      fireAlert({
        icon: 'error',
        title: 'Gagal',
        text: 'Tidak dapat menghubungi server. Coba lagi.'
      });
    } finally {
      handling = false;
    }
  }

  function showLocked(message, resetAvailable) {
    showPanel(lockedPanel);
    if (lockedMessage) {
      lockedMessage.textContent = message || 'Akun terkunci sementara.';
    }
    if (btnResetPin) {
      btnResetPin.classList.toggle('hidden', !resetAvailable);
    }
  }

  if (btnStart) {
    btnStart.addEventListener('click', startCamera);
  }

  if (btnStop) {
    btnStop.addEventListener('click', async function () {
      await stopCamera();
      setScanStatus('');
    });
  }

  if (qrFile) {
    qrFile.addEventListener('change', async function () {
      var file = qrFile.files && qrFile.files[0];
      if (!file || handling) {
        return;
      }
      await stopCamera();
      if (typeof window.Html5Qrcode === 'undefined') {
        fireAlert({ icon: 'error', title: 'Gagal', text: 'Library pemindai QR tidak tersedia.' });
        return;
      }
      if (!scanner) {
        scanner = new window.Html5Qrcode('qr-reader');
      }
      setScanStatus('Membaca gambar QR...');
      try {
        var decoded = await scanner.scanFile(file, true);
        if (typeof decoded === 'string') {
          handleDecoded(decoded);
        }
      } catch (error) {
        setScanStatus('QR pada gambar tidak terbaca.');
        fireAlert({ icon: 'error', title: 'QR tidak terbaca', text: 'Pastikan gambar jelas dan berisi QR yang valid.' });
      } finally {
        qrFile.value = '';
      }
    });
  }

  if (pinInput) {
    pinInput.addEventListener('input', function () {
      var digits = pinInput.value.replace(/\D/g, '').slice(0, 6);
      if (pinInput.value !== digits) {
        pinInput.value = digits;
      }
    });
  }

  if (pinForm) {
    pinForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (!pinInput) {
        return;
      }

      var pin = pinInput.value.trim();
      if (!/^\d{6}$/.test(pin)) {
        if (pinStatus) {
          pinStatus.textContent = 'PIN harus 6 digit angka.';
        }
        return;
      }

      if (pinStatus) {
        pinStatus.textContent = '';
      }
      var submitBtn = pinForm.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
      }

      try {
        var response = await fetch('/auth/pin', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({ pin: pin })
        });
        var data = await response.json();

        if (response.ok && data.status === 'success') {
          showLoginSuccess(data.redirect || '/dashboard', data.message);
          return;
        }

        pinInput.value = '';

        if (data.reset_pin || data.code === 'akun_terkunci') {
          showLocked(data.message, true);
          return;
        }

        if (data.code === 'pending_expired') {
          showPanel(scanPanel);
          setScanStatus(data.message || 'Silakan pindai QR kembali.');
          return;
        }

        if (pinStatus) {
          pinStatus.textContent = data.message || 'PIN salah.';
        }
        pinInput.focus();
      } catch (error) {
        if (pinStatus) {
          pinStatus.textContent = 'Terjadi kesalahan koneksi.';
        }
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
        }
      }
    });
  }

  function maskDigits(el) {
    if (!el) {
      return;
    }
    el.addEventListener('input', function () {
      var digits = el.value.replace(/\D/g, '').slice(0, 6);
      if (el.value !== digits) {
        el.value = digits;
      }
    });
  }

  maskDigits(buatPinInput);
  maskDigits(buatPinConfirm);

  if (buatPinForm) {
    buatPinForm.addEventListener('submit', async function (event) {
      event.preventDefault();

      var pin = buatPinInput ? buatPinInput.value.trim() : '';
      var konfirmasi = buatPinConfirm ? buatPinConfirm.value.trim() : '';

      if (!/^\d{6}$/.test(pin)) {
        if (buatPinStatus) {
          buatPinStatus.textContent = 'PIN harus 6 digit angka.';
        }
        return;
      }

      if (pin !== konfirmasi) {
        if (buatPinStatus) {
          buatPinStatus.textContent = 'Konfirmasi PIN tidak sama. Ulangi.';
        }
        return;
      }

      if (buatPinStatus) {
        buatPinStatus.textContent = '';
      }

      var submitBtn = buatPinForm.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
      }

      try {
        var response = await fetch('/auth/pin-baru', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({ pin: pin, pin_konfirmasi: konfirmasi })
        });
        var data = await response.json();

        if (response.ok && data.status === 'success') {
          showLoginSuccess(data.redirect || '/dashboard', data.message);
          return;
        }

        if (data.code === 'pending_expired') {
          showPanel(scanPanel);
          setScanStatus(data.message || 'Silakan pindai QR kembali.');
          return;
        }

        if (data.code === 'pin_sudah_ada') {
          showPanel(pinPanel);
          if (pinInput) {
            pinInput.value = '';
            pinInput.focus();
          }
          return;
        }

        if (buatPinStatus) {
          buatPinStatus.textContent = data.message || 'PIN gagal dibuat.';
        }
      } catch (error) {
        if (buatPinStatus) {
          buatPinStatus.textContent = 'Terjadi kesalahan koneksi.';
        }
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
        }
      }
    });
  }

  function backToScan() {
    showPanel(scanPanel);
    if (pinInput) {
      pinInput.value = '';
    }
    if (buatPinInput) {
      buatPinInput.value = '';
    }
    if (buatPinConfirm) {
      buatPinConfirm.value = '';
    }
    if (buatPinStatus) {
      buatPinStatus.textContent = '';
    }
    if (pinStatus) {
      pinStatus.textContent = '';
    }
    setScanStatus('');
  }

  if (btnBackScan) {
    btnBackScan.addEventListener('click', backToScan);
  }

  if (btnBackScan3) {
    btnBackScan3.addEventListener('click', backToScan);
  }

  if (btnBackScan2) {
    btnBackScan2.addEventListener('click', backToScan);
  }

  if (btnResetPin) {
    btnResetPin.addEventListener('click', function () {
      fireAlert({
        icon: 'info',
        title: 'Reset PIN',
        text: 'Hubungi Ketua KMM Desa untuk mereset PIN akun Anda.',
        confirmButtonText: 'Mengerti'
      });
    });
  }

  var btnPasskeyLogin = document.getElementById('btn-passkey-login');
  if (btnPasskeyLogin) {
    function base64UrlToBuffer(b64url) {
      var b64 = b64url.replace(/-/g, '+').replace(/_/g, '/');
      while (b64.length % 4 !== 0) {
        b64 += '=';
      }
      var bin = atob(b64);
      var bytes = new Uint8Array(bin.length);
      for (var i = 0; i < bin.length; i++) {
        bytes[i] = bin.charCodeAt(i);
      }
      return bytes.buffer;
    }

    function bufferToBase64Url(buf) {
      var bytes = new Uint8Array(buf);
      var bin = '';
      for (var i = 0; i < bytes.length; i++) {
        bin += String.fromCharCode(bytes[i]);
      }
      return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    btnPasskeyLogin.addEventListener('click', async function () {
      if (!window.PublicKeyCredential || !navigator.credentials) {
        fireAlert({ icon: 'error', title: 'Tidak Didukung', text: 'Browser atau perangkat Anda tidak mendukung Passkey (WebAuthn).' });
        return;
      }

      await stopCamera();
      btnPasskeyLogin.disabled = true;
      setScanStatus('Menyiapkan autentikasi passkey...');

      try {
        var optRes = await fetch('/auth/passkey/options', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({})
        });
        var optData = await optRes.json();
        if (!optRes.ok || !optData.ok || !optData.options || !optData.options.publicKey) {
          throw new Error(optData.message || 'Gagal memulai login passkey.');
        }

        var publicKey = optData.options.publicKey;
        publicKey.challenge = base64UrlToBuffer(publicKey.challenge);
        if (Array.isArray(publicKey.allowCredentials)) {
          publicKey.allowCredentials = publicKey.allowCredentials.map(function (c) {
            if (typeof c.id === 'string') {
              c.id = base64UrlToBuffer(c.id);
            }
            return c;
          });
        }

        setScanStatus('Selesaikan verifikasi biometrik/kunci keamanan perangkat Anda...');
        var assertion = await navigator.credentials.get({ publicKey: publicKey });
        if (!assertion || !assertion.response) {
          throw new Error('Autentikasi passkey dibatalkan.');
        }

        var verifyRes = await fetch('/auth/passkey/verify', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            id: bufferToBase64Url(assertion.rawId),
            clientDataJSON: bufferToBase64Url(assertion.response.clientDataJSON),
            authenticatorData: bufferToBase64Url(assertion.response.authenticatorData),
            signature: bufferToBase64Url(assertion.response.signature)
          })
        });
        var verifyData = await verifyRes.json();
        if (!verifyRes.ok || !verifyData.ok) {
          throw new Error(verifyData.message || 'Login passkey gagal.');
        }

        showLoginSuccess(verifyData.redirect || '/dashboard', verifyData.message || 'Login passkey berhasil.');
      } catch (err) {
        var msg = err && err.message ? err.message : 'Login passkey gagal.';
        if (err && err.name === 'NotAllowedError') {
          msg = 'Autentikasi passkey dibatalkan atau waktu habis.';
        }
        setScanStatus(msg);
        fireAlert({ icon: 'error', title: 'Gagal Masuk', text: msg });
      } finally {
        btnPasskeyLogin.disabled = false;
      }
    });
  }
})();
