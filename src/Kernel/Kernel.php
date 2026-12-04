<?php

declare(strict_types=1);

namespace Dusk\Kernel;

use InvalidArgumentException;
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

    /** @return iterable<FrameworkBundle|SecurityBundle> */
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
    }
}
