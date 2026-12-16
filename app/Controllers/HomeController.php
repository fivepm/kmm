<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Auth;

final class HomeController extends BaseController
{
    public function index(Request $request): Response
    {
        if (!Auth::check()) {
            return Response::redirect('/login');
        }

        return Response::redirect(Auth::homePath());
    }
}
