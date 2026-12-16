<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelompok;
use App\Services\Access;
use App\Services\KelompokService;
use App\Services\Scope;
use App\Services\ValidasiException;

final class KelompokController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);

        return $this->render($request, 'kelompok/index', [
            'pageTitle' => 'Kelompok',
            'rows' => Kelompok::semua($scope->kelompokIds()),
            'bisaTulis' => Access::canPrincipal($principal, 'kelompok', 'C'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render($request, 'kelompok/form', [
            'pageTitle' => 'Tambah Kelompok',
            'mode' => 'create',
            'row' => ['nama' => '', 'kode' => '', 'aktif' => 1],
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new KelompokService())->buat($request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'kelompok/form', [
                'pageTitle' => 'Tambah Kelompok',
                'mode' => 'create',
                'row' => [
                    'nama' => (string) $request->input('nama', ''),
                    'kode' => (string) $request->input('kode', ''),
                    'aktif' => 1,
                ],
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Kelompok berhasil ditambahkan.');

        return Response::redirect('/kelompok');
    }

    public function edit(Request $request): Response
    {
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Kelompok::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        return $this->render($request, 'kelompok/form', [
            'pageTitle' => 'Ubah Kelompok',
            'mode' => 'edit',
            'row' => $row,
            'errors' => [],
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? Kelompok::findById($id) : null;

        if ($lama === null) {
            return $this->notFound($request);
        }

        try {
            (new KelompokService())->ubah($id, $request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            $row = array_merge($lama, $request->post());
            $row['aktif'] = (string) $request->input('aktif', '0') === '0' ? 0 : 1;

            return $this->render($request, 'kelompok/form', [
                'pageTitle' => 'Ubah Kelompok',
                'mode' => 'edit',
                'row' => $row,
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Data kelompok diperbarui.');

        return Response::redirect('/kelompok');
    }

    public function toggle(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $aktif = (string) $request->input('aktif', '0') === '1';

        try {
            (new KelompokService())->aturAktif($id, $aktif, $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/kelompok');
        }

        Flash::success($aktif ? 'Kelompok diaktifkan.' : 'Kelompok dinonaktifkan.');

        return Response::redirect('/kelompok');
    }
}
