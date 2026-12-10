<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;

ini_set('zend.exception_ignore_args', '1');
require dirname(__DIR__, 2) . '/vendor/autoload.php';

function seed(Connection $db, DatabaseConfig $config, int $size): void
{
    $items = $config->table('content_items');
    $translations = $config->table('content_translations');
    $revisions = $config->table('content_revisions');
    $terms = $config->table('content_terms');
    $links = $config->table('content_revision_terms');
    $media = $config->table('media_assets');
    $blocks = $config->table('content_revision_blocks');
    $trash = $config->table('content_trash');

    $digits = $config->table('digits');
    $db->executeStatement("CREATE TABLE $digits (n INT PRIMARY KEY)");
    $db->executeStatement("INSERT INTO $digits VALUES (0),(1),(2),(3),(4),(5),(6),(7),(8),(9)");
    $db->executeStatement('CREATE TEMPORARY TABLE numbers (n INT PRIMARY KEY)');
    $db->executeStatement(
        "INSERT INTO numbers SELECT 1+a.n+10*b.n+100*c.n+1000*d.n+10000*e.n
         FROM $digits a CROSS JOIN $digits b CROSS JOIN $digits c CROSS JOIN $digits d CROSS JOIN $digits e"
    );
    $actor = "'00000000-0000-4000-8000-000000000001'";
    $now = "'2026-01-01 00:00:00'";
    $db->executeStatement(
        "INSERT INTO $items (id, public_id, content_type, author, created_at)
         SELECT n, CONCAT('00000000-0000-7000-8000-', LPAD(n,12,'0')),
           IF(MOD(n,5)=0,'page','post'), $actor, $now FROM numbers WHERE n<=?",
        [$size],
    );
    $db->executeStatement(
        "INSERT INTO $translations (id,item_id,locale,slug)
         SELECT n*2,n,'en',CONCAT('content-',n) FROM numbers WHERE n<=?",
        [$size],
    );
    $db->executeStatement(
        "INSERT INTO $translations (id,item_id,locale,slug)
         SELECT n*2+1,n,'de',CONCAT('inhalt-',n) FROM numbers WHERE n<=? AND MOD(n,4)=0",
        [$size],
    );
    $db->executeStatement(
        "INSERT INTO $revisions (id,translation_id,public_id,author,title,body,created_at)
         SELECT t.id*3+versions.n,t.id,CONCAT('00000000-0000-7000-8001-',LPAD(t.id*3+versions.n,12,'0')),
           $actor,CONCAT('Revision ',versions.n,' for ',t.slug),REPEAT('Fixture body. ',24),$now
         FROM $translations t CROSS JOIN $digits versions WHERE versions.n BETWEEN 0 AND 2"
    );
    $db->executeStatement(
        "UPDATE $translations SET draft_revision_id=id*3+2,
         published_revision_id=IF(MOD(item_id,11)=0,NULL,id*3+1)"
    );
    $db->executeStatement(
        "INSERT INTO $trash (translation_id,actor,trashed_at)
         SELECT id,$actor,$now FROM $translations WHERE MOD(item_id,19)=0"
    );
    $db->executeStatement(
        "INSERT INTO $terms (id,taxonomy,slug) SELECT n,'category',CONCAT('category-',n) FROM numbers WHERE n<=7"
    );
    $db->executeStatement(
        "INSERT INTO $terms (id,taxonomy,slug) SELECT n+7,'tag',CONCAT('tag-',n) FROM numbers WHERE n<=17"
    );
    $db->executeStatement(
        "INSERT INTO $links (revision_id,term_id)
         SELECT id,1+MOD(translation_id DIV 2,7) FROM $revisions
         UNION ALL SELECT id,8+MOD(translation_id DIV 2,17) FROM $revisions"
    );
    $db->executeStatement(
        "INSERT INTO $media (id,public_id,actor,mime,checksum,byte_size,width,height,alt,created_at)
         SELECT n,CONCAT('00000000-0000-7000-8002-',LPAD(n,12,'0')),$actor,
           'image/png',REPEAT('0',64),1024,640,480,CONCAT('Fixture image ',n),$now
         FROM numbers WHERE n<=1000"
    );
    $db->executeStatement(
        "INSERT INTO $blocks (revision_id,block_order,kind,text_value,asset_id)
         SELECT r.id,d.n,'paragraph','Fixture paragraph',NULL
         FROM $revisions r CROSS JOIN $digits d WHERE d.n<5"
    );
    $db->executeStatement(
        "INSERT INTO $blocks (revision_id,block_order,kind,text_value,asset_id)
         SELECT id,5,'image',NULL,1+MOD(id,1000) FROM $revisions WHERE MOD(translation_id DIV 2,3)<>0
         UNION ALL SELECT id,6,'image',NULL,1+MOD(id+1,1000) FROM $revisions WHERE MOD(translation_id DIV 2,5)=1
             AND MOD(translation_id DIV 2,3)<>0"
    );
    $db->executeStatement("DROP TABLE $digits");
}

/** @param Closure(): array<mixed> $fetch */
function sample(Closure $fetch, int $observations, int $warmups): array
{
    for ($index = 0; $index < $warmups; ++$index) {
        $fetch();
    }
    memory_reset_peak_usage();
    $start = getrusage();
    $times = [];
    for ($index = 0; $index < $observations; ++$index) {
        $time = hrtime(true);
        $fetch();
        $times[] = (hrtime(true) - $time) / 1e6;
    }
    $end = getrusage();
    $ordered = $times;
    sort($ordered);
    $cpu = static fn (string $mode): float => 1000 * ($end["ru_$mode.tv_sec"] - $start["ru_$mode.tv_sec"])
        + ($end["ru_$mode.tv_usec"] - $start["ru_$mode.tv_usec"]) / 1000;

    return [
        'p50_ms' => $ordered[(int) ceil(0.50 * $observations) - 1],
        'p95_ms' => $ordered[(int) ceil(0.95 * $observations) - 1],
        'observations' => $observations, 'warmups' => $warmups,
        'client_cpu_ms' => $cpu('utime') + $cpu('stime'),
        'client_peak_bytes' => memory_get_peak_usage(),
        'samples_ms' => $times,
    ];
}

