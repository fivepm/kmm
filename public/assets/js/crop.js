(function () {
  'use strict';

  var MAKS_BYTE = 2 * 1024 * 1024;
  var MIN_LEBAR = 300;
  var MIN_TINGGI = 400;
  var LEBAR_HASIL = 600;
  var TINGGI_HASIL = 800;

  function swalError(pesan) {
    if (typeof window.Swal !== 'undefined') {
      window.Swal.fire({ icon: 'error', title: 'Foto tidak valid', text: pesan, confirmButtonText: 'OK' });
    }
  }

  function initWidget(widget) {
    var input = widget.querySelector('[data-crop-input]');
    var area = widget.querySelector('[data-crop-area]');
    var image = widget.querySelector('[data-crop-image]');
    var reset = widget.querySelector('[data-crop-reset]');
    var form = widget.closest('form');

    if (!input || !area || !image || !form || typeof window.Cropper === 'undefined') {
      return;
    }

    var cropper = null;
    var objectUrl = null;

    function bersihkan() {
      if (cropper) {
        cropper.destroy();
        cropper = null;
      }
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
      }
      image.removeAttribute('src');
      area.classList.add('hidden');
      form.dataset.cropSelesai = '';
    }

    input.addEventListener('change', function () {
      bersihkan();

      var file = input.files && input.files[0] ? input.files[0] : null;
      if (!file) {
        return;
      }

      if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
        swalError('Format gambar harus JPG, PNG, atau WebP.');
        input.value = '';
        return;
      }

      if (file.size > MAKS_BYTE) {
        swalError('Ukuran gambar maksimal 2 MB.');
        input.value = '';
        return;
      }

      objectUrl = URL.createObjectURL(file);
      image.onload = function () {
        if (image.naturalWidth < MIN_LEBAR || image.naturalHeight < MIN_TINGGI) {
          swalError('Gambar sumber minimal ' + MIN_LEBAR + 'x' + MIN_TINGGI + ' px. Pilih foto yang lebih besar.');
          input.value = '';
          bersihkan();
          return;
        }

        area.classList.remove('hidden');
        cropper = new window.Cropper(image, {
          aspectRatio: 3 / 4,
          viewMode: 1,
          dragMode: 'move',
          autoCropArea: 1,
          background: false,
          responsive: true,
          guides: true,
          cropBoxMovable: false,
          cropBoxResizable: false
        });
      };
      image.src = objectUrl;
    });

    if (reset) {
      reset.addEventListener('click', function () {
        input.value = '';
        bersihkan();
        input.focus();
      });
    }

    form.addEventListener('submit', function (event) {
      if (!cropper || !input.files || !input.files.length) {
        if (input.required && (!input.files || !input.files.length)) {
          event.preventDefault();
          swalError('Pilih dan atur foto terlebih dahulu.');
        }
        return;
      }

      if (form.dataset.cropSelesai === '1') {
        return;
      }

      event.preventDefault();

      cropper.getCroppedCanvas({
        width: LEBAR_HASIL,
        height: TINGGI_HASIL,
        imageSmoothingQuality: 'high'
      }).toBlob(function (blob) {
        if (!blob) {
          swalError('Foto gagal diproses. Coba pilih ulang.');
          return;
        }

        try {
          var hasil = new File([blob], 'foto-peserta.jpg', { type: 'image/jpeg' });
          var transfer = new DataTransfer();
          transfer.items.add(hasil);
          input.files = transfer.files;
          form.dataset.cropSelesai = '1';
          if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
          } else {
            form.submit();
          }
        } catch (error) {
          swalError('Peramban tidak mendukung pemrosesan foto. Coba peramban lain.');
        }
      }, 'image/jpeg', 0.85);
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-crop-widget]').forEach(initWidget);
  });
})();
