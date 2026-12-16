<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\HomeController;
use App\Controllers\PesertaController;
use App\Controllers\PlaceholderController;
use App\Controllers\ProfilController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);

    $router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $router->post('/auth/qr', [AuthController::class, 'qr'], ['guest']);
    $router->post('/auth/pin', [AuthController::class, 'pin'], ['guest']);
    $router->get('/auth/pin', [AuthController::class, 'showPin'], ['guest']);
    $router->post('/auth/logout', [AuthController::class, 'logout'], ['auth'], ['allow_pembina_write' => true]);

    $router->get('/dashboard', [DashboardController::class, 'index'], ['auth:user']);
    $router->get('/beranda', [PesertaController::class, 'beranda'], ['auth:peserta']);

    // Halaman placeholder modul fase berikutnya, tetap dijaga middleware role.
    $router->get('/kelompok', [PlaceholderController::class, 'show'], ['auth:user', 'can:kelompok,R']);
    $router->get('/peserta', [PlaceholderController::class, 'show'], ['auth:user', 'can:peserta,R']);
    $router->get('/kategori-usia', [PlaceholderController::class, 'show'], ['auth:user', 'can:kategori_usia,R']);
    $router->get('/akun', [PlaceholderController::class, 'show'], ['auth:user', 'can:akun,R']);

    $router->get('/event/rutin', [PlaceholderController::class, 'show'], ['auth:user', 'can:event,R']);
    $router->get('/event/besar', [PlaceholderController::class, 'show'], ['auth:user', 'can:event,R']);
    $router->get('/presensi', [PlaceholderController::class, 'show'], ['auth:user', 'can:presensi,R']);
    $router->get('/izin', [PlaceholderController::class, 'show'], ['auth', 'can:izin,R']);
    $router->get('/event', [PlaceholderController::class, 'show'], ['auth:peserta', 'can:event,R']);

    $router->get('/notulensi', [PlaceholderController::class, 'show'], ['auth:user', 'can:notulensi,R']);

    $router->get('/kas', [PlaceholderController::class, 'show'], ['auth:user', 'can:kas_desa,R']);
    $router->get('/tabungan', [PlaceholderController::class, 'show'], ['auth', 'can:tabungan,R']);
    $router->get('/shodaqoh', [PlaceholderController::class, 'show'], ['auth', 'can:shodaqoh_kas,R']);

    $router->get('/pengaturan/situs', [PlaceholderController::class, 'show'], ['auth', 'can:pengaturan_situs,R']);
    $router->get('/pengaturan/qris', [PlaceholderController::class, 'show'], ['auth', 'can:pengaturan_situs,R']);
    $router->get('/wa/template', [PlaceholderController::class, 'show'], ['auth:user', 'can:wa,R']);
    $router->get('/wa/riwayat', [PlaceholderController::class, 'show'], ['auth:user', 'can:wa,R']);
    $router->get('/wa/pengaturan', [PlaceholderController::class, 'show'], ['auth:user', 'can:wa,R']);
    $router->get('/log', [PlaceholderController::class, 'show'], ['auth:user', 'can:log_aktivitas,R']);

    $router->get('/profil', [ProfilController::class, 'show'], ['auth']);
    $router->get('/passkey', [PlaceholderController::class, 'show'], ['auth']);
};
