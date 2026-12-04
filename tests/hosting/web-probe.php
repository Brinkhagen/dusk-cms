<?php

declare(strict_types=1);

use Dusk\Installer\Infrastructure\BrowserSetupSession;
use Dusk\Installer\Infrastructure\HostingPreflight;
use Dusk\Shared\Infrastructure\Platform\RuntimeRequirements;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$missing = RuntimeRequirements::current();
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
