<?php
declare(strict_types=1);

/** Factory-created representative bots are stored separately from legacy botsaz rows. */
function yazid_factory_admin_table_ready(PDO $pdo): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute(['yazid_bot_instances']);
    return (int) $stmt->fetchColumn() === 1;
}

function yazid_factory_admin_list(PDO $pdo, string $agentId): array
{
    if (!yazid_factory_admin_table_ready($pdo)) return [];
    $stmt = $pdo->prepare("SELECT id, bot_id, bot_username, admin_id, db_name, folder, webhook_secret, status, created_at FROM yazid_bot_instances WHERE admin_id = ? ORDER BY id DESC");
    $stmt->execute([$agentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function yazid_factory_admin_get(PDO $pdo, int $rowId, string $agentId): ?array
{
    if (!yazid_factory_admin_table_ready($pdo)) return null;
    $stmt = $pdo->prepare("SELECT * FROM yazid_bot_instances WHERE id = ? AND admin_id = ? LIMIT 1");
    $stmt->execute([$rowId, $agentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function yazid_factory_admin_decrypt_token(string $encoded, string $apiKey): string
{
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('توکن رمزنگاری‌شده ربات معتبر نیست.');
    $key = hash('sha256', $apiKey . '|YAZID-BOT-FACTORY-V1', true);
    $token = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if (!is_string($token) || $token === '') throw new RuntimeException('رمزگشایی توکن ربات ناموفق بود.');
    return $token;
}

function yazid_factory_admin_validate_row(array $row): array
{
    $botId = (string) ($row['bot_id'] ?? '');
    $folder = (string) ($row['folder'] ?? '');
    $dbName = (string) ($row['db_name'] ?? '');
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId)
        || $folder !== 'bots/y' . $botId
        || $dbName !== 'yazid_bot_' . $botId) {
        throw new RuntimeException('ساختار ربات مستقل معتبر نیست؛ برای جلوگیری از حذف اشتباه عملیات متوقف شد.');
    }
    return [$botId, $folder, $dbName];
}

function yazid_factory_admin_delete(PDO $pdo, array $row, string $apiKey): void
{
    [$botId, $folder] = yazid_factory_admin_validate_row($row);
    $token = yazid_factory_admin_decrypt_token((string) ($row['token_cipher'] ?? ''), $apiKey);
    $root = dirname(__DIR__);
    $target = $root . '/' . $folder;
    $expectedParent = realpath($root . '/bots');
    if ($expectedParent === false || (is_link($target)) || (is_dir($target) && realpath($target) !== $expectedParent . '/y' . $botId)) {
        throw new RuntimeException('مسیر فایل‌های ربات امن نیست؛ حذف متوقف شد.');
    }

    $pdo->prepare("UPDATE yazid_bot_instances SET status = 'deleting' WHERE id = ?")->execute([(int) $row['id']]);
    telegram('deleteWebhook', ['drop_pending_updates' => true], $token);

    $pipes = [];
    $process = proc_open(['/usr/bin/sudo', '-n', '/usr/local/sbin/yazid-db-helper'], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) throw new RuntimeException('اجرای ابزار حذف دیتابیس اختصاصی ناموفق بود.');
    fwrite($pipes[0], json_encode(['action' => 'delete', 'bot_id' => $botId], JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 40);
    stream_set_timeout($pipes[2], 40);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !str_contains((string) $stdout, 'YAZID_DB_')) {
        error_log('YAZID factory bot deletion helper failed: ' . trim((string) $stderr));
        throw new RuntimeException('حذف دیتابیس اختصاصی انجام نشد؛ ربات برای جلوگیری از حذف ناقص در وضعیت درحال‌حذف باقی ماند.');
    }

    if (is_dir($target)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) {
                if (!@rmdir($path)) throw new RuntimeException('پاک‌سازی پوشه‌های ربات کامل نشد.');
            } elseif (!@unlink($path)) {
                throw new RuntimeException('پاک‌سازی فایل‌های ربات کامل نشد.');
            }
        }
        if (!@rmdir($target)) throw new RuntimeException('پوشه ربات حذف نشد.');
    }
    $pdo->prepare('DELETE FROM yazid_bot_instances WHERE id = ?')->execute([(int) $row['id']]);
}
