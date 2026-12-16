<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Access;

final class ProfilController extends BaseController
{
    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        return $this->render($request, 'profile/show', [
            'pageTitle' => 'Profil',
            'roleLabel' => Access::roleLabel((string) $principal['role']),
        ]);
    }
}
