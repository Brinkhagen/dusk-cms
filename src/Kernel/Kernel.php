<?php

declare(strict_types=1);

namespace Dusk\Kernel;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\HttpKernel\Kernel as SymfonyKernel;

final class Kernel extends SymfonyKernel
{
    use MicroKernelTrait;

    public function __construct(string $environment = 'prod')
    {
        if (!in_array($environment, ['dev', 'test', 'prod'], true)) {
            throw new InvalidArgumentException('Unsupported application environment.');
        }

        parent::__construct($environment, $environment === 'dev');
    }

    public function getCacheDir(): string
    {
        $cache = parent::getCacheDir();
        $manifest = $this->getProjectDir() . '/PACKAGE.txt';
        if (!is_file($manifest)) {
            return $cache;
        }
        $metadata = file_get_contents($manifest, length: 4096);
        if ($metadata === false || preg_match('/^Source revision: ([a-f0-9]{40})$/m', $metadata, $matches) !== 1) {
            throw new RuntimeException('Invalid package revision.');
        }

        return $cache . '/' . $matches[1];
    }

    /** @return iterable<FrameworkBundle|SecurityBundle> */
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
    }
}
