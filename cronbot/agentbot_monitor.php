<?php

chdir(__DIR__);
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/function.php';
require_once dirname(__DIR__) . '/botapi.php';
require_once __DIR__ . '/agentbot_backup_lib.php';

function yazidRunAgentBotMonitor(): void
{
    global $pdo, $domainhosts, $adminnumber;

    $pdo->exec("CREATE TABLE IF NOT EXISTS yazid_agentbot_health (
        id_user VARCHAR(200) NOT NULL PRIMARY KEY,
        failure_count INT NOT NULL DEFAULT 0,
        alert_sent TINYINT(1) NOT NULL DEFAULT 0,
        backup_sent TINYINT(1) NOT NULL DEFAULT 0,
        last_error TEXT NULL,
        last_checked_at DATETIME NULL,
        alerted_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    $healthColumns = $pdo->query('SHOW COLUMNS FROM yazid_agentbot_health')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('backup_sent', $healthColumns, true)) {
        $pdo->exec('ALTER TABLE yazid_agentbot_health ADD COLUMN backup_sent TINYINT(1) NOT NULL DEFAULT 0 AFTER alert_sent');
    }

    $bots = select('botsaz', '*', null, null, 'fetchAll');
    if (!$bots) {
        return;
    }
    
    foreach ($bots as $bot) {
        $idUser = (string) ($bot['id_user'] ?? '');
        $token = (string) ($bot['bot_token'] ?? '');
        $username = (string) ($bot['username'] ?? '');
        if ($idUser === '' || $token === '' || $username === '') {
            continue;
        }
    
        $failure = '';
        $getMe = telegram('getMe', [], $token);
        if (empty($getMe['ok'])) {
            // Only a definitive invalid-token response is treated as bot failure.
            // Network errors and Telegram outages must not trigger false alarms.
            if ((int) ($getMe['error_code'] ?? 0) === 401) {
                $failure = 'توکن ربات توسط تلگرام نامعتبر یا باطل شده است.';
            } else {
                continue;
            }
        } else {
            $secret = (string) ($bot['webhook_secret'] ?? '');
            if ($secret === '') {
                $secretInfo = ensureAgentWebhookSecret($bot);
                $secret = (string) ($secretInfo['secret'] ?? '');
                $bot['webhook_secret'] = $secret;
            }
            $expectedUrl = "https://{$domainhosts}/vpnbot/{$idUser}{$username}/index.php?secret={$secret}";
            $webhook = telegram('getWebhookInfo', [], $token);
            if (empty($webhook['ok'])) {
                if ((int) ($webhook['error_code'] ?? 0) === 401) {
                    $failure = 'توکن ربات دیگر معتبر نیست.';
                } else {
                    continue;
                }
            } else {
                $actualUrl = (string) ($webhook['result']['url'] ?? '');
                $lastErrorDate = (int) ($webhook['result']['last_error_date'] ?? 0);
                $lastErrorMessage = (string) ($webhook['result']['last_error_message'] ?? '');
                $botFolder = dirname(__DIR__) . "/vpnbot/{$idUser}{$username}";
    
                if (!is_dir($botFolder)) {
                    $failure = 'فایل‌های نصب ربات نماینده روی سرور پیدا نشد.';
                } elseif ($actualUrl !== $expectedUrl) {
                    $failure = 'وبهوک ربات حذف شده یا به آدرس دیگری تغییر کرده است.';
                } elseif ($lastErrorDate >= (time() - 900) && $lastErrorMessage !== '') {
                    $failure = 'خطای تازه در دریافت پیام‌های تلگرام: ' . $lastErrorMessage;
                }
            }
        }
    
        if ($failure === '') {
            $stmt = $pdo->prepare("INSERT INTO yazid_agentbot_health
                (id_user, failure_count, alert_sent, backup_sent, last_error, last_checked_at, alerted_at)
                VALUES (:id_user, 0, 0, 0, NULL, NOW(), NULL)
                ON DUPLICATE KEY UPDATE failure_count = 0, alert_sent = 0, backup_sent = 0,
                    last_error = NULL, last_checked_at = NOW(), alerted_at = NULL");
            $stmt->execute([':id_user' => $idUser]);
            continue;
        }
    
        $stmt = $pdo->prepare("INSERT INTO yazid_agentbot_health
            (id_user, failure_count, alert_sent, backup_sent, last_error, last_checked_at)
            VALUES (:id_user, 1, 0, 0, :last_error, NOW())
            ON DUPLICATE KEY UPDATE failure_count = failure_count + 1,
                last_error = VALUES(last_error), last_checked_at = NOW()");
        $stmt->execute([':id_user' => $idUser, ':last_error' => $failure]);
    
        $stateStmt = $pdo->prepare('SELECT failure_count, alert_sent, backup_sent FROM yazid_agentbot_health WHERE id_user = :id_user');
        $stateStmt->execute([':id_user' => $idUser]);
        $state = $stateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
        // A definitive Telegram 401 means the bot token is revoked: back up immediately.
        // Transient webhook/network errors still require three consecutive failed checks.
        $definitiveTokenFailure = mb_strpos($failure, 'توکن') !== false;
        if ((int) ($state['failure_count'] ?? 0) < 3 && !$definitiveTokenFailure) {
            continue;
        }

        if ((int) ($state['backup_sent'] ?? 0) === 0) {
            $backupSent = yazidAgentBotSendRecoveryBackup($bot, $failure);
            if ($backupSent) {
                $pdo->prepare('UPDATE yazid_agentbot_health SET backup_sent = 1, alert_sent = 1, alerted_at = NOW() WHERE id_user = :id_user')
                    ->execute([':id_user' => $idUser]);
            } elseif ((int) ($state['alert_sent'] ?? 0) === 0) {
                $message = "⚠️ <b>اختلال ربات نماینده</b>\n🤖 ربات: @{$username}\n🆔 آیدی نماینده: {$idUser}\n❗ {$failure}\n\nارسال بکاپ ناموفق بود؛ سیستم در بررسی بعدی دوباره تلاش می‌کند.";
                telegram('sendMessage', ['chat_id' => $adminnumber, 'text' => $message, 'parse_mode' => 'HTML']);
                $pdo->prepare('UPDATE yazid_agentbot_health SET alert_sent = 1, alerted_at = NOW() WHERE id_user = :id_user')
                    ->execute([':id_user' => $idUser]);
            }
        }
    }
    
}

yazidRunAgentBotMonitor();
