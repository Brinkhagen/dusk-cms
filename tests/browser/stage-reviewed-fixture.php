<?php

declare(strict_types=1);

use Dusk\Tests\Fixtures\ReviewedArchive;

require dirname(__DIR__) . '/Fixtures/ReviewedArchive.php';

if (PHP_SAPI !== 'cli' || ($_SERVER['argc'] ?? null) !== 3) {
    exit(2);
}
[, $release, $temporary] = $_SERVER['argv'];
$publisher = sodium_crypto_sign_keypair();
$reviewer = sodium_crypto_sign_keypair();
foreach ([
    ['1.0.0', 1, 'return static fn (): string => "<em>Reviewed fixture v1</em>";'],
    ['2.0.0', 1, 'throw new RuntimeException("Deliberate fixture error.");'],
    ['3.0.0', 2, 'return static fn (): string => "Incompatible review fixture";'],
] as [$version, $api, $code]) {
    $archive = $temporary . '/reviewed-' . $version . '.zip';
    ReviewedArchive::zip($archive, [
        'dusk.json' => json_encode([
            'schema' => 1,
            'kind' => 'trusted-php',
            'id' => 'fixture.reviewed-credit',
            'name' => 'Reviewed fixture',
            'version' => $version,
            'api' => $api,
            'phpMin' => 80500,
            'phpMax' => 80699,
            'entry' => 'extension.php',
            'capabilities' => ['theme.public_credit'],
        ], JSON_THROW_ON_ERROR),
        'LICENSE.txt' => 'Synthetic fixture.',
        'extension.php' => "<?php\n" . $code,
    ]);
    $files = [];
    foreach (ReviewedArchive::sign($archive, $publisher, $reviewer) as $index => $value) {
        $files[] = $file = $temporary . '/reviewed-' . $index . '.txt';
        if (file_put_contents($file, $value) !== strlen($value)) {
            exit(1);
        }
    }
    $arguments = array_map(escapeshellarg(...), [
        PHP_BINARY, $release . '/bin/stage-reviewed-extension', $archive, ...$files, $release,
    ]);
    passthru(implode(' ', $arguments), $status);
    if ($status !== 0) {
        exit(1);
    }
}
