<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new App(dirname(__DIR__));
$app->handle(Request::fromGlobals())->send();
