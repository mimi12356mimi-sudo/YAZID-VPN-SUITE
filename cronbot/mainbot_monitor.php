<?php
declare(strict_types=1);
chdir(__DIR__);
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/function.php';
require_once dirname(__DIR__) . '/botapi.php';
require_once __DIR__ . '/secure_backup_lib.php';

function yazid_monitor_factory_token(string $cipher, string $mainToken): ?string
{
    $raw = base64_decode($cipher, true);
    if ($raw === false || strlen($raw) < 29) return null;
    $key = hash('sha256', $mainToken . '|YAZID-BOT-FACTORY-V1', true);
    $token = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return is_string($token) && $token !== '' ? $token : null;
}

// Monitor the main bot. Only a definitive 401 triggers immediate emergency backup.
$pdo->exec("CREATE TABLE IF NOT EXISTS yazid_mainbot_health (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    invalid_token_alerted TINYINT(1) NOT NULL DEFAULT 0,
    last_checked_at DATETIME NULL,
    last_error TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$mainCheck = telegram('getMe', [], $APIKEY);
if (!empty($mainCheck['ok'])) {
    $pdo->exec("INSERT INTO yazid_mainbot_health (id, invalid_token_alerted, last_checked_at, last_error)
        VALUES (1, 0, NOW(), NULL)
        ON DUPLICATE KEY UPDATE invalid_token_alerted=0, last_checked_at=NOW(), last_error=NULL");
} elseif ((int)($mainCheck['error_code'] ?? 0) === 401) {
    $already = (int)$pdo->query('SELECT invalid_token_alerted FROM yazid_mainbot_health WHERE id=1')->fetchColumn();
    if ($already === 0) {
        $sent = yazid_secure_backup_send('YAZID emergency MAIN BOT backup', 'Main bot token returned Telegram HTTP 401: ' . (string)($mainCheck['description'] ?? 'Unauthorized'));
        if ($sent) {
            $pdo->exec("INSERT INTO yazid_mainbot_health (id, invalid_token_alerted, last_checked_at, last_error)
                VALUES (1, 1, NOW(), 'Main bot token invalid (401)')
                ON DUPLICATE KEY UPDATE invalid_token_alerted=1, last_checked_at=NOW(), last_error=VALUES(last_error)");
        }
    }
} else {
    $stmt = $pdo->prepare("INSERT INTO yazid_mainbot_health (id, last_checked_at, last_error)
        VALUES (1, NOW(), ?) ON DUPLICATE KEY UPDATE last_checked_at=NOW(), last_error=VALUES(last_error)");
    $stmt->execute([mb_substr((string)($mainCheck['description'] ?? 'Telegram API unavailable'), 0, 1000)]);
}

// Factory-created standalone bots have their own DBs and tokens; monitor them
// from the parent so an invalid child token cannot disable its own alert path.
$pdo->exec("CREATE TABLE IF NOT EXISTS yazid_factorybot_health (
    bot_id BIGINT NOT NULL PRIMARY KEY,
    failure_count INT NOT NULL DEFAULT 0,
    backup_sent TINYINT(1) NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    last_checked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$factoryBots = [];
try {
    $factoryBots = $pdo->query("SELECT bot_id, bot_username, folder, token_cipher, webhook_secret
        FROM yazid_bot_instances WHERE status='active'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('YAZID factory bot monitor could not read instances: ' . $e->getMessage());
}
foreach ($factoryBots as $bot) {
    $botId = (string)($bot['bot_id'] ?? '');
    $username = (string)($bot['bot_username'] ?? '');
    $folder = (string)($bot['folder'] ?? '');
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || $folder !== 'bots/y' . $botId) continue;
    $token = yazid_monitor_factory_token((string)($bot['token_cipher'] ?? ''), (string)$APIKEY);
    if ($token === null) continue;

    $failure = '';
    $me = telegram('getMe', [], $token);
    $definitiveTokenFailure = empty($me['ok']) && (int)($me['error_code'] ?? 0) === 401;
    if ($definitiveTokenFailure) {
        $failure = 'توکن ربات کارخانه‌ای نامعتبر یا باطل شده است (HTTP 401).';
    } elseif (empty($me['ok'])) {
        continue; // network/API errors are not evidence of a broken bot
    } else {
        $webhook = telegram('getWebhookInfo', [], $token);
        if (empty($webhook['ok'])) {
            if ((int)($webhook['error_code'] ?? 0) === 401) {
                $failure = 'توکن ربات کارخانه‌ای نامعتبر است (HTTP 401).';
                $definitiveTokenFailure = true;
            } else continue;
        } else {
            $expected = 'https://' . $domainhosts . '/' . $folder . '/index.php?secret=' . (string)($bot['webhook_secret'] ?? '');
            $actual = (string)($webhook['result']['url'] ?? '');
            $lastErrorDate = (int)($webhook['result']['last_error_date'] ?? 0);
            $lastError = (string)($webhook['result']['last_error_message'] ?? '');
            if (!is_dir(dirname(__DIR__) . '/' . $folder)) $failure = 'پوشه فایل‌های ربات کارخانه‌ای پیدا نشد.';
            elseif ($actual !== $expected) $failure = 'وبهوک ربات کارخانه‌ای حذف شده یا تغییر کرده است.';
            elseif ($lastErrorDate >= time() - 900 && $lastError !== '') $failure = 'خطای تازه وبهوک: ' . $lastError;
        }
    }

    if ($failure === '') {
        $stmt = $pdo->prepare("INSERT INTO yazid_factorybot_health (bot_id, failure_count, backup_sent, last_error, last_checked_at)
            VALUES (?, 0, 0, NULL, NOW()) ON DUPLICATE KEY UPDATE failure_count=0, backup_sent=0, last_error=NULL, last_checked_at=NOW()");
        $stmt->execute([$botId]);
        continue;
    }
    $stmt = $pdo->prepare("INSERT INTO yazid_factorybot_health (bot_id, failure_count, backup_sent, last_error, last_checked_at)
        VALUES (?, 1, 0, ?, NOW()) ON DUPLICATE KEY UPDATE failure_count=failure_count+1, last_error=VALUES(last_error), last_checked_at=NOW()");
    $stmt->execute([$botId, $failure]);
    $stateStmt = $pdo->prepare('SELECT failure_count, backup_sent FROM yazid_factorybot_health WHERE bot_id=?');
    $stateStmt->execute([$botId]);
    $state = $stateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if (!$definitiveTokenFailure && (int)($state['failure_count'] ?? 0) < 3) continue;
    if ((int)($state['backup_sent'] ?? 0) !== 0) continue;

    $backupSent = yazid_secure_backup_send(
        'YAZID emergency factory bot backup @' . $username,
        $failure,
        [dirname(__DIR__) . '/' . $folder]
    );
    if ($backupSent) {
        $pdo->prepare('UPDATE yazid_factorybot_health SET backup_sent=1 WHERE bot_id=?')->execute([$botId]);
    }
}
