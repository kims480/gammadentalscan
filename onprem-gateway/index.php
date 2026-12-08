<?php

/**
 * Gamma Dental Scan - clinic file server. Serves the "Clinic file server" storage of the website.
 * Put this file, FileGateway.php and config.php in the web folder of the clinic server. See README.md.
 */

$config = require __DIR__ . '/config.php';
$class = is_file(__DIR__ . '/FileGateway.php') ? __DIR__ . '/FileGateway.php' : __DIR__ . '/../app/Support/FileGateway.php';
require $class;

if (strlen((string) $config['secret']) < 32) {
    http_response_code(500);
    exit('Set a secret of at least 32 characters in config.php.');
}

$gateway = new App\Support\FileGateway($config['root'], $config['secret'], $config['origins']);
[$status, $headers, $body] = $gateway->handle(
    $_SERVER['REQUEST_METHOD'],
    $_GET,
    $_SERVER['HTTP_RANGE'] ?? null,
    $_SERVER['HTTP_ORIGIN'] ?? null
);

http_response_code($status);
foreach ($headers as $name => $value) {
    header($name . ': ' . $value);
}
if ($body instanceof Closure) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    $body();
} else {
    echo (string) $body;
}
