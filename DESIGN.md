# DESIGN.md — Sistem Desain Aplikasi Manajemen KMM

Dokumen ini adalah acuan desain resmi untuk seluruh tampilan antarmuka aplikasi. Seluruh token warna, tipografi, komponen, dan motion mengacu pada konfigurasi di [tailwind.config.js](tailwind.config.js) dan [resources/css/app.css](resources/css/app.css).

---

## 1. Prinsip Desain

1. **Satu sistem, dua tema terukur**: Aplikasi mendukung tema terang **Daylight Navy** (`:root`) dan tema gelap **Midnight Navy** (`.dark`) melalui `darkMode: 'class'`. Tema awal mengikuti `prefers-color-scheme` dan pilihan pengguna disimpan di `localStorage` (`kmm-theme`) melalui skrip anti-kedipan di `<head>`.
2. **Hierarki kedalaman lewat lapisan permukaan**: Gunakan lapisan bertingkat (`background` → `surface` → `surface-hover`) dan border halus (`border`, `border-accent`), bukan bayangan hitam pekat atau efek *glassmorphism* berlebihan.
3. **Satu aksen utama**: Hanya satu warna aksen (`accent`) per tema untuk CTA utama, status aktif navigasi, *focus ring*, dan penanda penting. Jangan menambah warna aksen kedua.
4. **Keterbacaan & aksesibilitas**: Seluruh pasangan teks dan latar harus memenuhi kontras minimal **WCAG AA (≥ 4.5:1)** di kedua tema, dan target sentuh minimal **44×44 px** (`min-h-touch`, `min-w-touch`).
5. **Bebas dekorasi generik**: Tanpa gradien ungu/pink, tanpa *glow* neon, tanpa grid latar dekoratif, tanpa emoji di UI, dan tanpa `#000000` atau `#FFFFFF` murni di mode gelap.

---

## 2. Palet Tema & Token Warna

Gunakan **nama token Tailwind** sebagai acuan utama di view dan CSS. Nilai hex di bawah adalah referensi; sumber nilai asli berada di [tailwind.config.js](tailwind.config.js) dan [resources/css/app.css](resources/css/app.css).

| Token Tailwind | Variabel CSS | Peran | Daylight Navy (Terang) | Midnight Navy (Gelap) |
|---|---|---|---|---|
| `bg-background` | `--color-background` | Latar utama halaman & input di atas kartu | `#F5F7FB` | `#0C1B33` |
| `bg-surface` / `bg-card` | `--color-surface` | Permukaan kartu, sidebar, topbar, modal | `#FFFFFF` | `#16294A` |
| `bg-surface-hover` / `bg-muted` | `--color-surface-hover` | Hover permukaan, header tabel, callout netral | `#E6EDF8` | `#1D345C` |
| `text-foreground` | `--color-foreground` | Teks utama, heading, navigasi, header tabel | `#0C1B33` | `#EEF1F6` |
| `text-muted-foreground` | `--color-muted` | Teks sekunder, label form, placeholder, keterangan | `#5B6880` | `#8793A8` |
| `bg-accent` / `text-accent` | `--color-accent` | Aksen tunggal (CTA utama, item aktif, focus ring) | `#2A5DA8` | `#8FB4E3` |
| `bg-accent-hover` | `--color-accent-hover` | Kondisi hover tombol/navigasi berlatar aksen | `#214B8A` | `#A8C6EC` |
| `bg-accent-pressed` | `--color-accent-pressed` | Kondisi aktif/ditekan pada tombol aksen | `#1A3C70` | `#769ED2` |
| `text-on-accent` | `--color-on-accent` | Teks/ikon di atas latar `bg-accent` | `#FFFFFF` | `#0C1B33` |
| `bg-accent-soft` | `--color-accent-soft` | Latar lembut untuk ikon tile, badge info, bottom nav aktif | `rgba(42,93,168,0.12)` | `rgba(143,180,227,0.14)` |
| `border-border` | `--color-border` | Garis pemisah kartu, tabel, input, dan layout | `#DCE3EE` | `rgba(238,241,246,0.10)` |
| `border-border-accent` | `--color-border-accent` | Border penekanan lembut untuk hero, modal, dan area QR | `rgba(42,93,168,0.24)` | `rgba(143,180,227,0.22)` |
| `text-success` / `bg-success-soft` | `--color-success` / `--color-success-soft` | Status sukses / hadir | `#0F766E` / `12%` | `#6EE7B7` / `14%` |
| `text-warning` / `bg-warning-soft` | `--color-warning` / `--color-warning-soft` | Status peringatan / terlambat / menunggu | `#B45309` / `12%` | `#FCD34D` / `14%` |
| `text-danger` / `bg-danger-soft` | `--color-danger` / `--color-danger-soft` | Teks/pesan galat, alpa, ditolak | `#B91C1C` / `10%` | `#FCA5A5` / `14%` |
| `bg-danger-solid` | `--color-danger-solid` | Latar tombol bahaya (`.btn-danger`, teks `#EEF1F6`) | `#B91C1C` | `#9F3A3A` |

