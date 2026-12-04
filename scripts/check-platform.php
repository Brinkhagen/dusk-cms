<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/../src/Shared/Infrastructure/Platform/RuntimeRequirements.php';

$missing = \Dusk\Shared\Infrastructure\Platform\RuntimeRequirements::current();

if ($missing !== []) {
    foreach ($missing as $message) {
        fwrite(STDERR, $message . PHP_EOL);
    }
    exit(1);
}

fwrite(STDOUT, "Initial PHP CLI capability checks passed. Web hosting and database checks are separate.\n");
