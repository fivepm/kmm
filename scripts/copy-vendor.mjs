import { copyFileSync, existsSync, mkdirSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';

const root = process.cwd();
const vendor = join(root, 'public', 'assets', 'vendor');
const fonts = join(root, 'public', 'assets', 'fonts');

function copy(from, to) {
  if (!existsSync(from)) {
    throw new Error(`File aset tidak ditemukan: ${from}`);
  }
  mkdirSync(dirname(to), { recursive: true });
  copyFileSync(from, to);
  console.log(`copied ${from} -> ${to}`);
}

const swalDist = join(root, 'node_modules', 'sweetalert2', 'dist');
copy(join(swalDist, 'sweetalert2.min.js'), join(vendor, 'sweetalert2', 'sweetalert2.min.js'));
copy(join(swalDist, 'sweetalert2.min.css'), join(vendor, 'sweetalert2', 'sweetalert2.min.css'));

const html5 = join(root, 'node_modules', 'html5-qrcode');
const html5Candidates = [
  join(html5, 'html5-qrcode.min.js'),
  join(html5, 'dist', 'html5-qrcode.min.js'),
];
const html5Source = html5Candidates.find((p) => existsSync(p));
if (!html5Source) {
  throw new Error('Bundel html5-qrcode tidak ditemukan di node_modules/html5-qrcode');
}
copy(html5Source, join(vendor, 'html5-qrcode', 'html5-qrcode.min.js'));

const cropper = join(root, 'node_modules', 'cropperjs', 'dist');
copy(join(cropper, 'cropper.min.js'), join(vendor, 'cropperjs', 'cropper.min.js'));
copy(join(cropper, 'cropper.min.css'), join(vendor, 'cropperjs', 'cropper.min.css'));

const fontFiles = [
  ['lexend', 'lexend-latin-400-normal.woff2'],
  ['lexend', 'lexend-latin-500-normal.woff2'],
  ['lexend', 'lexend-latin-600-normal.woff2'],
  ['lexend', 'lexend-latin-700-normal.woff2'],
  ['source-sans-3', 'source-sans-3-latin-400-normal.woff2'],
  ['source-sans-3', 'source-sans-3-latin-500-normal.woff2'],
  ['source-sans-3', 'source-sans-3-latin-600-normal.woff2'],
  ['source-sans-3', 'source-sans-3-latin-700-normal.woff2'],
];

for (const [pkg, file] of fontFiles) {
  const from = join(root, 'node_modules', '@fontsource', pkg, 'files', file);
  copy(from, join(fonts, file));
}

console.log('Selesai menyalin aset vendor.');
