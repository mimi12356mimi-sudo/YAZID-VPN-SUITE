<?php
declare(strict_types=1);
ini_set('display_errors', '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$root = dirname(__DIR__);
$host = getenv('YAZID_TEST_DB_HOST') ?: '127.0.0.1';
$db = getenv('YAZID_TEST_DB_NAME') ?: 'yazid_factory_ci';
$user = getenv('YAZID_TEST_DB_USER') ?: 'root';
$pass = getenv('YAZID_TEST_DB_PASS') ?: 'root';
$adminId = '123456789';
$configPath = $root . '/config.php';
$sourceDb = substr(preg_replace('/[^A-Za-z0-9_]/', '', $db), 0, 48) . '_source';
$originalConfig = is_file($configPath) ? file_get_contents($configPath) : null;

$pdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$db}`");

$config = "<?php\n"
    . '$request_exec_timeout = null;' . "\n"
    . '$dbhost = ' . var_export($host, true) . ';' . "\n"
    . '$dbname = ' . var_export($db, true) . ';' . "\n"
    . '$usernamedb = ' . var_export($user, true) . ';' . "\n"
    . '$passworddb = ' . var_export($pass, true) . ';' . "\n"
    . '$APIKEY = ' . var_export('ci-test-token-never-used', true) . ';' . "\n"
    . '$adminnumber = ' . var_export($adminId, true) . ';' . "\n"
    . '$domainhosts = ' . var_export('ci.invalid', true) . ';' . "\n"
    . '$usernamebot = ' . var_export('ci_test_bot', true) . ';' . "\n"
    . '$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];' . "\n"
    . '$pdo = new PDO("mysql:host=$dbhost;dbname=$dbname;charset=utf8mb4", $usernamedb, $passworddb, $options);' . "\n"
    . '$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");' . "\n";

try {
    if (file_put_contents($configPath, $config, LOCK_EX) === false) {
        throw new RuntimeException('Unable to write temporary CI config.php');
    }

    $command = [PHP_BINARY, $root . '/panel/factory_child_init.php'];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Unable to launch child schema initializer');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || !str_contains((string) $stdout, 'YAZID_CHILD_INIT_OK')) {
        throw new RuntimeException("Child schema initialization failed (exit {$exit}): " . trim((string) $stderr . ' ' . (string) $stdout));
    }

    $expectedTables = require $root . '/db/tables.php';
    $actualTables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = " . $pdo->quote($db))->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($expectedTables, $actualTables));
    if ($missing) throw new RuntimeException('Missing tables after child init: ' . implode(', ', $missing));

    $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn();
    if ($adminCount !== 1) throw new RuntimeException("Expected one seeded owner admin; got {$adminCount}");

    $secret = $pdo->query("SELECT value FROM config WHERE scope='setting' AND name='webhook_secret'")->fetchColumn();
    if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/', $secret)) {
        throw new RuntimeException('Child webhook secret was not persisted correctly');
    }

    foreach (require $root . '/db/indexes.php' as $index) {
        [$table, $name] = $index;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $stmt->execute([$db, $table, $name]);
        if ((int) $stmt->fetchColumn() < 1) throw new RuntimeException("Missing expected index {$table}.{$name}");
    }

    // Exercise the same recursive text catalog and Premium-button helpers used by the bot.
    require_once $root . '/function.php';
    require_once $root . '/botapi.php';
    require_once $root . '/panel/factory_customizations.php';

    // Legacy web-editor files must migrate into the shared DB map, then reset cleanly.
    $legacyDir = $root . '/lang/override';
    $legacyFile = $legacyDir . '/fa.php';
    $legacyDirCreated = !is_dir($legacyDir);
    if ($legacyDirCreated && !mkdir($legacyDir, 0775, true) && !is_dir($legacyDir)) {
        throw new RuntimeException('Unable to create temporary legacy override directory');
    }
    $legacyOriginal = is_file($legacyFile) ? file_get_contents($legacyFile) : null;
    try {
        file_put_contents($legacyFile, "<?php\nreturn ['users' => ['text_start' => 'Legacy migrated text']];\n", LOCK_EX);
        config_set('setting', 'text_edit', null);
        config_set('setting', 'text_edit_legacy_migrated_fa', null);
        $legacyCatalog = yazid_bottext_catalog('fa');
        if (($legacyCatalog['users.text_start'] ?? '') !== 'Legacy migrated text') {
            throw new RuntimeException('Legacy file override was not migrated into the shared bot text map');
        }
        $migratedMap = json_decode((string) config_get('setting', 'text_edit', ''), true);
        if (($migratedMap['fa']['users']['text_start'] ?? '') !== 'Legacy migrated text') {
            throw new RuntimeException('Migrated legacy text was not persisted in the database');
        }
        yazid_bottext_path_write($migratedMap['fa'], ['users', 'text_start'], null, true);
        if (empty($migratedMap['fa'])) unset($migratedMap['fa']);
        config_set('setting', 'text_edit', empty($migratedMap) ? null : json_encode($migratedMap, JSON_UNESCAPED_UNICODE));
        $resetTexts = require $root . '/lang/fa.php';
        bottext_apply_overrides($resetTexts, 'fa');
        $defaultStart = require $root . '/lang/fa.php';
        if (($resetTexts['users']['text_start'] ?? null) !== ($defaultStart['users']['text_start'] ?? null)) {
            throw new RuntimeException('Reset-to-default was still overridden by the legacy file');
        }
    } finally {
        if ($legacyOriginal === null) @unlink($legacyFile);
        else file_put_contents($legacyFile, $legacyOriginal, LOCK_EX);
        if ($legacyDirCreated) @rmdir($legacyDir);
    }

    // Verify the owner-managed global premium emoji mapping is applied to HTML messages.
    config_set('setting', 'premium_emoji_map', json_encode([[
        'emoji' => '✨',
        'id' => '1234567890123456789',
    ]], JSON_UNESCAPED_UNICODE));
    $mappedPremiumText = yazid_apply_global_premium_emoji_map([
        'parse_mode' => 'HTML',
        'text' => 'خرید ✨ انجام شد',
    ]);
    if (($mappedPremiumText['text'] ?? '') !== 'خرید <tg-emoji emoji-id="1234567890123456789">✨</tg-emoji> انجام شد') {
        throw new RuntimeException('Global premium emoji mapping was not applied to HTML bot messages');
    }
    $buttonMapMarkup = json_encode(['inline_keyboard' => [[['text' => '✨ خرید سرویس', 'callback_data' => 'ci-premium-map']]]], JSON_UNESCAPED_UNICODE);
    $mappedButtonPayload = yazid_apply_global_premium_emoji_map([
        'parse_mode' => 'HTML',
        'reply_markup' => $buttonMapMarkup,
    ]);
    $mappedButtonMarkup = json_decode((string) ($mappedButtonPayload['reply_markup'] ?? ''), true);
    $mappedButton = $mappedButtonMarkup['inline_keyboard'][0][0] ?? [];
    if (($mappedButton['icon_custom_emoji_id'] ?? '') !== '1234567890123456789'
        || ($mappedButton['text'] ?? '') !== 'خرید سرویس'
        || !payloadHasCustomEmoji($mappedButtonPayload)) {
        throw new RuntimeException('Global premium emoji map was not applied to keyboard button labels');
    }
    $buttonFallback = json_decode(stripCustomEmojiFromMarkup($mappedButtonPayload['reply_markup']), true);
    if (isset($buttonFallback['inline_keyboard'][0][0]['icon_custom_emoji_id'])) {
        throw new RuntimeException('Global premium button icon was not removed for Telegram fallback');
    }

    $plainPremiumText = yazid_apply_global_premium_emoji_map([
        'text' => 'خرید ✨ انجام شد',
    ]);
    if (($plainPremiumText['text'] ?? '') !== 'خرید ✨ انجام شد') {
        throw new RuntimeException('Global premium emoji mapping must not corrupt non-HTML messages');
    }
    config_set('setting', 'premium_emoji_map', null);

    $entityText = '🚀⭐ test';
    $entityHtml = yazid_telegram_text_entities_to_html($entityText, [[
        'type' => 'custom_emoji',
        'offset' => 2,
        'length' => 1,
        'custom_emoji_id' => '1234567890123456789',
    ]]);
    $expectedEntityHtml = '🚀<tg-emoji emoji-id="1234567890123456789">⭐</tg-emoji> test';
    if ($entityHtml !== $expectedEntityHtml) {
        throw new RuntimeException('Telegram UTF-16 custom-emoji entity conversion failed');
    }

    $emojiCacheToken = 'yazid-premium-icon-cache-test';
    customEmojiBlocked($emojiCacheToken, true);
    if (!customEmojiBlocked($emojiCacheToken)) {
        throw new RuntimeException('Premium emoji blocked state was not cached');
    }
    customEmojiBlocked($emojiCacheToken, false, true);
    if (customEmojiBlocked($emojiCacheToken)) {
        throw new RuntimeException('Premium emoji retry did not clear the cached block');
    }

    $catalog = yazid_bottext_catalog('fa');
    if (count($catalog) < 100) {
        throw new RuntimeException('Bot text catalog is unexpectedly small; full language catalogue was not loaded');
    }
    if (!isset($catalog['users.text_start']) || !isset($catalog['keyboard.buySubscription'])
        || !isset($catalog['bottext.factory_button']) || !isset($catalog['bottext.premium_icons_home_text'])) {
        throw new RuntimeException('Customer/admin Telegram text keys are missing from the bot editor catalogue');
    }
    foreach (array_keys($catalog) as $catalogKey) {
        if (str_starts_with($catalogKey, 'panel.') || str_starts_with($catalogKey, 'bottext.items.')) {
            throw new RuntimeException('Web-only UI metadata leaked into the Telegram bot text catalogue');
        }
    }

    $nested = [];
    yazid_bottext_path_write($nested, ['Admin', 'nested', 'deepText'], 'Nested text');
    if (($nested['Admin']['nested']['deepText'] ?? null) !== 'Nested text') {
        throw new RuntimeException('Nested bot text override could not be written');
    }
    yazid_bottext_path_write($nested, ['Admin', 'nested', 'deepText'], null, true);
    if (isset($nested['Admin'])) {
        throw new RuntimeException('Nested bot text override could not be reset cleanly');
    }

    $baseText = ['Admin' => ['nested' => ['deepText' => 'Default']]];
    $emojiLabels = [];
    yazid_bottext_apply_tree($baseText, ['Admin' => ['nested' => ['deepText' => '<tg-emoji emoji-id="1234567890123456789">⭐</tg-emoji> Updated']]], $emojiLabels);
    if (($baseText['Admin']['nested']['deepText'] ?? '') === 'Default') {
        throw new RuntimeException('Recursive text overrides were not applied');
    }

    $markup = json_encode([
        'inline_keyboard' => [[
            ['text' => '<tg-emoji emoji-id="1234567890123456789">⭐</tg-emoji> Buy', 'callback_data' => 'ci-inline']
        ]],
        'keyboard' => [[
            ['text' => '<tg-emoji emoji-id="1234567890123456789">⭐</tg-emoji> Contact', 'request_contact' => true]
        ]]
    ], JSON_UNESCAPED_UNICODE);
    $styled = json_decode(applyCustomEmojiToMarkup($markup), true);
    $inlineButton = $styled['inline_keyboard'][0][0] ?? [];
    $replyButton = $styled['keyboard'][0][0] ?? [];
    foreach ([$inlineButton, $replyButton] as $button) {
        if (($button['icon_custom_emoji_id'] ?? '') !== '1234567890123456789') {
            throw new RuntimeException('Premium custom emoji was not converted to a supported button icon');
        }
    }
    if (($inlineButton['text'] ?? '') !== 'Buy' || ($replyButton['text'] ?? '') !== 'Contact') {
        throw new RuntimeException('Premium custom emoji markup was not removed from button labels');
    }
    $fallback = json_decode(stripCustomEmojiFromMarkup($markup), true);
    if (isset($fallback['inline_keyboard'][0][0]['icon_custom_emoji_id']) || isset($fallback['keyboard'][0][0]['icon_custom_emoji_id'])) {
        throw new RuntimeException('Plain-text button fallback retained a Premium-only icon field');
    }

    // Saved icon settings must apply to buttons that do not contain inline <tg-emoji> markup.
    $mappedIdentity = yazidButtonIdentity(['text' => 'Mapped icon button', 'callback_data' => 'ci-mapped-icon'], 'inline');
    config_set('setting', 'button_icons', json_encode([$mappedIdentity => '1234567890123456789'], JSON_UNESCAPED_UNICODE));
    $mappedMarkup = json_encode(['inline_keyboard' => [[['text' => 'Mapped icon button', 'callback_data' => 'ci-mapped-icon']]]], JSON_UNESCAPED_UNICODE);
    if (!payloadHasCustomEmoji(['reply_markup' => $mappedMarkup])) {
        throw new RuntimeException('Saved button icon was not detected as a Premium payload');
    }
    $mappedStyled = json_decode(applyCustomEmojiToMarkup($mappedMarkup), true);
    if (($mappedStyled['inline_keyboard'][0][0]['icon_custom_emoji_id'] ?? '') !== '1234567890123456789') {
        throw new RuntimeException('Saved Premium button icon was not applied');
    }
    $mappedFallback = json_decode(stripCustomEmojiFromMarkup($mappedMarkup), true);
    if (isset($mappedFallback['inline_keyboard'][0][0]['icon_custom_emoji_id'])) {
        throw new RuntimeException('Saved Premium button icon fallback retained a Premium-only field');
    }
    config_set('setting', 'button_icons', null);

    $inlineStyleId = yazidButtonIdentity(['text' => 'Inline style', 'callback_data' => 'ci-style-inline'], 'inline');
    $replyStyleId = yazidButtonIdentity(['text' => 'Reply style', 'request_contact' => true], 'reply');
    config_set('setting', 'button_styles', json_encode([
        $inlineStyleId => 'success',
        $replyStyleId => 'primary',
    ], JSON_UNESCAPED_UNICODE));
    $styleMarkup = json_encode([
        'inline_keyboard' => [[['text' => 'Inline style', 'callback_data' => 'ci-style-inline']]],
        'keyboard' => [[['text' => 'Reply style', 'request_contact' => true]]],
    ], JSON_UNESCAPED_UNICODE);
    $styledMarkup = json_decode(applyDefaultButtonStyleToMarkup($styleMarkup), true);
    if (($styledMarkup['inline_keyboard'][0][0]['style'] ?? '') !== 'success'
        || ($styledMarkup['keyboard'][0][0]['style'] ?? '') !== 'primary') {
        throw new RuntimeException('Per-button styles must apply to both supported inline and reply buttons');
    }
    $catalog = json_decode((string) config_get('setting', 'button_catalog', '{}'), true);
    if (!isset($catalog[$inlineStyleId], $catalog[$replyStyleId])) {
        throw new RuntimeException('Dynamic button catalog did not discover both keyboard types');
    }

    // Factory children inherit only the main bot's presentation settings.
    // Customer records, invoices and wallet data are never part of this copy.
    $pdo->exec("DROP DATABASE IF EXISTS `{$sourceDb}`");
    $pdo->exec("CREATE DATABASE `{$sourceDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $sourcePdo = new PDO("mysql:host={$host};dbname={$sourceDb};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $sourcePdo->exec("CREATE TABLE config (
        scope VARCHAR(20) NOT NULL,
        name VARCHAR(191) NOT NULL,
        value MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        PRIMARY KEY (scope, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $presentation = [
        'text_edit' => '{"fa":{"users":{"text_start":"YAZID custom welcome"}}}',
        'button_icons' => '{"callback:plans":"1234567890123456789"}',
        'button_styles' => '{"callback:plans":"success"}',
        'button_catalog' => '{"callback:plans":{"text":"Plans","keyboard":"inline","seen_at":1}}',
        'premium_emoji_map' => '[{"emoji":"✨","id":"1234567890123456789"}]',
        'panel_appearance' => '{"accent":"#8B5CF6","bg":"#080D1C"}',
    ];
    $sourceInsert = $sourcePdo->prepare("INSERT INTO config (scope,name,value) VALUES ('setting',?,?)");
    foreach ($presentation as $name => $value) $sourceInsert->execute([$name, $value]);
    $copiedCount = yazid_factory_copy_customizations($sourcePdo, $pdo);
    if ($copiedCount !== count($presentation)) {
        throw new RuntimeException("Expected " . count($presentation) . " copied customization rows; got {$copiedCount}");
    }
    $targetSettings = $pdo->query("SELECT name,value FROM config WHERE scope='setting' AND name IN ('text_edit','button_icons','button_styles','button_catalog','premium_emoji_map','panel_appearance')")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($presentation as $name => $value) {
        if (($targetSettings[$name] ?? null) !== $value) {
            throw new RuntimeException("Factory child customization sync failed for {$name}");
        }
    }
    $sourcePdo = null;
    $pdo->exec("DROP DATABASE IF EXISTS `{$sourceDb}`");

    echo "BOT_TEXT_EDITOR_INTEGRATION_OK\n";
    echo "BOT_TEXT_CATALOG_ITEMS=" . count($catalog) . "\n";
    echo "RECURSIVE_TEXT_OVERRIDES_OK\n";
    echo "INLINE_PREMIUM_EMOJI_OK\n";
    echo "FACTORY_CHILD_SCHEMA_INTEGRATION_OK\n";
    echo "TABLES=" . count($expectedTables) . "\n";
    echo "INDEXES=" . count(require $root . '/db/indexes.php') . "\n";
    echo "OWNER_SEED_OK\nWEBHOOK_SECRET_OK\n";
} finally {
    if ($originalConfig === null) @unlink($configPath);
    else file_put_contents($configPath, $originalConfig, LOCK_EX);
    $pdo->exec("DROP DATABASE IF EXISTS `{$sourceDb}`");
    $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
}
