<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Delegasi route /install ke standalone wizard install/index.php
 */
class InstallController extends Controller
{
    public function index(): void
    {
        require base_path('install/index.php');
        exit;
    }

    public function run(): void
    {
        require base_path('install/index.php');
        exit;
    }
}
