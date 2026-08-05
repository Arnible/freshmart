<?php
// Local database and secret overrides.
// Copy this file to api/config.local.php and edit values for your environment.

return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'supermarket_pos',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'jwt_secret'    => 'your-local-jwt-secret',
    'install_token' => 'your-local-install-token',
];
