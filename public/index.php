<?php

declare(strict_types=1);

/**
 * Front Controller - MathTIK Edu LMS
 */

require_once dirname(__DIR__) . '/app/Helpers/functions.php';
require_once dirname(__DIR__) . '/app/Core/App.php';

use App\Core\App;

App::registerAutoloader();

if ((bool) app_config('debug', false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

$router = App::boot();

$routesFile = dirname(__DIR__) . '/routes/web.php';
if (file_exists($routesFile)) {
    require $routesFile;
}

$router->dispatch();
