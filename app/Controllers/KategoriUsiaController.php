<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\KategoriUsia;
use App\Services\Access;
use App\Services\KategoriUsiaService;
use App\Services\ValidasiException;

final class KategoriUsiaController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $service = new KategoriUsiaService();

        return $this->render($request, 'kategori_usia/index', [
            'pageTitle' => 'Kategori Usia',
            'rows' => KategoriUsia::semua(),
            'celah' => $service->celah(),
            'bisaTulis' => Access::canPrincipal($principal, 'kategori_usia', 'C'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render($request, 'kategori_usia/form', [
            'pageTitle' => 'Tambah Kategori Usia',
            'mode' => 'create',
            'row' => ['nama' => '', 'usia_min' => '', 'usia_max' => '', 'urutan' => 0, 'aktif' => 1],
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new KategoriUsiaService())->buat($request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'kategori_usia/form', [
                'pageTitle' => 'Tambah Kategori Usia',
                'mode' => 'create',
                'row' => array_merge($request->post(), ['aktif' => 1]),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Kategori usia berhasil ditambahkan.');

        return Response::redirect('/kategori-usia');
    }

    public function edit(Request $request): Response
    {
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? KategoriUsia::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        return $this->render($request, 'kategori_usia/form', [
            'pageTitle' => 'Ubah Kategori Usia',
            'mode' => 'edit',
            'row' => $row,
            'errors' => [],
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? KategoriUsia::findById($id) : null;

        if ($lama === null) {
            return $this->notFound($request);
        }

        try {
            (new KategoriUsiaService())->ubah($id, $request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            $row = array_merge($lama, $request->post());
            $row['aktif'] = (string) $request->input('aktif', '0') === '0' ? 0 : 1;

            return $this->render($request, 'kategori_usia/form', [
                'pageTitle' => 'Ubah Kategori Usia',
                'mode' => 'edit',
                'row' => $row,
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Kategori usia diperbarui.');

        return Response::redirect('/kategori-usia');
    }

    public function toggle(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $aktif = (string) $request->input('aktif', '0') === '1';

        try {
            (new KategoriUsiaService())->aturAktif($id, $aktif, $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/kategori-usia');
        }

        Flash::success($aktif ? 'Kategori diaktifkan.' : 'Kategori dinonaktifkan.');

        return Response::redirect('/kategori-usia');
    }
}
