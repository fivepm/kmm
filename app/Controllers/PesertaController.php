<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\FotoRequest;
use App\Models\KategoriUsia;
use App\Models\Kelompok;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Services\Access;
use App\Services\AccessDeniedException;
use App\Services\PesertaService;
use App\Services\Scope;
use App\Services\ValidasiException;

/**
 * Modul data peserta (bukan beranda peserta; lihat BerandaController).
 */
final class PesertaController extends BaseController
{
    private const PER_HALAMAN = 20;

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);

        $filter = [
            'q' => trim((string) $request->queryParam('q', '')),
            'kategori' => trim((string) $request->queryParam('kategori', '')),
            'kelompok' => $request->queryParam('kelompok'),
            'status' => (string) $request->queryParam('status', 'semua'),
        ];

        $halaman = max(1, (int) $request->queryParam('halaman', 1));
        $hasil = Peserta::daftar($filter, $scope->kelompokIds(), $halaman, self::PER_HALAMAN);

        return $this->render($request, 'peserta/index', [
            'pageTitle' => 'Muda-Mudi',
            'rows' => $hasil['rows'],
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'perHalaman' => self::PER_HALAMAN,
            'totalHalaman' => max(1, (int) ceil($hasil['total'] / self::PER_HALAMAN)),
            'filter' => $filter,
            'kategoriOpsi' => KategoriUsia::aktif(),
            'kelompokOpsi' => $scope->isDesa() ? Kelompok::opsi() : [],
            'bisaTulis' => Access::canPrincipal($principal, 'peserta', 'C'),
            'bisaFoto' => Access::canPrincipal($principal, 'foto_peserta', 'U'),
            'jumlahMenungguFoto' => count(FotoRequest::daftarMenunggu($scope->kelompokIds())),
        ]);
    }

    public function create(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        return $this->render($request, 'peserta/form', [
            'pageTitle' => 'Tambah Muda-Mudi',
            'mode' => 'create',
            'row' => $this->kosong(),
            'errors' => [],
            'kelompokOpsi' => $this->opsiKelompok($principal),
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            $hasil = (new PesertaService())->buat($request->post(), $request->file('foto'), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'peserta/form', [
                'pageTitle' => 'Tambah Muda-Mudi',
                'mode' => 'create',
                'row' => $request->post(),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
                'kelompokOpsi' => $this->opsiKelompok($principal),
            ]);
        } catch (AccessDeniedException) {
            return $this->deny($request);
        }

        $peserta = Peserta::findById($hasil['id']);

        Flash::success('Peserta berhasil ditambahkan. Cetak atau simpan QR berikut sekarang.');

        return $this->render($request, 'peserta/qr', [
            'pageTitle' => 'QR Muda-Mudi Baru',
            'kartu' => [[
                'nama' => (string) ($peserta['nama'] ?? ''),
                'kelompok_nama' => (string) ($peserta['kelompok_nama'] ?? ''),
                'token' => $hasil['token'],
            ]],
            'judul' => 'QR Peserta Baru',
            'pesan' => 'QR ini hanya ditampilkan sekali. Cetak atau simpan sekarang; bila hilang, lakukan regenerasi QR.',
        ]);
    }

    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Peserta::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        if (!Scope::for($principal)->allowsKelompok((int) $row['kelompok_id'])) {
            return $this->deny($request);
        }

        return $this->render($request, 'peserta/show', [
            'pageTitle' => 'Detail Muda-Mudi',
            'row' => $row,
            'bisaUbah' => Access::canPrincipal($principal, 'peserta', 'U'),
            'bisaQr' => Access::canPrincipal($principal, 'peserta', 'U'),
            'permohonan' => FotoRequest::menungguPeserta($id),
            'rekapPresensi' => Presensi::rekapPeserta($id),
        ]);
    }

    public function edit(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Peserta::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        if (!Scope::for($principal)->allowsKelompok((int) $row['kelompok_id'])) {
            return $this->deny($request);
        }

        return $this->render($request, 'peserta/form', [
            'pageTitle' => 'Ubah Muda-Mudi',
            'mode' => 'edit',
            'row' => $row,
            'errors' => [],
            'kelompokOpsi' => $this->opsiKelompok($principal),
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? Peserta::findById($id) : null;

        if ($lama === null) {
            return $this->notFound($request);
        }

        if (!Scope::for($principal)->allowsKelompok((int) $lama['kelompok_id'])) {
            return $this->deny($request);
        }

        try {
            (new PesertaService())->ubah($id, $request->post(), $request->file('foto'), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'peserta/form', [
                'pageTitle' => 'Ubah Muda-Mudi',
                'mode' => 'edit',
                'row' => array_merge($lama, $request->post()),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
                'kelompokOpsi' => $this->opsiKelompok($principal),
            ]);
        } catch (AccessDeniedException) {
            return $this->deny($request);
        }

        Flash::success('Data peserta diperbarui.');

        return Response::redirect('/peserta/' . $id);
    }

    public function toggle(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $aktif = (string) $request->input('aktif', '0') === '1';

        try {
            (new PesertaService())->aturAktif($id, $aktif, $principal, $request);
            Flash::success($aktif ? 'Peserta diaktifkan.' : 'Peserta dinonaktifkan.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        } catch (AccessDeniedException) {
            return $this->deny($request);
        }

        return Response::redirect('/peserta');
    }

    public function qr(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Peserta::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        if (!Scope::for($principal)->allowsKelompok((int) $row['kelompok_id'])) {
            return $this->deny($request);
        }

        return $this->render($request, 'peserta/qr-aksi', [
            'pageTitle' => 'QR Muda-Mudi',
            'row' => $row,
            'bisaRegenerasi' => Access::canPrincipal($principal, 'peserta', 'U'),
        ]);
    }

    public function regenerasi(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $kartu = (new PesertaService())->regenerasiQr($id, $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/peserta');
        } catch (AccessDeniedException) {
            return $this->deny($request);
        }

        return $this->render($request, 'peserta/qr', [
            'pageTitle' => 'QR Muda-Mudi',
            'kartu' => [$kartu],
            'judul' => 'QR Baru Dibuat',
            'pesan' => 'QR lama sudah tidak berlaku. Cetak atau simpan QR ini sekarang; QR tidak dapat ditampilkan lagi.',
        ]);
    }

    public function regenerasiMassal(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        $kartu = (new PesertaService())->regenerasiMassal($principal, $request);

        if ($kartu === []) {
            Flash::warning('Tidak ada peserta aktif dalam cakupan Anda.');

            return Response::redirect('/peserta');
        }

        return $this->render($request, 'peserta/qr', [
            'pageTitle' => 'Cetak QR Massal',
            'kartu' => $kartu,
            'judul' => 'QR Massal Baru',
            'pesan' => 'Semua QR lama sudah tidak berlaku. Cetak dan bagikan QR baru berikut sekarang.',
        ]);
    }

    /** @return array<string, mixed> */
    private function kosong(): array
    {
        return [
            'kelompok_id' => '',
            'nama' => '',
            'tempat_lahir' => '',
            'tanggal_lahir' => '',
            'jenis_kelamin' => '',
            'domisili' => '',
            'no_wa' => '',
            'nama_ayah' => '',
            'no_wa_ayah' => '',
            'nama_ibu' => '',
            'no_wa_ibu' => '',
        ];
    }

    /**
     * @param array<string, mixed> $principal
     * @return array<int, array{id: int, nama: string}>
     */
    private function opsiKelompok(array $principal): array
    {
        $scope = Scope::for($principal);

        return array_values(array_filter(
            Kelompok::opsi(),
            static fn (array $kelompok): bool => $scope->allowsKelompok($kelompok['id'])
        ));
    }
}
