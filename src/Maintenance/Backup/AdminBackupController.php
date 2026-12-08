<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use Dusk\Identity\Infrastructure\OwnerCredentials;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminBackupController
{
    private const string SCOPE = 'manage-backups';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private RecoveryLock $lock,
        private BackupVault $vault,
        private BackupService $backups,
        private BackupSchedule $schedule,
        private OwnerCredentials $owner,
        private DatabaseConfigFile $configuration,
        private string $project,
    ) {
    }

    public function __invoke(Request $request, ?string $download = null): Response
    {
        try {
            $account = $this->session->currentAccount($request);
            if ($account === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() !== 'POST') {
                if ($download !== null) {
                    return $this->download($download . '.dusk', $this->vault->bytes($download));
                }

                return new JsonResponse([
                    'backups' => $this->vault->list(),
                    'retention' => $this->vault->settings(),
                    'schedule' => $this->schedule->summary(),
                    'maxUpload' => BackupVault::LIMIT + 64,
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }
            $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE);
            $request->getSession()->save();
            if (!$this->lock->exclusive()) {
                return AdminController::error(409);
            }
            if ($request->attributes->get('_route') === 'admin_backup_upload') {
                if ($request->headers->get('Content-Type') !== 'application/octet-stream') {
                    return AdminController::error(400);
                }
                $archive = stream_get_contents($request->getContent(true), BackupVault::LIMIT + 65);

                return $archive === false ? AdminController::error(400) : new JsonResponse([
                    'id' => $this->backups->import($archive),
                ], 201, AdminController::HEADERS);
            }

            if ($request->attributes->get('_route') === 'admin_backup_recover') {
                return $this->recover($request);
            }

            return $this->action($request, $account);
        } catch (InvalidArgumentException | JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function recover(Request $request): Response
    {
        $archive = $request->files->get('archive');
        $key = $request->files->get('key');
        if (
            !$archive instanceof UploadedFile || !$archive->isValid()
            || !$key instanceof UploadedFile || !$key->isValid()
            || $key->getSize() !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            || $archive->getSize() > BackupVault::LIMIT + 64
        ) {
            return AdminController::error(400);
        }

        $bytes = file_get_contents($archive->getPathname(), length: BackupVault::LIMIT + 65);
        $secret = file_get_contents($key->getPathname(), length: SODIUM_CRYPTO_SECRETBOX_KEYBYTES + 1);
        if ($bytes === false || $secret === false) {
            return AdminController::error(400);
        }
        try {
            return new JsonResponse([
                'id' => $this->backups->recover($bytes, $secret),
            ], 201, AdminController::HEADERS);
        } finally {
            sodium_memzero($secret);
        }
    }

    private function action(Request $request, string $account): Response
    {
        $data = stream_get_contents($request->getContent(true), 4097);
        if ($request->getContentTypeFormat() !== 'json' || $data === false || strlen($data) > 4096) {
            return AdminController::error(400);
        }
        $input = json_decode($data, true, depth: 3, flags: JSON_THROW_ON_ERROR);
        if (!is_array($input) || !is_string($action = $input['action'] ?? null)) {
            return AdminController::error(400);
        }
        if ($action === 'create' && count($input) === 1) {
            return new JsonResponse(['id' => $this->backups->create()], 201, AdminController::HEADERS);
        }
        if ($action === 'retention' && count($input) === 2 && is_int($input['count'] ?? null)) {
            $this->vault->retention($input['count']);

            return new Response(null, 204, AdminController::HEADERS);
        }
        if ($action === 'schedule' && count($input) === 2 && is_int($input['interval'] ?? null)) {
            $token = $this->schedule->configure($input['interval']);

            return new JsonResponse(['token' => $token], headers: AdminController::HEADERS);
        }
        $id = $input['id'] ?? null;
        if ($action === 'verify' && count($input) === 2 && is_string($id)) {
            return new JsonResponse($this->backups->verify($id), headers: AdminController::HEADERS);
        }
        if ($action === 'delete' && count($input) === 2 && is_string($id)) {
            $this->vault->delete($id);

            return new Response(null, 204, AdminController::HEADERS);
        }
        if (
            ($action === 'key' && count($input) === 3)
            || ($action === 'restore' && count($input) === 4 && is_string($id))
        ) {
            $email = $input['email'] ?? null;
            $password = $input['password'] ?? null;
            if (!is_string($email) || !is_string($password)) {
                return AdminController::error(400);
            }
            $limiter = new PrivateRequestRateLimit($this->project . '/var/identity/rate-limits', 'backup-reauth');
            if (!$limiter->accepts($request)) {
                return AdminController::error(429);
            }
            $verified = $this->owner->verify($this->configuration->resolve(), $email, $password);
            if ($verified?->getUserIdentifier() !== $account) {
                return AdminController::error(403);
            }

            if ($action === 'key') {
                return $this->download('dusk-restore.key', $this->vault->key(create: true));
            }
            if (is_string($id)) {
                return new JsonResponse([
                    'recovery' => $this->backups->restore($id, $account),
                ], headers: AdminController::HEADERS);
            }
        }

        return AdminController::error(400);
    }

    private function download(string $name, string $body): Response
    {
        return new Response($body, headers: AdminController::HEADERS + [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
