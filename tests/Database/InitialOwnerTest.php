<?php

declare(strict_types=1);

namespace Dusk\Tests\Database;

use Doctrine\DBAL\Connection;
use Dusk\Identity\Infrastructure\OwnerCredentials;
use Dusk\Installer\Infrastructure\BrowserSetupGrant;
use Dusk\Installer\Infrastructure\BrowserSetupRateLimit;
use Dusk\Installer\Infrastructure\InitialOwner;
use Dusk\Installer\Infrastructure\OperatorSetup;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Installer\Migrations\Version20261204000100;
use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Symfony\Component\Uid\Uuid;

final class InitialOwnerTest extends TestCase
{
    private DatabaseConfig $config;
    private ?Connection $session = null;
    private ?string $directory = null;

    protected function setUp(): void
    {
        $fixture = DatabaseConfig::fromEnvironment();
        self::assertSame('dusk_test', $fixture->name);
        self::assertSame('dusk_test', $fixture->user);
        self::assertSame('127.0.0.1', $fixture->host);
        self::assertContains(getenv('DUSK_DB_TEST_ENGINE', true), ['mariadb', 'mysql']);
        $this->config = new DatabaseConfig(
            $fixture->host,
            $fixture->port,
            $fixture->name,
            $fixture->user,
            $fixture->password,
            'dusk_test_owner_',
        );
        $this->session = DatabaseConnection::open($this->config);
        $this->clearFixture();
        $directory = sys_get_temp_dir() . '/dusk-owner-' . bin2hex(random_bytes(10));
        mkdir($directory . '/var', 0700, true);
        mkdir($directory . '/var/setup', 0700);
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        try {
            $this->clearFixture();
        } finally {
            $this->session?->close();
            if ($this->directory !== null) {
                new Filesystem()->remove($this->directory);
            }
        }
    }

    public function testCreatesOnlyOneOwnerAndRollsBackASecondAccount(): void
    {
        $session = $this->session ?? throw new RuntimeException('Fixture unavailable.');
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $token = $authorization->issue();
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $setup = new OperatorSetup($authorization, $registry);
        self::assertFalse($setup->verifyInstalled($this->config));
        $credentials = new OwnerCredentials($authorization);
        $password = 'test-fixture-owner-long-password';

        self::assertNull($credentials->verify($this->config, 'owner@example.test', $password));
        try {
            $setup->install($this->config, str_repeat('0', 64), 'owner@example.test', $password);
            self::fail('Setup accepted an invalid token.');
        } catch (RuntimeException $error) {
            self::assertSame('Setup authorization failed.', $error->getMessage());
        }
        self::assertFalse($session->createSchemaManager()->tablesExist(['dusk_test_owner_users']));

        $setup->install($this->config, $token, 'Owner@EXAMPLE.test', $password);
        self::assertTrue($setup->verifyInstalled($this->config));
        self::assertMatchesRegularExpression(
            '/^installed [a-f0-9]{64}$/',
            (string) file_get_contents($directory . '/var/setup/state'),
        );
        self::assertNull($authorization->claim($token));
        self::assertSame(0, new MigrationRunner()->migrateRegistered($this->config, $registry));

        $stored = $session->fetchAssociative(
            'SELECT users.public_id, users.email, users.password_hash FROM dusk_test_owner_users users'
            . ' JOIN dusk_test_owner_installation_owner owner ON owner.user_id = users.id'
            . ' WHERE owner.singleton_id = ?',
            [1],
        );
        self::assertIsArray($stored);
        self::assertIsString($stored['public_id']);
        self::assertInstanceOf(\Symfony\Component\Uid\UuidV7::class, Uuid::fromString($stored['public_id']));
        self::assertSame('owner@example.test', $stored['email']);
        self::assertIsString($stored['password_hash']);
        self::assertStringStartsWith('$argon2id$', $stored['password_hash']);
        self::assertTrue(password_verify($password, $stored['password_hash']));
        self::assertSame(
            $stored['public_id'],
            $credentials->verify($this->config, 'OWNER@example.test', $password)?->getUserIdentifier(),
        );
        self::assertNull($credentials->verify($this->config, 'owner@example.test', 'wrong-password'));
        self::assertNull($credentials->verify($this->config, 'unknown@example.test', $password));

        try {
            new InitialOwner()->create(
                $this->config,
                'second@example.test',
                'second-fixture-long-password',
                str_repeat('f', 64),
            );
            self::fail('A second initial owner was created.');
        } catch (RuntimeException $error) {
            self::assertSame('Could not create the initial owner.', $error->getMessage());
        }

        self::assertContains($session->fetchOne('SELECT COUNT(*) FROM dusk_test_owner_users'), [1, '1']);
        self::assertContains($session->fetchOne('SELECT COUNT(*) FROM dusk_test_owner_installation_owner'), [1, '1']);
        $session->update(
            'dusk_test_owner_installation_owner',
            ['attempt' => str_repeat('f', 64)],
            ['singleton_id' => 1],
        );
        self::assertFalse($setup->verifyInstalled($this->config));
        self::assertNull($credentials->verify($this->config, 'owner@example.test', $password));
    }

