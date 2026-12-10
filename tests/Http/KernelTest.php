<?php

declare(strict_types=1);

namespace Dusk\Tests\Http;

use Dusk\Kernel\Kernel;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class KernelTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function environments(): iterable
    {
        yield 'development' => ['dev', true];
        yield 'test' => ['test', false];
        yield 'production' => ['prod', false];
    }

    #[DataProvider('environments')]
    public function testHealth(string $environment, bool $debug): void
    {
        $kernel = new Kernel($environment);

        try {
            self::assertSame($debug, $kernel->isDebug());

            $response = $kernel->handle(Request::create('/health'));

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertSame('application/json', $response->headers->get('Content-Type'));
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertFalse($response->headers->has('Set-Cookie'));
            self::assertSame('{"status":"ok"}', $response->getContent());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testInvalidEnvironmentIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Kernel('unknown');
    }

    public function testMethodOverrideDoesNotMakePostAHealthCheck(): void
    {
        $kernel = new Kernel();

        try {
            $request = Request::create('/health', 'POST', ['_method' => 'GET'], server: [
                'HTTP_X_HTTP_METHOD_OVERRIDE' => 'GET',
            ]);
            $response = $kernel->handle($request);

            self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
            self::assertSame('GET, HEAD', $response->headers->get('Allow'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testProductionDoesNotExposeExceptionDetails(): void
    {
        $kernel = new Kernel();
        $log = tempnam(sys_get_temp_dir(), 'dusk-diagnostic-');
        self::assertIsString($log);
        $previousLog = ini_set('error_log', $log);
        self::assertIsString($previousLog);
        try {
            $kernel->boot();
            $dispatcher = $kernel->getContainer()->get('event_dispatcher');
            self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
            $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event): void {
                if ($event->isMainRequest()) {
                    throw new RuntimeException('fixture-private-exception-message');
                }
            });

            $response = $kernel->handle(Request::create('/health', server: [
                'HTTP_ACCEPT' => 'application/json',
            ]));

            self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
            $body = $response->getContent();
            self::assertIsString($body);
            self::assertStringNotContainsString('fixture-private-exception-message', $body);
            self::assertStringNotContainsString(RuntimeException::class, $body);
            self::assertStringNotContainsString($kernel->getProjectDir(), $body);
            $diagnostics = file_get_contents($log);
            self::assertIsString($diagnostics);
            self::assertStringContainsString('DUSK framework exception (critical).', $diagnostics);
            self::assertStringNotContainsString('fixture-private-exception-message', $diagnostics);
            self::assertStringNotContainsString($kernel->getProjectDir(), $diagnostics);
        } finally {
            $kernel->shutdown();
            ini_set('error_log', $previousLog);
            unlink($log);
        }
    }
}
