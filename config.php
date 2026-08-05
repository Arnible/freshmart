<?php
/**
 * Supermarket POS — backend configuration.
 * Edit the database credentials to match your MySQL/MariaDB server.
 * Default values work with a stock XAMPP install (user "root", no password).
 */
$base = [
    'db' => [
        // Local XAMPP values (working). When you deploy to a host, replace
        // name/user/pass with the values from cPanel → MySQL Databases.
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'supermarket_pos',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    // Long random production secret. Change this before going live.
    'jwt_secret'       => 'd76bc2f2d5c6ab2b6c4b81adaa06b1da9e48d381292f95d2657d28996f371650',
    'jwt_expiry_hours' => 8,
    // Secret token required by install.php / seed.php to (re)build the database.
    'install_token'    => 'supermarket-setup-cbbf64f3eb81',
];

$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    $override = require $localConfig;
    if (!is_array($override)) {
        throw new RuntimeException('api/config.local.php must return an array');
    }
    return array_replace_recursive($base, $override);
}

return $base;
