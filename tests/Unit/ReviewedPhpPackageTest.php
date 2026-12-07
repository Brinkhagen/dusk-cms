<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Extension\Domain\ReviewedPhpPackage;
use Dusk\Extension\Infrastructure\ReviewedDeployment;
use Dusk\Tests\Fixtures\ReviewedArchive;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ReviewedPhpPackageTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/dusk-reviewed-' . bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testBothIndependentSignaturesAndCompleteStagedContentAreVerified(): void
    {
        $path = $this->directory . '/reference.zip';
        ReviewedArchive::zip($path, self::files());
        $signed = ReviewedArchive::sign($path, sodium_crypto_sign_keypair(), sodium_crypto_sign_keypair());
        $result = new ReviewedPhpPackage()->verify($path, ...$signed);
        self::assertSame('example.reviewed', $result['id']);
        self::assertSame(hash_file('sha256', $path), $result['archive']);
        $deployed = $this->directory . '/' . $result['archive'];
        mkdir($deployed, 0700);
        $files = $result['files'];
        unset($result['files']);
        $result['hashes'] = array_map(static fn (string $content): string => hash('sha256', $content), $files);
        $files['review.json'] = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ($files as $name => $data) {
            file_put_contents($deployed . '/' . $name, $data);
        }
        $deployment = new ReviewedDeployment($this->directory);
        $package = $deployment->lookup($result['archive']);
        self::assertNotNull($package);
        self::assertTrue($package['compatible']);
        self::assertSame($result['publisher'], $package['publisher']);
        file_put_contents($deployed . '/LICENSE.txt', 'Changed license.');
        self::assertNull($deployment->lookup($result['archive']));
        file_put_contents($deployed . '/LICENSE.txt', $files['LICENSE.txt']);
        file_put_contents($deployed . '/extension.php', '<?php return null;');
        self::assertNull($deployment->lookup($result['archive']));
    }

    public function testSignatureForAnotherArchiveIsRejectedEvenWithTheSamePublisher(): void
    {
        $base = $this->directory . '/base.zip';
        $next = $this->directory . '/next.zip';
        ReviewedArchive::zip($base, self::files());
        ReviewedArchive::zip($next, ['LICENSE.txt' => 'New text.'] + self::files());
        $publisher = sodium_crypto_sign_keypair();
        $reviewer = sodium_crypto_sign_keypair();
        [, , , $oldReview] = ReviewedArchive::sign($base, $publisher, $reviewer);
        [$key, $signature, $review] = ReviewedArchive::sign($next, $publisher, $reviewer);
        $this->expectException(InvalidArgumentException::class);
        new ReviewedPhpPackage()->verify($next, $key, $signature, $review, $oldReview);
    }

    public function testInvalidArchivePathIsRejectedEvenWhenBothSignaturesAreValid(): void
    {
        $files = self::files();
        $files['nested/extension.php'] = $files['extension.php'];
        unset($files['extension.php']);
        $path = $this->directory . '/nested.zip';
        ReviewedArchive::zip($path, $files);
        $this->expectException(InvalidArgumentException::class);
        new ReviewedPhpPackage()->verify(
            $path,
            ...ReviewedArchive::sign($path, sodium_crypto_sign_keypair(), sodium_crypto_sign_keypair()),
        );
    }

    public function testSignedLinkEntryIsRejected(): void
    {
        $path = $this->directory . '/link.zip';
        ReviewedArchive::zip($path, self::files(), 'extension.php');
        $this->expectException(InvalidArgumentException::class);
        new ReviewedPhpPackage()->verify(
            $path,
            ...ReviewedArchive::sign($path, sodium_crypto_sign_keypair(), sodium_crypto_sign_keypair()),
        );
    }

    /** @return array<string, string> */
    private static function files(): array
    {
        return [
            'dusk.json' => json_encode([
                'schema' => 1,
                'kind' => 'trusted-php',
                'id' => 'example.reviewed',
                'name' => 'Example reviewed package',
                'version' => '1.0.0',
                'api' => 1,
                'phpMin' => 80500,
                'phpMax' => 80699,
                'entry' => 'extension.php',
                'capabilities' => ['theme.public_credit'],
            ], JSON_THROW_ON_ERROR),
            'LICENSE.txt' => 'Synthetic fixture.',
            'extension.php' => '<?php throw new RuntimeException("Verification must not load this file.");',
        ];
    }
}
