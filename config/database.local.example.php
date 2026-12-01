<?php
declare(strict_types=1);

/**
 * Local Database Configuration Override Template
 *
 * Copy this file to `config/database.local.php` (ignored by Git) to set
 * machine- or host-specific credentials without modifying tracked source files.
 */

return [
    'host'    => '127.0.0.1',
    'port'    => '3306',
    'dbname'  => 'college_equipment_inventory',
    'user'    => 'cei_app_user',
    'pass'    => 'replace-with-strong-password',
    'charset' => 'utf8mb4',
];
