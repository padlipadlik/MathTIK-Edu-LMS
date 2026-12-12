<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Base Model
 */
abstract class Model
{
    protected Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }
}
