<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Dusk\Content\Domain\ContentBlocks;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Domain\PageDraft;
use Dusk\Content\Domain\SeoFields;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Content\Infrastructure\PortableMedia;
use Dusk\Content\Infrastructure\WordPressAssessment;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Theme\Domain\ThemeView;
use Dusk\Theme\Presentation\DefaultTheme;
use InvalidArgumentException;
use JsonException;
use OutOfBoundsException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class AdminPagesController
{
    // 80 paragraphs of 2,000 astral code points can require 1,920,000 JSON bytes
    // when an API client escapes surrogate pairs. Leave room for the draft envelope.
    private const int MAX_DRAFT_BODY_BYTES = 2_097_152;

    private const string SCOPE = 'page-publication';
    private const string LIVE_PREVIEW_SCOPE = 'page-live-preview';

    public function __construct(
        private AdminSession $session,
        private CsrfTokenManagerInterface $csrf,
        private Pages $pages,
        private PortableMedia $portableMedia,
        private MediaLibrary $media,
        private DefaultTheme $theme,
    ) {
    }

    public function __invoke(Request $request, ContentKind $kind, ?string $id = null): Response
    {
        try {
            $actor = $this->session->currentAccount($request);
            if ($actor === null) {
                return AdminController::error(403);
            }
            $locale = $request->query->all()['locale'] ?? ContentLanguage::English->value;
            $language = is_string($locale) ? ContentLanguage::tryFrom($locale) : null;
            if ($language === null) {
                return AdminController::error(400);
            }
            $action = $request->attributes->get('action');
            if ($request->getRealMethod() !== 'POST') {
                if ($action === 'preview' && $id !== null) {
                    return $this->preview($request, $id, $kind, $language);
                }
                if ($action === 'export' && $id !== null) {
                    return $this->export($id, $kind, $language);
                }
                if ($action === 'revisions' && $id !== null) {
                    return $this->history($request, $id, $kind, $language);
                }

                return $id === null ? $this->list($request, $kind, $language) : $this->draft($id, $kind, $language);
            }
            if ($action === 'live-preview') {
                return $this->livePreview($request, $kind, $language);
            }

            $token = $request->headers->get('X-Dusk-CSRF', '');
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE . ':' . $language->value, $token ?? ''))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE . ':' . $language->value);
            if ($action === 'wordpress-assessment') {
                return $this->assessWordPress($request, $language);
            }
            if ($action === 'wordpress-import') {
                return $this->importWordPress($request, $language, $actor);
            }
            if ($request->getContentTypeFormat() !== 'json') {
                return AdminController::error(400);
            }
            $limit = match ($action) {
                'import' => PortableMedia::MAX_BODY_BYTES,
                'list', 'draft' => self::MAX_DRAFT_BODY_BYTES,
                default => 262_144,
            };
            $body = stream_get_contents($request->getContent(true), $limit + 1);
            if ($body === false || strlen($body) > $limit) {
                return AdminController::error(400);
            }
            $input = json_decode($body, true, depth: $action === 'import' ? 8 : 4, flags: JSON_THROW_ON_ERROR);
            if (!is_array($input)) {
                return AdminController::error(400);
            }

            return match ($action) {
                'import' => $this->import($input, $actor, $kind, $language),
                'draft' => $id === null
                    ? AdminController::error(400)
                    : $this->edit($input, $id, $actor, $kind, $language),
                'publish' => $id === null
                    ? AdminController::error(400)
                    : $this->publish($input, $id, $kind, $language),
                'revisions' => $id === null
                    ? AdminController::error(400)
                    : $this->restore($input, $id, $actor, $kind, $language),
                'trash' => $id === null
                    ? AdminController::error(400)
                    : $this->trash($input, $id, $actor, $kind, $language),
                default => $this->create($input, $actor, $kind, $language),
            };
        } catch (JsonException | InvalidArgumentException) {
            return AdminController::error(400);
        } catch (OutOfBoundsException) {
            return AdminController::error(404);
        } catch (UniqueConstraintViolationException) {
            return AdminController::error(409);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function preview(Request $request, string $id, ContentKind $kind, ContentLanguage $language): Response
    {
        if (!Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
            return AdminController::error(400);
        }

        $draft = $this->pages->draft($id, $kind, $language);
        if ($draft === null) {
            return AdminController::error(404);
        }

        return $this->renderPreview($request, $draft, $kind, $language);
    }

    private function livePreview(Request $request, ContentKind $kind, ContentLanguage $language): Response
    {
        $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
        $previewToken = new CsrfToken(self::LIVE_PREVIEW_SCOPE . ':' . $language->value, $token);
        if (!$this->csrf->isTokenValid($previewToken)) {
            return AdminController::error(403);
        }
        if ($request->getContentTypeFormat() !== 'json') {
            return AdminController::error(400);
        }
        $body = stream_get_contents($request->getContent(true), self::MAX_DRAFT_BODY_BYTES + 1);
        if ($body === false || strlen($body) > self::MAX_DRAFT_BODY_BYTES) {
            return AdminController::error(400);
        }
        $input = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($input) || count($input) !== 3
            || !is_string($input['title'] ?? null) || !is_string($input['body'] ?? null)
        ) {
            return AdminController::error(400);
        }
        $draft = new PageDraft('live-preview', $input['title'], $input['body']);
        $blocks = $this->pages->previewBlocks(new ContentBlocks($input['blocks'] ?? null));

        return $this->renderPreview($request, [
            'title' => $draft->title, 'body' => $draft->body, 'blocks' => $blocks, 'category' => '', 'tags' => [],
        ], $kind, $language);
    }

    /** @param array<string, mixed> $draft */
    private function renderPreview(
        Request $request,
        array $draft,
        ContentKind $kind,
        ContentLanguage $language,
    ): Response {
        $article = $kind === ContentKind::Post;
        $draft['metadata'] = [
            'title' => $draft['title'],
            'description' => '',
            'canonical' => null,
            'alternate' => null,
            'article' => $article,
            'schema' => $article ? 'https://schema.org/Article' : 'https://schema.org/WebPage',
            'index' => false,
            'image' => null,
        ];

        return $this->theme->render(
            ThemeView::Document,
            $draft,
            $request->getPathInfo(),
            language: $language,
            draftPreview: true,
        );
    }

    private function assessWordPress(Request $request, ContentLanguage $language): Response
    {
        $session = $request->getSession();
        $key = 'dusk-wxr-review:' . $language->value;
        $session->remove($key);
        $xml = $this->wordpressXml($request);
        $plan = WordPressAssessment::plan($xml);
        $covers = [];
        foreach ($plan['covers'] as $index => $title) {
            $covers[] = ['index' => $index, 'title' => $title];
        }
        $session->set($key, ['digest' => hash('sha256', $xml), 'expires' => time() + 900]);

        return new JsonResponse($plan['report'] + ['coverCandidates' => $covers], headers: AdminController::HEADERS);
    }

    private function importWordPress(Request $request, ContentLanguage $language, string $actor): Response
    {
        $session = $request->getSession();
        $key = 'dusk-wxr-review:' . $language->value;
        $review = $session->get($key);
        $xml = $this->wordpressXml($request);
        if (
            !is_array($review) || !is_string($review['digest'] ?? null) || !is_int($review['expires'] ?? null)
            || $review['expires'] < time() || !hash_equals($review['digest'], hash('sha256', $xml))
        ) {
            return new JsonResponse(['error' => 'review_required'], 409, AdminController::HEADERS);
        }
        $plan = WordPressAssessment::plan($xml);
        $count = $plan['report']['draftsReady'];
        if ($count === 0 || $count > WordPressAssessment::MAX_DRAFTS) {
            return AdminController::error(422);
        }
        $coverHeader = $request->headers->get('X-Dusk-WXR-Covers', '') ?? '';
        if (strlen($coverHeader) > 2048) {
            throw new InvalidArgumentException('WordPress cover selection exceeds its limit.');
        }
        $selection = $coverHeader === '' ? [] : json_decode($coverHeader, true, depth: 3, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($selection) || !array_is_list($selection)
            || count($selection) > WordPressAssessment::MAX_COVERS
        ) {
            throw new InvalidArgumentException('Invalid WordPress cover selection.');
        }
        $assigned = [];
        foreach ($selection as $cover) {
            if (
                !is_array($cover) || count($cover) !== 2 || !is_int($index = $cover[0] ?? null)
                || !isset($plan['covers'][$index], $plan['drafts'][$index]) || isset($assigned[$index])
                || !is_string($id = $cover[1] ?? null) || !Uuid::isValid($id, Uuid::FORMAT_RFC_4122)
            ) {
                throw new InvalidArgumentException('Invalid WordPress cover selection.');
            }
            $draft = $plan['drafts'][$index];
            $blocks = $draft['blocks']->items;
            array_unshift($blocks, ['type' => 'image', 'value' => $id]);
            $draft['blocks'] = new ContentBlocks($blocks);
            $plan['drafts'][$index] = $draft;
            $assigned[$index] = true;
        }

        try {
            $this->pages->importWordPressDrafts($plan['drafts'], $actor, $language);
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse(['error' => 'slug_conflict'], 409, AdminController::HEADERS);
        }
        $session->remove($key);

        $pages = count(array_filter(
            $plan['drafts'],
            static fn (array $draft): bool => $draft['kind'] === ContentKind::Page,
        ));

        return new JsonResponse($plan['report'] + [
            'imported' => $count,
            'importedPages' => $pages,
            'importedPosts' => $count - $pages,
            'coversAttached' => count($assigned),
            'locale' => $language->value,
        ], 201, AdminController::HEADERS);
    }

    private function wordpressXml(Request $request): string
    {
        if ($request->headers->get('Content-Type') !== 'application/xml') {
            throw new InvalidArgumentException('Unsupported WordPress upload type.');
        }
        $xml = stream_get_contents($request->getContent(true), WordPressAssessment::MAX_BYTES + 1);
        if ($xml === false || strlen($xml) > WordPressAssessment::MAX_BYTES) {
            throw new InvalidArgumentException('Invalid WordPress upload size.');
        }

        return $xml;
    }

    private function export(string $id, ContentKind $kind, ContentLanguage $language): Response
    {
        if (!Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
            return AdminController::error(400);
        }
        $draft = $this->pages->draft($id, $kind, $language);
        if ($draft === null) {
            return AdminController::error(404);
        }
        $assets = $this->portableMedia->export($draft['blocks']);
        if ($assets === null) {
            return AdminController::error(422);
        }
        $blocks = array_map(static fn (array $block): array => [
            'type' => $block['type'], 'value' => $block['value'],
        ], $draft['blocks']);
        $transfer = [
            'format' => 'dusk-content',
            'schema' => $assets === [] ? 1 : 2,
            'kind' => $kind->value,
            'slug' => $draft['slug'],
            'title' => $draft['title'],
            'body' => $draft['body'],
            'seo' => $draft['seo'],
            'category' => $draft['category'],
            'tags' => $draft['tags'],
            'blocks' => $blocks,
        ];
        if ($assets !== []) {
            $transfer['assets'] = $assets;
        }

        return JsonResponse::fromJsonString(
            json_encode($transfer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            headers: AdminController::HEADERS + [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => HeaderUtils::makeDisposition('attachment', 'dusk-content.json'),
            ],
        );
    }

    /** @param array<array-key, mixed> $input */
    private function import(array $input, string $actor, ContentKind $kind, ContentLanguage $language): Response
    {
        if (
            count($input) !== 2 || !is_string($target = $input['slug'] ?? null)
            || !is_array($data = $input['transfer'] ?? null) || ($data['format'] ?? null) !== 'dusk-content'
            || !in_array($schema = $data['schema'] ?? null, [1, 2], true)
            || count($data) !== ($schema === 2 ? 11 : 10)
            || ($data['kind'] ?? null) !== $kind->value
            || !is_string($slug = $data['slug'] ?? null) || !is_string($title = $data['title'] ?? null)
            || !is_string($body = $data['body'] ?? null) || !is_string($category = $data['category'] ?? null)
            || !is_array($tags = $data['tags'] ?? null) || !array_is_list($tags) || count($tags) > 8
        ) {
            return AdminController::error(400);
        }
        foreach ($tags as $tag) {
            if (!is_string($tag) || !PostTerms::validSlug($tag)) {
                return AdminController::error(400);
            }
        }
        if ($kind === ContentKind::Page && ($category !== '' || $tags !== [])) {
            return AdminController::error(400);
        }
        $blocks = new ContentBlocks($data['blocks'] ?? null);
        if ($schema === 1) {
            foreach ($blocks->items as $block) {
                if ($block['type'] === 'image') {
                    return AdminController::error(422);
                }
            }
        }
        $seo = SeoFields::parse($data['seo'] ?? null);
        $terms = $kind === ContentKind::Post ? new PostTerms($category, implode(',', $tags)) : null;
        $source = new PageDraft($slug, $title, $body);
        $draft = $source->slug === $target ? $source : new PageDraft($target, $source->title, $source->body);

        $id = $schema === 1 ? $this->pages->create($draft, $actor, $kind, $terms, $blocks, $seo, $language)
            : $this->media->importWith(
                $this->portableMedia->parse($data['assets'] ?? null, $blocks),
                $actor,
                function (
                    Connection $transaction,
                    array $newIds,
                ) use (
                    $draft,
                    $actor,
                    $kind,
                    $terms,
                    $blocks,
                    $seo,
                    $language,
                ): string {
                    $remapped = new ContentBlocks(array_map(
                        static fn (array $block): array => [
                            'type' => $block['type'],
                            'value' => $block['type'] === 'image' ? $newIds[$block['value']] : $block['value'],
                        ],
                        $blocks->items,
                    ));

                    return $this->pages->create(
                        $draft,
                        $actor,
                        $kind,
                        $terms,
                        $remapped,
                        $seo,
                        $language,
                        transaction: $transaction,
                    );
                },
            );

        return new JsonResponse(['id' => $id], 201, AdminController::HEADERS);
    }

    private function history(Request $request, string $id, ContentKind $kind, ContentLanguage $language): Response
    {
        $before = $request->query->all()['before'] ?? '';
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || !is_string($before)
            || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))
        ) {
            return AdminController::error(400);
        }
        $current = $this->pages->draft($id, $kind, $language);
        if ($current === null) {
            return AdminController::error(404);
        }
        $rows = $this->pages->history($id, $before, $kind, $language);
        $page = array_slice($rows, 0, 50);

        return new JsonResponse([
            'revisions' => $page,
            'draft' => $current['revision'],
            'before' => count($rows) > 50 ? $page[49]['id'] : null,
            'csrf' => $this->csrf->getToken(self::SCOPE . ':' . $language->value)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function restore(
        array $input,
        string $id,
        string $actor,
        ContentKind $kind,
        ContentLanguage $language,
    ): Response {
        $source = $input['source'] ?? null;
        $expected = $input['revision'] ?? null;
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || count($input) !== 2
            || !is_string($source) || !Uuid::isValid($source, Uuid::FORMAT_RFC_4122)
            || !is_string($expected) || !Uuid::isValid($expected, Uuid::FORMAT_RFC_4122)
        ) {
            return AdminController::error(400);
        }

        return match ($this->pages->restore($id, $expected, $source, $actor, $kind, $language)) {
            true => new Response(null, 204, AdminController::HEADERS),
            false => AdminController::error(409),
            null => AdminController::error(404),
        };
    }

    private function draft(string $id, ContentKind $kind, ContentLanguage $language): Response
    {
        if (!Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
            return AdminController::error(400);
        }
        $draft = $this->pages->draft($id, $kind, $language);

        return $draft === null ? AdminController::error(404) : new JsonResponse([
            'draft' => $draft,
            'csrf' => $this->csrf->getToken(self::SCOPE . ':' . $language->value)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function edit(
        array $input,
        string $id,
        string $actor,
        ContentKind $kind,
        ContentLanguage $language,
    ): Response {
        $terms = $this->classification($input, $kind);
        $blocks = $this->blocks($input);
        $seo = $this->seo($input);
        $revision = $input['revision'] ?? null;
        $title = $input['title'] ?? null;
        $body = $input['body'] ?? null;
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || count($input) !== 3
            || !is_string($revision) || !Uuid::isValid($revision, Uuid::FORMAT_RFC_4122)
            || !is_string($title) || !is_string($body)
        ) {
            return AdminController::error(400);
        }

        $updated = $this->pages->edit($id, $revision, $title, $body, $actor, $kind, $terms, $blocks, $seo, $language);

        return match ($updated) {
            true => new Response(null, 204, AdminController::HEADERS),
            false => AdminController::error(409),
            null => AdminController::error(404),
        };
    }

    private function list(Request $request, ContentKind $kind, ContentLanguage $language): Response
    {
        $before = $request->query->all()['before'] ?? '';
        $trash = $request->query->all()['trash'] ?? '0';
        if (
            !is_string($before) || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))
            || !in_array($trash, ['0', '1'], true)
        ) {
            return AdminController::error(400);
        }
        $rows = $this->pages->list($before, $trash === '1', $kind, $language);
        $page = array_slice($rows, 0, 50);

        return new JsonResponse([
            'pages' => $page,
            'before' => count($rows) > 50 ? $page[49]['id'] : null,
            'csrf' => $this->csrf->getToken(self::SCOPE . ':' . $language->value)->getValue(),
            'previewCsrf' => $this->csrf->getToken(self::LIVE_PREVIEW_SCOPE . ':' . $language->value)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function trash(
        array $input,
        string $id,
        string $actor,
        ContentKind $kind,
        ContentLanguage $language,
    ): Response {
        $revision = $input['revision'] ?? null;
        $trashed = $input['trashed'] ?? null;
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || count($input) !== 2
            || !is_string($revision) || !Uuid::isValid($revision, Uuid::FORMAT_RFC_4122) || !is_bool($trashed)
        ) {
            return AdminController::error(400);
        }

        return match ($this->pages->setTrashed($id, $revision, $actor, $trashed, $kind, $language)) {
            true => new Response(null, 204, AdminController::HEADERS),
            false => AdminController::error(409),
            null => AdminController::error(404),
        };
    }

    /** @param array<array-key, mixed> $input */
    private function create(array $input, string $actor, ContentKind $kind, ContentLanguage $language): Response
    {
        $terms = $this->classification($input, $kind);
        $blocks = $this->blocks($input);
        $seo = $this->seo($input);
        $slug = $input['slug'] ?? null;
        $title = $input['title'] ?? null;
        $body = $input['body'] ?? null;
        $translationOf = $input['translationOf'] ?? null;
        unset($input['translationOf']);
        if (
            count($input) !== 3 || !is_string($slug) || !is_string($title) || !is_string($body)
            || ($translationOf !== null
                && (!is_string($translationOf) || !Uuid::isValid($translationOf, Uuid::FORMAT_RFC_4122)))
        ) {
            return AdminController::error(400);
        }

        return new JsonResponse([
            'id' => $this->pages->create(
                new PageDraft($slug, $title, $body),
                $actor,
                $kind,
                $terms,
                $blocks,
                $seo,
                $language,
                $translationOf,
            ),
        ], 201, AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function seo(array &$input): ?SeoFields
    {
        if (!array_key_exists('seo', $input)) {
            return null;
        }
        $seo = SeoFields::parse($input['seo']);
        unset($input['seo']);

        return $seo;
    }

    /** @param array<array-key, mixed> $input */
    private function blocks(array &$input): ?ContentBlocks
    {
        if (!array_key_exists('blocks', $input)) {
            return null;
        }
        $blocks = new ContentBlocks($input['blocks']);
        unset($input['blocks']);

        return $blocks;
    }

    /** @param array<array-key, mixed> $input */
    private function classification(array &$input, ContentKind $kind): ?PostTerms
    {
        if (!array_key_exists('category', $input) && !array_key_exists('tags', $input)) {
            return null;
        }
        $category = $input['category'] ?? null;
        $tags = $input['tags'] ?? null;
        if ($kind !== ContentKind::Post || !is_string($category) || !is_string($tags)) {
            throw new InvalidArgumentException('Invalid post classification.');
        }
        unset($input['category'], $input['tags']);

        return new PostTerms($category, $tags);
    }

    /** @param array<array-key, mixed> $input */
    private function publish(array $input, string $id, ContentKind $kind, ContentLanguage $language): Response
    {
        $revision = $input['revision'] ?? null;
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || count($input) !== 1
            || !is_string($revision) || !Uuid::isValid($revision, Uuid::FORMAT_RFC_4122)
        ) {
            return AdminController::error(400);
        }

        return $this->pages->publish($id, $revision, $kind, $language)
            ? new Response(null, 204, AdminController::HEADERS)
            : AdminController::error(404);
    }
}
