<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Env;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Models\WaTemplate;
use App\Services\ValidasiException;
use App\Services\WaTemplateDefaults;
use App\Services\WaTemplateService;

final class WaController extends BaseController
{
    public function template(Request $request): Response
    {
        $service = new WaTemplateService();
        $service->ensureDefaults();

        $templates = WaTemplate::all();
        $defaults = WaTemplateDefaults::all();
        $sampleFormatted = [];
        foreach ($defaults as $jenis => $def) {
            $sampleFormatted[$jenis] = [];
            foreach ($def['placeholders'] as $ph) {
                $sampleFormatted[$jenis][$ph] = WaTemplate::render($jenis, WaTemplateDefaults::sampleData(), '{' . $ph . '}');
            }
        }

        return $this->render($request, 'wa/template', [
            'pageTitle' => 'Template Pesan WhatsApp',
            'templates' => $templates,
            'defaults' => $defaults,
            'sampleFormatted' => $sampleFormatted,
        ]);
    }

    public function simpanTemplate(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $jenis = trim((string) $request->input('jenis', ''));

        try {
            (new WaTemplateService())->update($jenis, $request->post(), $principal, $request);
            Flash::success('Template pesan ' . $jenis . ' berhasil disimpan.');
        } catch (ValidasiException $e) {
            Flash::error($e->getMessage());
        }

        return Response::redirect('/wa/template');
    }

    public function resetTemplate(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $jenis = trim((string) $request->input('jenis', ''));

        try {
            (new WaTemplateService())->resetDefault($jenis, $principal, $request);
            Flash::success('Template ' . $jenis . ' dikembalikan ke bawaan.');
        } catch (ValidasiException $e) {
            Flash::error($e->getMessage());
        }

        return Response::redirect('/wa/template');
    }

    public function riwayat(Request $request): Response
    {
        $filter = [
            'status' => trim((string) $request->queryParam('status', '')),
            'tanggal_dari' => trim((string) $request->queryParam('tanggal_dari', '')),
            'tanggal_sampai' => trim((string) $request->queryParam('tanggal_sampai', '')),
        ];
        $page = max(1, (int) $request->queryParam('page', '1'));
        $hasil = WaOutbox::paginate($filter, $page, 20);

        return $this->render($request, 'wa/riwayat', [
            'pageTitle' => 'Riwayat Pengiriman WhatsApp',
            'filter' => $filter,
            'hasil' => $hasil,
        ]);
    }

    public function kirimUlang(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new WaTemplateService())->kirimUlang($id, $principal, $request);
            Flash::success('Pesan #' . $id . ' dijadwalkan ulang untuk dikirim.');
        } catch (ValidasiException $e) {
            Flash::error($e->getMessage());
        }

        return Response::redirect('/wa/riwayat');
    }

    public function pengaturan(Request $request): Response
    {
        $waAktif = Setting::get('wa_aktif', '0') === '1';
        $configError = Setting::get('wa_config_error');
        $provider = strtolower(trim((string) Env::get('WA_PROVIDER', 'log')));
        if ($provider === '') {
            $provider = 'log';
        }

        return $this->render($request, 'wa/pengaturan', [
            'pageTitle' => 'Pengaturan Notifikasi WhatsApp',
            'waAktif' => $waAktif,
            'configError' => $configError,
            'provider' => $provider,
            'apiUrlSet' => trim((string) Env::get('WA_API_URL', '')) !== '',
            'apiTokenSet' => trim((string) Env::get('WA_API_TOKEN', '')) !== '',
            'batchSize' => (int) Env::get('WA_BATCH', '10'),
            'jedaMin' => (int) Env::get('WA_JEDA_MIN', '3'),
            'jedaMax' => (int) Env::get('WA_JEDA_MAX', '6'),
        ]);
    }

    public function simpanPengaturan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $aktif = ((string) $request->input('wa_aktif', '0')) === '1';

        (new WaTemplateService())->simpanPengaturan($aktif, $principal, $request);
        Flash::success('Pengaturan notifikasi WhatsApp disimpan.');

        return Response::redirect('/wa/pengaturan');
    }
}
