(function () {
  'use strict';

  function initTheme() {
    var toggles = document.querySelectorAll('[data-theme-toggle]');
    toggles.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var isDark = document.documentElement.classList.toggle('dark');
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

    window.addEventListener('appinstalled', function () {
      try {
        localStorage.setItem('kmm-a2hs-installed', '1');
      } catch (e) {}
    });

    window.addEventListener('beforeinstallprompt', function (event) {
      event.preventDefault();
      if (promptShown) {
        return;
      }
      promptShown = true;
      var deferredPrompt = event;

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

  document.addEventListener('DOMContentLoaded', function () {
    initTheme();
    initSidebar();
    initAccordion();
    initFlash();
    initLogoutForms();
    initConfirmForms();
    initPwa();
    initInstallPrompt();
  });
})();