    public function testAnInterruptedAttemptCannotIssueAnotherToken(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $registry = $directory . '/invalid-registry.php';
        file_put_contents($registry, '<?php return null;');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $token = $authorization->issue();

        try {
            new OperatorSetup($authorization, $registry)->install(
                $this->config,
                $token,
                'owner@example.test',
                'test-fixture-owner-long-password',
            );
            self::fail('An invalid registry did not interrupt setup.');
        } catch (RuntimeException $error) {
            self::assertSame('Invalid migration registry.', $error->getMessage());
        }

        self::assertNotNull($authorization->pendingAttempt());
        self::assertNull($authorization->claim($token));
        $this->expectExceptionMessage('An installation attempt already exists.');
        $authorization->issue();
    }

    public function testRecoveryCompletesOnlyTheMatchingOwnerTransaction(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $attempt = $authorization->claim($authorization->issue());
        self::assertNotNull($attempt);
        new MigrationRunner()->migrateRegistered($this->config, $registry);
        $setup = new OperatorSetup($authorization, $registry);

        try {
            $setup->recover($this->config);
            self::fail('Recovery was accepted before an owner was committed.');
        } catch (RuntimeException $error) {
            self::assertSame('No matching owner transaction was found.', $error->getMessage());
        }

        new InitialOwner()->create($this->config, 'owner@example.test', 'fixture-long-password', $attempt);
        $setup->recover($this->config);
        self::assertNull($authorization->pendingAttempt());
        self::assertSame('installed ' . $attempt, file_get_contents($directory . '/var/setup/state'));
    }

