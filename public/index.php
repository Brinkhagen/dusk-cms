<?php

declare(strict_types=1);

use Dusk\Kernel\Kernel;
use Symfony\Component\HttpFoundation\Request;

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
header_remove('X-Powered-By');

$defaultContentPolicy = "default-src 'none'; frame-ancestors 'none'; base-uri 'none'";
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

try {
    require dirname(__DIR__) . '/vendor/autoload.php';

    $environment = getenv('APP_ENV', true);
    $kernel = new Kernel($environment === false ? 'prod' : $environment);
    $request = Request::createFromGlobals();
    $response = $kernel->handle($request);
} catch (Throwable $failure) {
    // Bootstrap failures may occur before Symfony's error handler is available.
    error_log('DUSK request bootstrap failed (' . $failure::class . ').');
    http_response_code(500);
    header('Content-Security-Policy: ' . $defaultContentPolicy);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        echo 'Internal Server Error';
    }

    return;
}

if (!$response->headers->has('Content-Security-Policy')) {
    $response->headers->set('Content-Security-Policy', $defaultContentPolicy);
}
$response->send();
try {
    $kernel->terminate($request, $response);
} catch (Throwable) {
    error_log('DUSK request termination failed.');
}