> **Catatan alias kompatibilitas:** Token lama (`primary`, `secondary`, `card`, `muted`, `on-primary`, `primary-soft`, `destructive`, `destructive-soft`) masih dipetakan ke variabel di atas di [tailwind.config.js](tailwind.config.js). Untuk komponen/halaman baru, utamakan nama token baru (`surface`, `surface-hover`, `accent`, `on-accent`, `accent-soft`, `danger`, `danger-solid`, `danger-soft`).

---

## 3. Aturan Pemakaian Warna

1. **Teks di atas aksen**: Gunakan `text-on-accent` (`#FFFFFF` di tema terang, `#0C1B33` di tema gelap). Jangan gunakan `text-white` pada tombol/badge aksen.
2. **Navigasi & header tabel**: Item `.sidebar-link`, `.sidebar-sublink`, `.bottom-nav-link`, dan `<thead>` wajib menggunakan `text-foreground` agar kontras tetap tinggi di kedua tema.
3. **Teks redup**: Gunakan `text-muted-foreground` hanya untuk label form, placeholder, keterangan sekunder, subjudul, dan timestamp.
4. **Kanvas QR / QRIS**: Panel QR peserta dan gambar QRIS di dalam aplikasi wajib memakai class `.qr-canvas` (latar terang tetap `#F5F7FB`, teks `#0C1B33`, keterangan `.qr-canvas-muted`) agar selalu terbaca kamera di kedua tema.
5. **Meta browser**: Layout bersama ([app_sidebar.php](app/Views/layouts/app_sidebar.php), [app_bottom_nav.php](app/Views/layouts/app_bottom_nav.php), [auth.php](app/Views/layouts/auth.php), [error.php](app/Views/errors/error.php)) wajib menyertakan `<meta name="color-scheme" content="light dark">` dan `<meta name="theme-color" ...>` yang diperbarui dinamis oleh skrip `<head>` dan `initTheme()` di [app.js](public/assets/js/app.js).
6. **Cetak & PDF**: Output PDF (`NotulensiPdfService`, [notulensi/pdf.php](app/Views/notulensi/pdf.php)) dan halaman cetak kartu QR ([akun/qr.php](app/Views/akun/qr.php), [peserta/qr.php](app/Views/peserta/qr.php)) tetap memakai tampilan terang.

---

## 4. Tipografi

Font dimuat secara lokal dari `public/assets/fonts/` (tanpa CDN):
- **Heading (`font-heading`)**: `Lexend`, `system-ui`, `sans-serif` (bobot 400–700) untuk `h1`–`h6`, angka statistik, dan `.pin-input`.
- **Body (`font-body`)**: `"Source Sans 3"`, `system-ui`, `sans-serif` (bobot 400–700), ukuran dasar `16px` pada `<html>`.
- **Hierarki halaman**: Setiap halaman memiliki satu `<h1>` di header layout; judul seksi dalam konten dimulai dari `<h2>` / `<h3>`. Gunakan `.eyebrow` (`text-sm font-semibold text-accent`) secara hemat tanpa kapsul/titik dekoratif.

---

## 5. Pola Komponen

Seluruh komponen didefinisikan di `@layer components` pada [resources/css/app.css](resources/css/app.css):

- **Tombol**:
  - `.btn` (dasar: `min-h-touch`, `rounded-lg`, `px-4 py-2`, `font-semibold`).
  - `.btn-primary` (`bg-accent text-on-accent hover:bg-accent-hover active:bg-accent-pressed`).
  - `.btn-secondary` (`border border-border bg-surface text-foreground hover:bg-surface-hover`).
  - `.btn-danger` (`bg-danger-solid text-[#EEF1F6] hover:opacity-90`).
  - `.btn-ghost` (`text-foreground hover:bg-surface-hover`).
- **Kartu & Callout**:
  - `.card` (`rounded-xl border border-border bg-surface p-5`). Untuk membungkus tabel penuh gunakan `card overflow-hidden p-0`.
  - `.card-interactive` (`card hover:border-border-accent hover:bg-surface-hover`).
  - `.brand-surface` + `.brand-chip`: panel hero/identitas di atas `bg-surface` dengan `border-border-accent` (tanpa gradien atau latar aksen penuh).
  - `.callout`, `.callout-warning`, `.callout-danger`: kotak informasi/peringatan/galat dengan border dan latar lembut.
- **Tabel**:
  - Bungkus dengan `<div class="card overflow-hidden p-0"><div class="overflow-x-auto"><table class="min-w-full divide-y divide-border text-sm">`.
  - `<thead class="bg-muted text-left text-xs font-semibold text-foreground">` dan `<tbody class="divide-y divide-border">`.
