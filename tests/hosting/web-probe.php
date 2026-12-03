<?php

declare(strict_types=1);

require dirname(__DIR__) . '/fixture-requirements.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$missing = \Dusk\Platform\missingRequirements(
    PHP_VERSION_ID,
    get_loaded_extensions(),
    in_array('argon2id', password_algos(), true)
);
if (PHP_SAPI !== 'apache2handler' || $missing !== []) {
    http_response_code(503);
}

echo json_encode(['sapi' => PHP_SAPI, 'missing' => $missing], JSON_THROW_ON_ERROR);
