<?php

declare(strict_types=1);

use Dusk\Installer\Infrastructure\BrowserSetupSession;
use Dusk\Installer\Infrastructure\HostingPreflight;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/fixture-requirements.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$missing = \Dusk\Platform\missingRequirements(
    PHP_VERSION_ID,
    get_loaded_extensions(),
    in_array('argon2id', password_algos(), true)
);
if (!in_array(PHP_SAPI, ['apache2handler', 'fpm-fcgi'], true) || $missing !== []) {
    http_response_code(503);
}

$site = dirname(__DIR__);
$request = Request::createFromGlobals();
if ($request->query->get('session') === '1') {
    try {
        $session = new BrowserSetupSession($site)->create($request);
        $session->set('fixture', 'active');
        echo '{"session":"active"}';
    } catch (RuntimeException) {
        http_response_code(403);
    }
    return;
}

$preflight = new HostingPreflight($site);
$failures = $preflight->failures($request, $site . '/var');

echo json_encode([
    'sapi' => PHP_SAPI,
    'missing' => $missing,
    'hostFailures' => $failures,
], JSON_THROW_ON_ERROR);
