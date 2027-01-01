<?php
// Copy to config.php in the private directory. Keep the real file out of Git.
return [
    'origins' => ['https://kingbain.github.io'],
    // OIDC is exclusive. Remove the oidc entry only for a legacy group-key server.
    'oidc' => [
        'client_id' => '_68b651998f3f4b093f51b7cc582f1b2156cac0d266',
        'redirect_uri' => 'https://ghosts.velo514.bainer.ca/index.php/callback',
    ],
    'key_hash' => '', // SHA-256 hex digest of the private group access key.
    'dsn' => 'mysql:host=localhost;dbname=YOUR_DATABASE;charset=utf8mb4',
    'db_user' => '',
    'db_password' => '',
];
