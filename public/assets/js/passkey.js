(function () {
  'use strict';

  var btnRegister = document.getElementById('btn-register-passkey');
  if (!btnRegister) {
    return;
  }

  var deviceInput = document.getElementById('passkey-device-name');
  var statusEl = document.getElementById('passkey-register-status');

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function showAlert(icon, title, text) {
    if (window.Swal) {
      return window.Swal.fire({ icon: icon, title: title, text: text });
    }
    return Promise.resolve();
  }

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

  function prepareCreateOptions(publicKey) {
    publicKey.challenge = base64UrlToBuffer(publicKey.challenge);
    if (publicKey.user && typeof publicKey.user.id === 'string') {
      publicKey.user.id = base64UrlToBuffer(publicKey.user.id);
    }
    if (Array.isArray(publicKey.excludeCredentials)) {
      publicKey.excludeCredentials = publicKey.excludeCredentials.map(function (cred) {
        if (typeof cred.id === 'string') {
          cred.id = base64UrlToBuffer(cred.id);
        }
        return cred;
      });
    }
    return publicKey;
  }

  btnRegister.addEventListener('click', function () {
    if (!window.PublicKeyCredential || !navigator.credentials) {
      showAlert('error', 'Tidak Didukung', 'Browser atau perangkat Anda tidak mendukung Passkey (WebAuthn).');
      return;
    }

    btnRegister.disabled = true;
    if (statusEl) {
      statusEl.textContent = 'Menyiapkan pendaftaran passkey...';
    }

    fetch('/passkey/register/options', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken(),
        'Accept': 'application/json'
      },
      body: JSON.stringify({})
    })
      .then(function (res) {
        return res.json().then(function (data) {
          return { ok: res.ok, data: data };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.data.ok || !result.data.options || !result.data.options.publicKey) {
          throw new Error(result.data.message || 'Gagal memulai pendaftaran passkey.');
        }

        if (statusEl) {
          statusEl.textContent = 'Ikuti instruksi biometrik/kunci keamanan pada perangkat Anda...';
        }

        var publicKey = prepareCreateOptions(result.data.options.publicKey);
        return navigator.credentials.create({ publicKey: publicKey });
      })
      .then(function (credential) {
        if (!credential || !credential.response) {
          throw new Error('Pendaftaran passkey dibatalkan.');
        }

        var transports = [];
        if (typeof credential.response.getTransports === 'function') {
          transports = credential.response.getTransports();
        }

        var payload = {
          nama_perangkat: deviceInput ? deviceInput.value.trim() : '',
          clientDataJSON: bufferToBase64Url(credential.response.clientDataJSON),
          attestationObject: bufferToBase64Url(credential.response.attestationObject),
          transports: transports
        };

        return fetch('/passkey/register/verify', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken(),
            'Accept': 'application/json'
          },
          body: JSON.stringify(payload)
        }).then(function (res) {
          return res.json().then(function (data) {
            return { ok: res.ok, data: data };
          });
        });
      })
      .then(function (result) {
        if (!result.ok || !result.data.ok) {
          throw new Error(result.data.message || 'Gagal memverifikasi passkey.');
        }

        return showAlert('success', 'Berhasil', result.data.message || 'Passkey berhasil didaftarkan.').then(function () {
          window.location.reload();
        });
      })
      .catch(function (err) {
        var message = err && err.message ? err.message : 'Pendaftaran passkey dibatalkan atau gagal.';
        if (err && err.name === 'NotAllowedError') {
          message = 'Pendaftaran passkey dibatalkan atau waktu habis.';
        } else if (err && err.name === 'InvalidStateError') {
          message = 'Perangkat ini sudah memiliki passkey yang terdaftar untuk akun ini.';
        }
        if (statusEl) {
          statusEl.textContent = message;
        }
        showAlert('error', 'Gagal', message);
      })
      .finally(function () {
        btnRegister.disabled = false;
      });
  });
})();
