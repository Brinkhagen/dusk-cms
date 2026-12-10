<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Shared\Infrastructure\Http\PrivateHttpsSession;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PrivateHttpsSessionTest extends TestCase
{
    #[RunInSeparateProcess]
    #[IgnoreDeprecations]
    #[PreserveGlobalState(false)]
    public function testForcesCookieOnlySessionsWhenHostingDefaultsAllowUrlIdentifiers(): void
    {
        $path = sys_get_temp_dir() . '/dusk-session-fixture-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($path, 0700));
        try {
            // Simulate weak hosting defaults that PHP deprecates enabling.
            ini_set('session.use_only_cookies', '0');
            ini_set('session.use_trans_sid', '1');
            self::assertFalse(filter_var(ini_get('session.use_only_cookies'), FILTER_VALIDATE_BOOLEAN));
            self::assertTrue(filter_var(ini_get('session.use_trans_sid'), FILTER_VALIDATE_BOOLEAN));

            $session = new PrivateHttpsSession($path, '__Host-DuskFixture', 300)
                ->create(Request::create('https://localhost/'));

            self::assertSame('__Host-DuskFixture', $session->getName());
            self::assertSame($path, ini_get('session.save_path'));
            self::assertTrue(filter_var(ini_get('session.use_only_cookies'), FILTER_VALIDATE_BOOLEAN));
            self::assertFalse(filter_var(ini_get('session.use_trans_sid'), FILTER_VALIDATE_BOOLEAN));
            self::assertTrue(filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN));
            self::assertTrue(filter_var(ini_get('session.cookie_httponly'), FILTER_VALIDATE_BOOLEAN));
        } finally {
            rmdir($path);
        }
    }
}
