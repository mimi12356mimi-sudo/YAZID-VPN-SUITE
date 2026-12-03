<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/function.php';
require_once $root . '/botapi.php';
require_once $root . '/db/Schema.php';

global $pdo, $adminnumber;

try {
    $schema = new Schema($pdo, [
        'adminnumber' => $adminnumber,
        'textbotlang' => static fn() => languagechange(),
    ]);

    // Fresh child DB: create current tables only. Avoid legacy renames/migrations.
    $expectedTables = require $root . '/db/tables.php';
    $schema->applyTables($root . '/db/tables', $expectedTables, true);

    $missing = [];
    foreach ($expectedTables as $table) {
        if (!$schema->tableExists($table)) $missing[] = $table;
    }
    if ($missing) throw new RuntimeException('Missing child tables: ' . implode(', ', $missing));

    $schema->applyIndexes(require $root . '/db/indexes.php', true);

    $secret = bin2hex(random_bytes(32));
    config_set('setting', 'webhook_secret', $secret);
    $stored = (string) (config_all('setting', true)['webhook_secret'] ?? '');
    if (!hash_equals($secret, $stored)) throw new RuntimeException('Webhook secret verification failed');

    $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn();
    if ($adminCount < 1) throw new RuntimeException('Child admin seed was not created');

    echo "YAZID_CHILD_INIT_OK\n";
    echo "TABLES=" . count($expectedTables) . "\n";
    echo "ADMIN_OK\n";
    echo "WEBHOOK_SECRET_OK\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Child initialization failed: ' . $e->getMessage() . "\n");
    exit(1);
}
