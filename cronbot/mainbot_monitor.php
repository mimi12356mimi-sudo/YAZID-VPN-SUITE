<?php
declare(strict_types=1);
chdir(__DIR__);
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/function.php';
require_once dirname(__DIR__) . '/botapi.php';
require_once __DIR__ . '/secure_backup_lib.php';

$pdo->exec("CREATE TABLE IF NOT EXISTS yazid_mainbot_health (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    invalid_token_alerted TINYINT(1) NOT NULL DEFAULT 0,
    last_checked_at DATETIME NULL,
    last_error TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$check = telegram('getMe', [], $APIKEY);
if (!empty($check['ok'])) {
    $pdo->exec("INSERT INTO yazid_mainbot_health (id, invalid_token_alerted, last_checked_at, last_error)
        VALUES (1, 0, NOW(), NULL)
        ON DUPLICATE KEY UPDATE invalid_token_alerted=0, last_checked_at=NOW(), last_error=NULL");
    return;
}
if ((int)($check['error_code'] ?? 0) !== 401) {
    $stmt = $pdo->prepare("INSERT INTO yazid_mainbot_health (id, last_checked_at, last_error)
        VALUES (1, NOW(), ?) ON DUPLICATE KEY UPDATE last_checked_at=NOW(), last_error=VALUES(last_error)");
    $stmt->execute([mb_substr((string)($check['description'] ?? 'Telegram API unavailable'), 0, 1000)]);
    return;
}
$state = $pdo->query('SELECT invalid_token_alerted FROM yazid_mainbot_health WHERE id=1')->fetchColumn();
if ((int)$state === 1) return;
$sent = yazid_secure_backup_send('YAZID emergency MAIN BOT backup', 'Main bot token returned Telegram HTTP 401: ' . (string)($check['description'] ?? 'Unauthorized'));
if ($sent) {
    $pdo->exec("INSERT INTO yazid_mainbot_health (id, invalid_token_alerted, last_checked_at, last_error)
        VALUES (1, 1, NOW(), 'Main bot token invalid (401)')
        ON DUPLICATE KEY UPDATE invalid_token_alerted=1, last_checked_at=NOW(), last_error=VALUES(last_error)");
}