- **Form**:
  - `.label` (`mb-1 block text-sm font-semibold text-muted-foreground`).
  - `.input` (`min-h-touch w-full rounded-lg border border-border bg-background px-3 py-2 text-base text-foreground placeholder:text-muted-foreground focus:border-accent focus:ring-2 focus:ring-accent`).
  - `.pin-input`: input PIN 6 digit dengan `font-heading text-3xl tracking-[0.4em]`.
- **Badge**:
  - `.badge` (netral), `.badge-info` (`bg-accent-soft text-accent`), `.badge-success` (`bg-success-soft text-success`), `.badge-warning` (`bg-warning-soft text-warning`), `.badge-danger` (`bg-danger-soft text-danger`).
- **SweetAlert2**:
  - Diatur terpusat di [resources/css/app.css](resources/css/app.css) melalui `.swal2-popup`, `.swal2-title`, `.swal2-html-container`, `.swal2-input`, `.swal2-confirm`, `.swal2-cancel`, `.swal2-deny`, `.swal2-validation-message`, dan `.swal2-icon.*` memakai CSS variable tema. Dilarang memakai `alert()`, `confirm()`, atau `prompt()` bawaan browser.
- **Cropper.js**:
  - Widget `[data-crop-widget]` memakai rasio terkunci `3:4` ([crop.js](public/assets/js/crop.js)). Backdrop `.cropper-modal` memakai `--color-cropper-backdrop` (`0.72` opacity) dan garis/titik seleksi (`.cropper-view-box`, `.cropper-line`, `.cropper-point`) memakai `--color-accent`.
- **Area Kamera QR (`html5-qrcode`)**:
  - Wadah `.qr-reader-shell` (`border-dashed border-border-accent bg-background`) membungkus `#qr-reader` dan `.qr-idle`. Kontrol bawaan library (`#qr-reader select`, `input[type='file']`, `button`, `#qr-reader__status_span`) di-override di [resources/css/app.css](resources/css/app.css) agar terbaca di kedua tema. Status scan di [presensi-scan.js](public/assets/js/presensi-scan.js) memakai `text-success` dan `text-danger`.

---

## 6. Aturan Motion

Didefinisikan di [tailwind.config.js](tailwind.config.js), [resources/css/app.css](resources/css/app.css), dan `initMotion()` di [app.js](public/assets/js/app.js):
- Gunakan kurva `--ease-out-expo` (`cubic-bezier(0.16, 1, 0.3, 1)`) dan properti GPU-friendly (`transform`, `opacity`).
- Gunakan `data-stagger` (anak elemen masuk bertahap) dan `data-reveal` (muncul saat terlihat) secara terukur; popup SweetAlert2 memakai animasi `scale-in` hanya pada `.swal2-popup.swal2-show`.
- Hormati preferensi aksesibilitas: blok `@media (prefers-reduced-motion: reduce)` menonaktifkan durasi animasi/transisi secara global.

---

## 7. Larangan

- Jangan melakukan *hardcode* warna hex atau kelas warna bawaan Tailwind (`bg-white`, `text-white`, `text-slate-*`, `text-red-*`, `text-emerald-*`, `text-amber-*`, `text-rose-*`, `bg-black/*`) di view maupun JS non-cetak.
- Jangan menambah library CSS/JS eksternal atau font dari CDN.
- Jangan mengubah `id`, `name`, `data-*`, class kait JS, `csrf_field()`, atau `e()` saat menata tampilan.
- Jangan membungkus konten dalam kotak berlapis-lapis tanpa hierarki yang jelas.

---

## 8. Checklist untuk Halaman Baru

- [ ] Seluruh warna memakai token semantik Tailwind (`bg-background`, `bg-surface`, `bg-surface-hover`, `text-foreground`, `text-muted-foreground`, `accent`, `on-accent`, `border`, `success`/`warning`/`danger`).
- [ ] Diuji di mode terang (**Daylight Navy**) dan mode gelap (**Midnight Navy**) dengan kontras teks minimal WCAG AA (≥ 4.5:1).
- [ ] Semua tombol, link navigasi, dan input memenuhi target sentuh minimal `min-h-touch` (`44px`).
- [ ] Semua tabel memakai `<thead class="bg-muted ... text-foreground">` di dalam `card overflow-hidden p-0`.
- [ ] Semua notifikasi/konfirmasi aksi memakai SweetAlert2 (`Swal.fire`) atau `data-confirm`.
- [ ] Jika ada QR/QRIS, gunakan `.qr-canvas`; jika ada upload foto 3:4, gunakan `[data-crop-widget]`; jika ada kamera QR, gunakan `.qr-reader-shell` + `#qr-reader`.
- [ ] Jika ada perubahan pada token, komponen, atau aturan visual, perbarui `DESIGN.md` dan jalankan `npm run build:css`.
