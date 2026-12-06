<?php
declare(strict_types=1);

require_once __DIR__ . '/factory_telegram_lib.php';
require_once __DIR__ . '/factory_customizations.php';

/**
 * Provision a customer-owned, standalone YAZID bot.
 *
 * This is deliberately separate from ybf_create(), which provisions reseller
 * bots from vpnbot/Default and enforces reseller-specific limits.
 */
function yazid_factory_standalone_create(PDO $parentPdo, string $token, string $customerTelegramId): array
{
    global $dbhost, $dbname, $domainhosts;

    if (!preg_match('/^[1-9]\\d{4,19}$/', $customerTelegramId)) {
        throw new InvalidArgumentException('شناسه تلگرام مشتری معتبر نیست.');
    }
    if (!preg_match('/^\\d{5,15}:[A-Za-z0-9_-]{20,}$/', $token)) {
        throw new InvalidArgumentException('فرمت توکن BotFather معتبر نیست.');
    }
    if (!isset($dbhost, $dbname, $domainhosts)
        || !preg_match('/^[A-Za-z0-9_]{1,64}$/', (string) $dbname)
        || !filter_var('https://' . (string) $domainhosts, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('تنظیمات اصلی YAZID برای ساخت ربات کامل نیست.');
    }

    $me = ybf_telegram('getMe', [], $token);
    if (empty($me['ok']) || empty($me['result']['id']) || empty($me['result']['username'])) {
        throw new RuntimeException('توکن به تلگرام وصل نشد؛ توکن صحیح BotFather را وارد کن.');
    }
    $botId = (string) $me['result']['id'];
    $username = preg_replace('/[^A-Za-z0-9_]/', '', (string) $me['result']['username']);
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || $username === '') {
        throw new RuntimeException('مشخصات ربات دریافتی از تلگرام معتبر نیست.');
    }

    $root = dirname(__DIR__);
    $folder = 'bots/y' . $botId;
    $target = $root . '/' . $folder;
    if (file_exists($target) || is_link($target)) {
        throw new RuntimeException('پوشه مقصد از قبل وجود دارد؛ برای جلوگیری از حذف اطلاعات متوقف شد.');
    }

    $parentPdo->exec("CREATE TABLE IF NOT EXISTS yazid_bot_instances (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        bot_id BIGINT NOT NULL UNIQUE,
        bot_username VARCHAR(191) NOT NULL,
        admin_id BIGINT NOT NULL,
        db_name VARCHAR(64) NOT NULL UNIQUE,
        folder VARCHAR(191) NOT NULL,
        token_cipher MEDIUMTEXT NOT NULL,
        webhook_secret VARCHAR(128) NOT NULL DEFAULT '',
        status VARCHAR(16) NOT NULL DEFAULT 'active',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $duplicate = $parentPdo->prepare('SELECT id FROM yazid_bot_instances WHERE bot_id = ? LIMIT 1');
    $duplicate->execute([$botId]);
    if ($duplicate->fetchColumn()) {
        throw new RuntimeException('این ربات قبلاً در YAZID ثبت شده است.');
    }

    $dbName = 'yazid_bot_' . $botId;
    $dbUser = 'yzb_' . $botId;
    $dbPassword = bin2hex(random_bytes(32));
    $parentPdo->beginTransaction();
    try {
        $insert = $parentPdo->prepare("INSERT INTO yazid_bot_instances
            (bot_id, bot_username, admin_id, db_name, folder, token_cipher, webhook_secret, status)
            VALUES (?, ?, ?, ?, ?, ?, '', 'provisioning')");
        $insert->execute([(int) $botId, $username, $customerTelegramId, $dbName, $folder, ybf_encrypt($token)]);
        $parentPdo->commit();
        $instanceId = (int) $parentPdo->lastInsertId();
    } catch (Throwable $error) {
        if ($parentPdo->inTransaction()) $parentPdo->rollBack();
        throw $error;
    }

    $databaseCreated = false;
    $folderCreated = false;
    $webhookSet = false;
    try {
        ybf_db_helper(['action' => 'create', 'bot_id' => $botId, 'password' => $dbPassword]);
        $databaseCreated = true;

        ybf_copy_tree($root, $target);
        $folderCreated = true;
        foreach (['index.php', 'function.php', 'botapi.php', 'config.php', 'db/tables.php', 'panel/factory_child_init.php'] as $required) {
            if (!is_file($target . '/' . $required)) {
                if ($required === 'config.php') continue;
                throw new RuntimeException('فایل ضروری نسخه اختصاصی موجود نیست: ' . $required);
            }
        }

        ybf_write_config(
            $target . '/config.php',
            (string) $dbhost,
            $dbName,
            $dbUser,
            $dbPassword,
            $token,
            $customerTelegramId,
            (string) $domainhosts,
            $username,
            (string) $dbname
        );

        $php = ybf_php_cli();
        $command = [$php, $target . '/panel/factory_child_init.php'];
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $target);
        if (!is_resource($process)) throw new RuntimeException('اجرای مقداردهی اولیه ربات جدید ناموفق بود.');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0 || !str_contains((string) $stdout, 'YAZID_CHILD_INIT_OK')) {
            error_log('YAZID standalone child init failed: ' . trim((string) $stderr));
            throw new RuntimeException('ساخت جداول ربات اختصاصی ناموفق بود.');
        }

        $childPdo = yazid_factory_open_child_pdo($target . '/config.php');
        yazid_factory_copy_customizations($parentPdo, $childPdo);
        $secretStmt = $childPdo->prepare("SELECT value FROM config WHERE scope = 'setting' AND name = 'webhook_secret' LIMIT 1");
        $secretStmt->execute();
        $webhookSecret = (string) $secretStmt->fetchColumn();
        if (!preg_match('/^[a-f0-9]{64}$/', $webhookSecret)) {
            throw new RuntimeException('کلید وب‌هوک ربات اختصاصی معتبر نیست.');
        }

        $hook = ybf_telegram('setWebhook', [
            'url' => 'https://' . $domainhosts . '/' . $folder . '/index.php?secret=' . $webhookSecret,
        ], $token);
        if (empty($hook['ok'])) {
            throw new RuntimeException('ثبت وب‌هوک ربات اختصاصی ناموفق بود: ' . ($hook['description'] ?? 'خطای تلگرام'));
        }
        $webhookSet = true;

        $update = $parentPdo->prepare("UPDATE yazid_bot_instances
            SET webhook_secret = ?, status = 'active' WHERE bot_id = ? AND status = 'provisioning'");
        $update->execute([$webhookSecret, (int) $botId]);
        if ($update->rowCount() !== 1) throw new RuntimeException('ثبت وضعیت نهایی ربات در Factory ناموفق بود.');

        return [
            'instance_id' => $instanceId,
            'bot_id' => $botId,
            'username' => $username,
            'customer_telegram_id' => $customerTelegramId,
            'url' => 'https://t.me/' . $username,
            'status' => 'active',
            'runtime' => 'standalone',
        ];
    } catch (Throwable $error) {
        if ($webhookSet) {
            try { ybf_telegram('deleteWebhook', ['drop_pending_updates' => true], $token); }
            catch (Throwable $ignored) {}
        }
        try {
            $parentPdo->prepare("UPDATE yazid_bot_instances SET status = 'provisioning' WHERE bot_id = ?")
                ->execute([(int) $botId]);
        } catch (Throwable $ignored) {}
        if ($databaseCreated) {
            try { ybf_db_helper(['action' => 'rollback', 'bot_id' => $botId]); }
            catch (Throwable $cleanupError) {
                error_log('YAZID standalone DB rollback failed: ' . $cleanupError->getMessage());
            }
        }
        if ($folderCreated && is_dir($target) && !is_link($target)) ybf_remove_tree($target);
        try { $parentPdo->prepare('DELETE FROM yazid_bot_instances WHERE bot_id = ? AND status = ?')
            ->execute([(int) $botId, 'provisioning']); }
        catch (Throwable $ignored) {}
        throw $error;
    }
}
