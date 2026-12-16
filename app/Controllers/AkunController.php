<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelompok;
use App\Models\User;
use App\Services\Access;
use App\Services\AkunService;
use App\Services\ValidasiException;

final class AkunController extends BaseController
{
    public function index(Request $request): Response
    {
        $cari = trim((string) $request->queryParam('q', ''));
        $role = trim((string) $request->queryParam('role', ''));

        return $this->render($request, 'akun/index', [
            'pageTitle' => 'Akun',
            'rows' => User::daftar($cari, $role !== '' ? $role : null),
            'filter' => ['q' => $cari, 'role' => $role],
            'roleOpsi' => $this->roleOpsi(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render($request, 'akun/form', [
            'pageTitle' => 'Tambah Akun',
            'mode' => 'create',
            'row' => ['nama' => '', 'role' => '', 'kelompok_id' => '', 'aktif' => 1],
            'errors' => [],
            'roleOpsi' => $this->roleOpsi(),
            'kelompokOpsi' => Kelompok::opsi(),
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            $hasil = (new AkunService())->buat($request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'akun/form', [
                'pageTitle' => 'Tambah Akun',
                'mode' => 'create',
                'row' => array_merge($request->post(), ['aktif' => 1]),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
                'roleOpsi' => $this->roleOpsi(),
                'kelompokOpsi' => Kelompok::opsi(),
            ]);
        }

        Flash::success('Akun berhasil dibuat. Serahkan QR kepada pengguna.');

        return $this->render($request, 'akun/qr', [
            'pageTitle' => 'QR Akun Baru',
            'kartu' => [[
                'nama' => $hasil['nama'],
                'keterangan' => Access::roleLabel((string) $request->input('role', '')),
                'token' => $hasil['token'],
            ]],
            'judul' => 'QR Akun Baru',
            'pesan' => 'Cetak atau simpan QR ini sekarang. Pengguna membuat PIN sendiri saat login pertama. PIN tidak pernah dibuat atau disimpan oleh pengurus.',
        ]);
    }

    public function edit(Request $request): Response
    {
        $akun = $this->cari($request);
        if ($akun === null) {
            return $this->notFound($request);
        }

        return $this->render($request, 'akun/form', [
            'pageTitle' => 'Ubah Akun',
            'mode' => 'edit',
            'row' => $akun,
            'errors' => [],
            'roleOpsi' => $this->roleOpsi(),
            'kelompokOpsi' => Kelompok::opsi(),
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $akun = $this->cari($request);

        if ($akun === null) {
            return $this->notFound($request);
        }

        $id = (int) $akun['id'];

        try {
            (new AkunService())->ubah($id, $request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            $row = array_merge($akun, $request->post());
            $row['aktif'] = (string) $request->input('aktif', '0') === '0' ? 0 : 1;
            $row['password'] = null;

            return $this->render($request, 'akun/form', [
                'pageTitle' => 'Ubah Akun',
                'mode' => 'edit',
                'row' => $row,
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
                'roleOpsi' => $this->roleOpsi(),
                'kelompokOpsi' => Kelompok::opsi(),
            ]);
        }

        Flash::success('Data akun diperbarui.');

        return Response::redirect('/akun');
    }

    public function toggle(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $aktif = (string) $request->input('aktif', '0') === '1';

        try {
            (new AkunService())->aturAktif($id, $aktif, $principal, $request);
            Flash::success($aktif ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/akun');
    }

    public function resetPin(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new AkunService())->resetPin($id, $principal, $request);
            Flash::success('PIN direset. Pengguna akan membuat PIN baru saat login dengan QR.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/akun');
    }

    public function regenerasiQr(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $hasil = (new AkunService())->regenerasiQr($id, $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/akun');
        }

        $akun = User::findById($id);

        return $this->render($request, 'akun/qr', [
            'pageTitle' => 'QR Akun',
            'kartu' => [[
                'nama' => $hasil['nama'],
                'keterangan' => Access::roleLabel((string) ($akun['role'] ?? '')),
                'token' => $hasil['token'],
            ]],
            'judul' => 'QR Akun Baru',
            'pesan' => 'QR lama sudah tidak berlaku. Cetak atau simpan QR ini sekarang; QR tidak dapat ditampilkan lagi.',
        ]);
    }

    /** @return array<string, mixed>|null */
    private function cari(Request $request): ?array
    {
        $id = $this->intParam($request, 'id');
        $akun = $id > 0 ? User::findById($id) : null;

        if ($akun === null || (string) $akun['role'] === 'peserta') {
            return null;
        }

        unset($akun['pin_hash'], $akun['qr_token_hash']);

        return $akun;
    }

    /** @return array<string, string> */
    private function roleOpsi(): array
    {
        $hasil = [];
        foreach (AkunService::ROLES as $role) {
            $hasil[$role] = Access::roleLabel($role);
        }

        return $hasil;
    }
}