    public function testBrowserGrantInstallsOnceAgainstTheRealDatabase(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $origin = 'https://dusk.example';
        $request = Request::create($origin . '/setup', 'POST', server: ['HTTP_ORIGIN' => $origin]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = new RequestStack();
        $requests->push($request);
        $csrf = new CsrfTokenManager(null, new SessionTokenStorage($requests), 'dusk-setup');
        $guard = new BrowserSetupGrant($authorization, $csrf, new BrowserSetupRateLimit($directory), $origin);
        $activate = $csrf->getToken(BrowserSetupGrant::ACTIVATE)->getValue();
        self::assertTrue($guard->activate($request, $authorization->issue(), $activate));
        $install = $csrf->getToken(BrowserSetupGrant::INSTALL)->getValue();
        $setup = new OperatorSetup($authorization, $registry);
        $password = 'test-fixture-owner-long-password';
        $files = new DatabaseConfigFile($directory);

        $setup->installFromBrowser($request, $guard, $files, $this->config, $install, 'owner@example.test', $password);
        self::assertTrue($setup->verifyInstalled($this->config));
        self::assertEquals($this->config, $files->published());
        self::assertSame([], glob($directory . '/var/setup/database.pending.*.json'));
        $this->expectExceptionMessage('Setup authorization failed.');
        $setup->installFromBrowser($request, $guard, $files, $this->config, $install, 'second@example.test', $password);
    }

    public function testRecoveryFinishesAnInterruptedPublication(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $attempt = $authorization->claim($authorization->issue());
        self::assertNotNull($attempt);
        $files = new DatabaseConfigFile($directory);
        $files->stage($attempt, $this->config);
        self::assertNull($files->published());

        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        new MigrationRunner()->migrateRegistered($this->config, $registry);
        $setup = new OperatorSetup($authorization, $registry);
        try {
            $setup->recover($files);
            self::fail('Recovery was accepted before an owner was committed.');
        } catch (RuntimeException $error) {
            self::assertSame('No matching owner transaction was found.', $error->getMessage());
        }
        self::assertNull($files->published());
        self::assertSame($attempt, $authorization->pendingAttempt());

        new InitialOwner()->create($this->config, 'owner@example.test', 'fixture-long-password', $attempt);
        self::assertTrue(link(
            $directory . '/var/setup/database.pending.' . $attempt . '.json',
            $directory . '/var/setup/database.json',
        ));
        $setup->recover($files);
        self::assertSame($attempt, $authorization->installedAttempt());
        self::assertNull($files->staged($attempt));
        self::assertEquals($this->config, $files->published());
    }

    public function testOwnerVerificationRehashesAndInvalidatesThePreviousCredentialVersion(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Setup directory unavailable.');
        $session = $this->session ?? throw new RuntimeException('Fixture unavailable.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $password = 'fixture-long-owner-password';
        new OperatorSetup($authorization, $registry)->install(
            $this->config,
            $authorization->issue(),
            'owner@example.test',
            $password,
        );
        $identifier = $session->fetchOne('SELECT public_id FROM dusk_test_owner_users');
        self::assertIsString($identifier);
        $weak = password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 8192, 'time_cost' => 2]);
        $session->update('dusk_test_owner_users', ['password_hash' => $weak], ['public_id' => $identifier]);
        $credentials = new OwnerCredentials($authorization);
        $oldAccount = $credentials->current($this->config, $identifier);
        self::assertNotNull($oldAccount);

        $verified = $credentials->verify($this->config, 'owner@example.test', $password);
        self::assertNotNull($verified);
        $stored = $session->fetchOne('SELECT password_hash FROM dusk_test_owner_users');
        self::assertIsString($stored);
        self::assertFalse(new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID)->needsRehash($stored));
        self::assertTrue(password_verify($password, $stored));
        self::assertFalse($oldAccount->isEqualTo($verified));
        $current = $credentials->current($this->config, $identifier);
        self::assertNotNull($current);
        self::assertTrue($current->isEqualTo($verified));
    }

    /** @return iterable<string, array{string}> */
    public static function preCommitPhases(): iterable
    {
        yield 'staged before migrations' => ['staged'];
        yield 'first DDL statement committed without ledger' => ['partial'];
        yield 'owner insert lost before transaction commit' => ['uncommitted'];
    }

    #[DataProvider('preCommitPhases')]
    public function testPreCommitInterruptionKeepsSetupSealed(string $phase): void
    {
        $database = $this->session ?? throw new RuntimeException('Missing fixture connection.');
        $directory = $this->directory ?? throw new RuntimeException('Missing fixture directory.');
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $token = $authorization->issue();
        $attempt = $authorization->claim($token);
        self::assertNotNull($attempt);
        $files = new DatabaseConfigFile($directory);
        $files->stage($attempt, $this->config);

        if ($phase === 'partial') {
            $migration = new Version20261204000100($database, new NullLogger(), $this->config);
            $migration->up(new Schema());
            $database->executeStatement($migration->getSql()[0]->getStatement());
            self::assertTrue($database->createSchemaManager()->tablesExist([$this->config->table('users')]));
            self::assertFalse(
                $database->createSchemaManager()->tablesExist([$this->config->table('schema_migrations')]),
            );
        }
        if ($phase === 'uncommitted') {
            new MigrationRunner()->migrateRegistered($this->config, $registry);
            $interrupted = DatabaseConnection::open($this->config);
            try {
                $interrupted->beginTransaction();
                $interrupted->insert($this->config->table('users'), [
                    'public_id' => Uuid::v7()->toRfc4122(),
                    'email' => 'interrupted@example.test',
                    'password_hash' => password_hash('fixture-owner-password', PASSWORD_ARGON2ID),
                    'created_at' => '2026-12-04 00:00:00',
                ]);
                $interrupted->insert($this->config->table('installation_owner'), [
                    'singleton_id' => 1,
                    'user_id' => $interrupted->lastInsertId(),
                    'attempt' => $attempt,
                ]);
            } finally {
                // A disconnected InnoDB session loses uncommitted account writes.
                $interrupted->close();
            }
            foreach (['users', 'installation_owner'] as $table) {
                self::assertContains(
                    $database->fetchOne('SELECT COUNT(*) FROM ' . $this->config->table($table)),
                    [0, '0'],
                );
            }
        }

        $setup = new OperatorSetup($authorization, $registry);
        try {
            $setup->recover($files);
            self::fail('Recovery published configuration without a committed owner.');
        } catch (RuntimeException $error) {
            self::assertSame('No matching owner transaction was found.', $error->getMessage());
        }
        self::assertNull($files->published());
        self::assertEquals($this->config, $files->staged($attempt));
        self::assertSame($attempt, $authorization->pendingAttempt());
        self::assertNull($authorization->claim($token));
        self::assertFalse($setup->verifyInstalled($this->config));

        if ($phase === 'partial') {
            self::assertGreaterThan(0, new MigrationRunner()->migrateRegistered($this->config, $registry));
            self::assertSame(0, new MigrationRunner()->migrateRegistered($this->config, $registry));
            self::assertSame($attempt, $authorization->pendingAttempt());
            self::assertNull($files->published());
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function publicationPhases(): iterable
    {
        yield 'configuration still staged' => [false];
        yield 'configuration already published' => [true];
    }

    #[DataProvider('publicationPhases')]
    public function testRecoveryAfterOwnerCommitBeforeInstalledMarker(bool $published): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Missing fixture directory.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $attempt = $authorization->claim($authorization->issue());
        self::assertNotNull($attempt);
        $files = new DatabaseConfigFile($directory);
        $files->stage($attempt, $this->config);
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        new MigrationRunner()->migrateRegistered($this->config, $registry);
        new InitialOwner()->create($this->config, 'owner@example.test', 'fixture-long-password', $attempt);
        if ($published) {
            $files->publish($attempt);
            self::assertNull($files->staged($attempt));
        } else {
            self::assertNull($files->published());
        }
        $setup = new OperatorSetup($authorization, $registry);
        self::assertFalse($setup->verifyInstalled($this->config));
        $setup->recover($files);
        self::assertTrue($setup->verifyInstalled($this->config));
        self::assertSame($attempt, $authorization->installedAttempt());
        self::assertEquals($this->config, $files->published());
        self::assertNull($files->staged($attempt));
    }

    public function testExistingInstallationUpgradesWithoutChangingItsOwner(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Missing fixture directory.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $attempt = $authorization->claim($authorization->issue());
        self::assertNotNull($attempt);
        $runner = new MigrationRunner();
        self::assertSame(1, $runner->migrate($this->config, [
            Version20261204000100::class => '68f7df295e8dff6d607194e18a2c0e5499bfe1ab9b7b56253d6b3e988924f1a4',
        ]));
        $password = 'fixture-long-owner-password';
        $id = new InitialOwner()->create($this->config, 'owner@example.test', $password, $attempt);
        $authorization->complete($attempt);

        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        $registeredVersions = require $registry;
        self::assertIsArray($registeredVersions);
        self::assertSame(count($registeredVersions) - 1, $runner->migrateRegistered($this->config, $registry));

        $connection = $this->session ?? throw new RuntimeException('Fixture unavailable.');
        $state = $connection->fetchAssociative(
            'SELECT enabled, revision FROM ' . $this->config->table('extension_state') . ' WHERE extension_id = ?',
            ['brinkhagen.reading-time'],
        );
        self::assertNotFalse($state);
        self::assertContains($state['enabled'], [1, '1']);
        self::assertContains($state['revision'], [0, '0']);
        self::assertSame(0, $runner->migrateRegistered($this->config, $registry));
        self::assertSame($attempt, $authorization->installedAttempt());
        $account = new OwnerCredentials($authorization)->verify($this->config, 'owner@example.test', $password);
        self::assertSame($id, $account?->getUserIdentifier());
        self::assertContains('ROLE_OWNER', $account->getRoles());
    }

    public function testRecoveryRejectsAnOwnerFromADifferentInstallationAttempt(): void
    {
        $directory = $this->directory ?? throw new RuntimeException('Missing fixture directory.');
        $authorization = new SetupAuthorization($directory . '/var/setup');
        $attempt = $authorization->claim($authorization->issue());
        self::assertNotNull($attempt);
        $files = new DatabaseConfigFile($directory);
        $files->stage($attempt, $this->config);
        $registry = dirname(__DIR__, 2) . '/migrations/versions.php';
        new MigrationRunner()->migrateRegistered($this->config, $registry);
        new InitialOwner()->create(
            $this->config,
            'owner@example.test',
            'fixture-long-password',
            hash('sha256', $attempt),
        );
        try {
            new OperatorSetup($authorization, $registry)->recover($files);
            self::fail('Recovery published configuration for an unrelated installation attempt.');
        } catch (RuntimeException $error) {
            self::assertSame('No matching owner transaction was found.', $error->getMessage());
        }
        self::assertNull($files->published());
        self::assertNull($authorization->installedAttempt());
        self::assertSame($attempt, $authorization->pendingAttempt());
    }

    private function clearFixture(): void
    {
        $this->session?->executeStatement(
            'DROP TABLE IF EXISTS dusk_test_owner_extension_reviewed_php, dusk_test_owner_extension_trusted_reference,'
            . ' dusk_test_owner_extension_catalog,'
            . ' dusk_test_owner_extension_state,'
            . ' dusk_test_owner_theme_collection, dusk_test_owner_theme_identity, dusk_test_owner_theme_navigation,'
            . ' dusk_test_owner_content_revision_seo, dusk_test_owner_content_revision_blocks,'
            . ' dusk_test_owner_media_assets,'
            . ' dusk_test_owner_content_revision_terms, dusk_test_owner_content_terms,'
            . ' dusk_test_owner_content_trash,'
            . ' dusk_test_owner_content_revisions, dusk_test_owner_content_translations,'
            . ' dusk_test_owner_content_items, dusk_test_owner_audit_events,'
            . ' dusk_test_owner_admin_sessions, dusk_test_owner_user_access, dusk_test_owner_installation_owner,'
            . ' dusk_test_owner_users, dusk_test_owner_schema_migrations',
        );
    }
}