function output(array $record): void
{
    echo json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
}

try {
    $root = dirname(__DIR__, 2);
    $config = DatabaseConfig::fromEnvironment();
    $size = (int) ($argv[1] ?? 0);
    $mode = $argv[2] ?? '';
    $only = $argv[3] ?? '';
    $observations = (int) ($argv[4] ?? 100);
    $warmups = (int) ($argv[5] ?? 10);
    if (
        $config->host !== '127.0.0.1' || $config->name !== 'dusk_test' || $config->user !== 'dusk_test'
        || !preg_match('/\Abench_[a-z0-9]+_\z/', $config->prefix)
        || !in_array($size, [1000, 10000, 100000], true) || !in_array($mode, ['seed', 'measure'], true)
        || $observations < 1 || $observations > 1000 || $warmups < 0 || $warmups > 100
    ) {
        throw new InvalidArgumentException();
    }

    $db = DatabaseConnection::open($config);
    if ($mode === 'seed') {
        if ($db->createSchemaManager()->tablesExist([$config->table('content_items')])) {
            throw new InvalidArgumentException();
        }
        new MigrationRunner()->migrateRegistered($config, $root . '/migrations/versions.php');
        seed($db, $config, $size);
    }

    $schema = $db->createSchemaManager();
    $indexes = [];
    foreach (
        ['content_items','content_translations','content_revisions','content_revision_blocks',
        'content_revision_terms','content_terms','media_assets','content_trash'] as $table
    ) {
        $indexes[$table] = array_map(
            static fn ($index) => $index->getColumns(),
            $schema->listTableIndexes($config->table($table))
        );
    }
    $items = (int) $db->fetchOne('SELECT COUNT(*) FROM ' . $config->table('content_items'));
    if ($items !== $size) {
        throw new RuntimeException();
    }
    output([
        'engine' => $db->fetchOne('SELECT VERSION()'), 'php' => PHP_VERSION,
        'items' => $items,
        'buffer_pool_bytes' => $db->fetchOne('SELECT @@innodb_buffer_pool_size'), 'indexes' => $indexes,
    ]);
    if ($mode === 'seed') {
        exit(0);
    }

    $pages = new Pages(new DatabaseConfigFile($root));
    // Extract the production statement without maintaining a second SQL implementation.
    $source = is_file($root . '/src/Content/Infrastructure/PublishedPostQuery.php')
        ? $root . '/src/Content/Infrastructure/PublishedPostQuery.php'
        : $root . '/src/Content/Infrastructure/Pages.php';
    if (
        !preg_match(
            '/"(SELECT (?:i\.public_id id, t\.slug|p\.public_id id, p\.slug), r\.title, LEFT[^"]*)"/s',
            (string) file_get_contents($source),
            $match
        )
    ) {
        throw new RuntimeException();
    }
    $names = ['items' => 'content_items', 'translations' => 'content_translations', 'revisions' => 'content_revisions',
        'trash' => 'content_trash', 'links' => 'content_revision_terms', 'terms' => 'content_terms',
        'blocks' => 'content_revision_blocks', 'assets' => 'media_assets'];
    $tableMap = [];
    foreach ($names as $variable => $table) {
        $tableMap['$' . $variable] = $config->table($table);
    }
    $sql = strtr($match[1], $tableMap);
    $maria = stripos((string) $db->fetchOne('SELECT VERSION()'), 'mariadb') !== false;
    $cursor = sprintf('00000000-0000-7000-8000-%012d', intdiv($size, 2));
    $workloads = [
        'first' => ['', '', '', ContentLanguage::English],
        'cursor' => [$cursor, '', '', ContentLanguage::English],
        'category' => ['', 'category-3', '', ContentLanguage::English],
        'tag' => ['', '', 'tag-4', ContentLanguage::English],
        'both' => ['', 'category-3', 'tag-4', ContentLanguage::English],
        'german' => ['', '', '', ContentLanguage::German],
    ];
    if ($only !== '' && !array_key_exists($only, $workloads)) {
        throw new InvalidArgumentException();
    }
    foreach ($workloads as $name => [$before, $category, $tag, $language]) {
        if ($only !== '' && $only !== $name) {
            continue;
        }
        $params = ['post', $language->value, $before === '' ? '~' : $before,
            $category === '' ? 0 : 1, $category, $tag === '' ? 0 : 1, $tag];
        $fetch = static fn () => $pages->publishedPosts($before, $category, $tag, $language);
        $data = $fetch();
        output([
            'case' => $name, 'rows' => count($data), 'result_digest' => hash('sha256', serialize($data)),
            'sql_digest' => hash('sha256', preg_replace('/\s+/', ' ', $sql) ?? ''),
            'plan' => json_decode((string) $db->fetchOne('EXPLAIN FORMAT=JSON ' . $sql, $params), true),
            'execution' => $db->fetchOne(($maria ? 'ANALYZE FORMAT=JSON ' : 'EXPLAIN ANALYZE ') . $sql, $params),
        ] + sample($fetch, $observations, $warmups));
    }
} catch (Throwable) {
    fwrite(STDERR, "Benchmark failed. Use an isolated loopback dusk_test database and a fresh benchmark prefix.\n");
    exit(1);
}
