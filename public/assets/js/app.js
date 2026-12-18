(function () {
  'use strict';

  var earlyInstallPrompt = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    earlyInstallPrompt = event;
  });

  function initTheme() {
    var toggles = document.querySelectorAll('[data-theme-toggle]');
    var syncThemeState = function (isDark) {
      toggles.forEach(function (btn) {
        btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      });
      var meta = document.querySelector('meta[name="theme-color"]');
      if (meta) {
        meta.setAttribute('content', isDark ? '#0C1B33' : '#F5F7FB');
      }
    };

    syncThemeState(document.documentElement.classList.contains('dark'));

    toggles.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var isDark = document.documentElement.classList.toggle('dark');
        syncThemeState(isDark);
        try {
          localStorage.setItem('kmm-theme', isDark ? 'dark' : 'light');
        } catch (e) {
          // abaikan bila localStorage tidak tersedia
        }
      });
    });
  }

  function initSidebar() {
    var sidebar = document.getElementById('app-sidebar');
    var overlay = document.querySelector('[data-sidebar-overlay]');
    if (!sidebar) {
      return;
    }

    function setOpen(open) {
      sidebar.classList.toggle('-translate-x-full', !open);
      if (overlay) {
        overlay.classList.toggle('hidden', !open);
      }
      document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }

    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        setOpen(sidebar.classList.contains('-translate-x-full'));
      });
    });

    if (overlay) {
      overlay.addEventListener('click', function () {
        setOpen(false);
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
        setOpen(false);
        var opener = document.querySelector('header [data-sidebar-toggle]');
        if (opener && typeof opener.focus === 'function') {
          opener.focus();
        }
      }
    });
  }

  function initAccordion() {
    document.querySelectorAll('[data-accordion-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var panel = document.getElementById(btn.getAttribute('aria-controls'));
        if (!panel) {
          return;
        }
        var expanded = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        panel.classList.toggle('hidden', expanded);
        if (!expanded) {
          panel.classList.remove('animate-fade-up');
          void panel.offsetWidth;
          panel.classList.add('animate-fade-up');
        }
        var chevron = btn.querySelector('[data-chevron]');
        if (chevron) {
          chevron.classList.toggle('rotate-180', !expanded);
        }
      });
    });
  }

  function initFlash() {
    var dataEl = document.getElementById('flash-data');
    if (!dataEl) {
      return;
    }

    var flashes = [];
    try {
      flashes = JSON.parse(dataEl.textContent || '[]');
    } catch (e) {
      flashes = [];
    }

    if (!Array.isArray(flashes) || flashes.length === 0) {
      return;
    }

    if (typeof window.Swal === 'undefined') {
      return;
    }

    var icons = {
      success: 'success',
      error: 'error',
      warning: 'warning',
      info: 'info'
    };

    var titles = {
      success: 'Berhasil',
      error: 'Gagal',
      warning: 'Perhatian',
      info: 'Informasi'
    };

    flashes.reduce(function (chain, flash) {
      return chain.then(function () {
        var type = flash && flash.type ? String(flash.type) : 'info';
        return window.Swal.fire({
          icon: icons[type] || 'info',
          title: titles[type] || 'Informasi',
          text: flash && flash.message ? String(flash.message) : '',
          confirmButtonText: 'OK'
        });
      });
    }, Promise.resolve());
  }

  function initLogoutForms() {
    document.querySelectorAll('form[data-confirm-logout]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (form.dataset.confirmed === '1') {
          return;
        }
        event.preventDefault();

        var submit = function () {
          form.dataset.confirmed = '1';
          if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
          } else {
            form.submit();
          }
        };

        if (typeof window.Swal === 'undefined') {
          submit();
          return;
        }

        window.Swal.fire({
          icon: 'question',
          title: 'Keluar dari aplikasi?',
          text: 'Anda perlu memindai QR kembali untuk masuk.',
          showCancelButton: true,
          confirmButtonText: 'Ya, keluar',
          cancelButtonText: 'Batal',
          reverseButtons: true
        }).then(function (result) {
          if (result.isConfirmed) {
            submit();
          }
        });
      });
    });
  }

  function initConfirmForms() {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (form.dataset.confirmed === '1') {
          return;
        }

        if (typeof window.Swal === 'undefined') {
          form.dataset.confirmed = '1';
          return;
        }

        event.preventDefault();

        window.Swal.fire({
          icon: 'question',
          title: form.getAttribute('data-confirm-title') || 'Lanjutkan aksi ini?',
          text: form.getAttribute('data-confirm-text') || '',
          showCancelButton: true,
          confirmButtonText: form.getAttribute('data-confirm-button') || 'Ya, lanjutkan',
          cancelButtonText: 'Batal',
          reverseButtons: true
        }).then(function (result) {
          if (result.isConfirmed) {
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') {
              form.requestSubmit();
            } else {
              form.submit();
            }
          }
        });
      });
    });
  }

  function initPwa() {
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('/sw.js').catch(function () {
          // abaikan bila registrasi gagal (mis. HTTP non-localhost)
        });
      });
    }
  }

  function initInstallPrompt() {
    if (typeof window.Swal === 'undefined') {
      return;
    }

    var isStandalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
      || window.navigator.standalone === true;
    if (isStandalone) {
      return;
    }

    try {
      if (localStorage.getItem('kmm-a2hs-installed') === '1') {
        return;
      }
      var dismissedUntil = Number(localStorage.getItem('kmm-a2hs-dismissed-until') || '0');
      if (dismissedUntil > Date.now()) {
        return;
      }
    } catch (e) {
      // abaikan bila localStorage tidak tersedia
    }

    var flashEl = document.getElementById('flash-data');
    if (flashEl) {
      try {
        var flashes = JSON.parse(flashEl.textContent || '[]');
        if (Array.isArray(flashes) && flashes.length > 0) {
          return;
        }
      } catch (e) {
        // abaikan
      }
    }

    var markDismissed = function () {
      try {
        localStorage.setItem('kmm-a2hs-dismissed-until', String(Date.now() + 7 * 24 * 60 * 60 * 1000));
      } catch (e) {}
    };

    var promptShown = false;

    var showA2hsModal = function (deferredPrompt) {
      if (promptShown) {
        return;
      }
      promptShown = true;

      window.Swal.fire({
        icon: 'info',
        title: 'Tambahkan ke Layar Utama',
        text: 'Pasang aplikasi ini di layar utama perangkat Anda agar lebih mudah dan cepat dibuka.',
        showCancelButton: true,
        confirmButtonText: 'Tambahkan',
        cancelButtonText: 'Nanti',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed && deferredPrompt) {
          deferredPrompt.prompt();
          deferredPrompt.userChoice.then(function (choice) {
            if (choice && choice.outcome !== 'accepted') {
              markDismissed();
            }
          }).catch(function () {});
        } else {
          markDismissed();
        }
      });
    };

    window.addEventListener('appinstalled', function () {
      earlyInstallPrompt = null;
      try {
        localStorage.setItem('kmm-a2hs-installed', '1');
      } catch (e) {}
    });

    if (earlyInstallPrompt) {
      var captured = earlyInstallPrompt;
      earlyInstallPrompt = null;
      showA2hsModal(captured);
    }

    window.addEventListener('beforeinstallprompt', function (event) {
      event.preventDefault();
      showA2hsModal(event);
    });

    var ua = window.navigator.userAgent || '';
    var isIos = /iPhone|iPad|iPod/i.test(ua) && !window.MSStream;
    var isSafari = /Safari/i.test(ua) && !/CriOS|FxiOS|EdgiOS/i.test(ua);
    if (isIos && isSafari) {
      window.addEventListener('load', function () {
        if (promptShown) {
          return;
        }
        promptShown = true;
        window.Swal.fire({
          icon: 'info',
          title: 'Tambahkan ke Layar Utama',
          text: 'Ketuk tombol Bagikan (Share) di Safari, lalu pilih "Tambah ke Layar Utama".',
          showCancelButton: true,
          confirmButtonText: 'Mengerti',
          cancelButtonText: 'Nanti',
          reverseButtons: true
        }).then(function () {
          markDismissed();
        });
      });
    }
  }

  function initMotion() {
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var nf = typeof Intl !== 'undefined' ? new Intl.NumberFormat('id-ID') : null;

    function formatCount(val, prefix, suffix) {
      var num = nf ? nf.format(Math.round(val)) : String(Math.round(val));
      return (prefix || '') + num + (suffix || '');
    }

    var countEls = document.querySelectorAll('[data-count-up]');
    countEls.forEach(function (el) {
      var target = parseFloat(el.getAttribute('data-count-up') || '0');
      if (!isFinite(target)) {
        return;
      }
      var prefix = el.getAttribute('data-count-prefix') || '';
      var suffix = el.getAttribute('data-count-suffix') || '';

      if (reduced || target <= 0) {
        el.textContent = formatCount(target, prefix, suffix);
        return;
      }

      var start = null;
      var duration = 680;
      function step(ts) {
        if (start === null) start = ts;
        var p = Math.min(1, (ts - start) / duration);
        var eased = 1 - Math.pow(1 - p, 3);
        el.textContent = formatCount(target * eased, prefix, suffix);
        if (p < 1) {
          window.requestAnimationFrame(step);
        } else {
          el.textContent = formatCount(target, prefix, suffix);
        }
      }
      el.textContent = formatCount(0, prefix, suffix);
      window.requestAnimationFrame(step);
    });

    if (reduced) {
      return;
    }

    document.documentElement.classList.add('motion-ready');

    var staggers = document.querySelectorAll('[data-stagger]');
    staggers.forEach(function (container) {
      var children = container.children;
      for (var i = 0; i < children.length; i++) {
        children[i].style.setProperty('--stagger-delay', Math.min(i * 55, 440) + 'ms');
      }
    });
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(function () {
        staggers.forEach(function (container) {
          container.classList.add('is-entered');
        });
      });
    });

    var reveals = document.querySelectorAll('[data-reveal]');
    if (reveals.length > 0) {
      if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
          entries.forEach(function (entry) {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-revealed');
              io.unobserve(entry.target);
            }
          });
        }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });
        reveals.forEach(function (el) {
          io.observe(el);
        });
      } else {
        reveals.forEach(function (el) {
          el.classList.add('is-revealed');
        });
      }
    }

    document.querySelectorAll('.btn-magnetic').forEach(function (btn) {
      btn.addEventListener('pointermove', function (e) {
        if (e.pointerType && e.pointerType !== 'mouse') {
          return;
        }
        var rect = btn.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        var dx = ((e.clientX - rect.left) / rect.width - 0.5) * 10;
        var dy = ((e.clientY - rect.top) / rect.height - 0.5) * 8;
        btn.style.setProperty('--mag-x', dx.toFixed(2) + 'px');
        btn.style.setProperty('--mag-y', dy.toFixed(2) + 'px');
        btn.style.setProperty('--mag-scale', '1.02');
      });
      btn.addEventListener('pointerleave', function () {
        btn.style.setProperty('--mag-x', '0px');
        btn.style.setProperty('--mag-y', '0px');
        btn.style.setProperty('--mag-scale', '1');
      });
    });
  }

  function isSensitiveAction(action) {
    if (!action) return false;
    try {
      var path = new URL(action, window.location.origin).pathname;
      return /^\/tabungan\/pengajuan\/\d+\/(setujui|tolak)$/.test(path)
        || /^\/tabungan\/\d+\/(edit|hapus)$/.test(path)
        || /^\/kas\/\d+\/(edit|hapus)$/.test(path)
        || /^\/shodaqoh\/\d+\/(konfirmasi|tolak)$/.test(path)
        || /^\/akun\/\d+(\/(aktif|reset-pin|qr))?$/.test(path)
        || /^\/peserta\/(\d+\/qr|qr-massal)$/.test(path);
    } catch (e) {
      return false;
    }
  }

  function initSensitivePinConfirm() {
    var meta = document.querySelector('meta[name="pin-reverify-required"]');
    if (!meta || meta.getAttribute('content') !== '1' || typeof window.Swal === 'undefined') {
      return;
    }

    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (!form || form.tagName !== 'FORM') return;
      if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
      if (meta.getAttribute('content') !== '1') return;
      if (!isSensitiveAction(form.getAttribute('action'))) return;
      if (form.dataset.pinVerified === '1') return;

      event.preventDefault();
      event.stopImmediatePropagation();

      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';

      window.Swal.fire({
        icon: 'lock',
        title: 'Konfirmasi PIN',
        text: 'Masukkan PIN Anda untuk melanjutkan aksi sensitif ini.',
        input: 'password',
        inputAttributes: {
          maxlength: 6,
          inputmode: 'numeric',
          autocomplete: 'current-password',
          placeholder: 'PIN 6 digit'
        },
        showCancelButton: true,
        confirmButtonText: 'Verifikasi',
        cancelButtonText: 'Batal',
        reverseButtons: true,
        showLoaderOnConfirm: true,
        preConfirm: function (pin) {
          if (!/^\d{6}$/.test(String(pin || ''))) {
            window.Swal.showValidationMessage('PIN harus 6 digit angka.');
            return false;
          }
          var body = new URLSearchParams();
          body.set('pin', String(pin));
          body.set('_token', csrf || '');

          return fetch('/auth/verifikasi-pin', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
              'Accept': 'application/json'
            },
            body: body.toString()
          }).then(function (res) {
            return res.json().then(function (data) {
              if (!res.ok || data.status !== 'success') {
                throw new Error(data.message || 'Verifikasi PIN gagal.');
              }
              return data;
            });
          }).catch(function (err) {
            window.Swal.showValidationMessage(err.message || 'Verifikasi PIN gagal.');
          });
        },
        allowOutsideClick: function () { return !window.Swal.isLoading(); }
      }).then(function (result) {
        if (result.isConfirmed) {
          meta.setAttribute('content', '0');
          form.dataset.pinVerified = '1';
          if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
          } else {
            form.submit();
          }
        }
      });
    }, true);
  }

  document.addEventListener('DOMContentLoaded', function () {
    initTheme();
    initSidebar();
    initAccordion();
    initFlash();
    initSensitivePinConfirm();
    initLogoutForms();
    initConfirmForms();
    initPwa();
    initInstallPrompt();
    initMotion();
  });
})();
