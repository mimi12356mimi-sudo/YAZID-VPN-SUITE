<?php
declare(strict_types=1);

/** Registry for Telegram-created YAZID reseller bots (not standalone main-bot clones). */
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
    $adminId = (string) ($row['admin_id'] ?? '');
    $username = (string) ($row['bot_username'] ?? '');
    $folder = (string) ($row['folder'] ?? '');
    $dbName = (string) ($row['db_name'] ?? '');
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId)
        || !preg_match('/^[1-9]\\d{4,19}$/', $adminId)
        || !preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)) {
        throw new RuntimeException('مشخصات ربات نمایندگی معتبر نیست.');
    }
    if ($folder === 'vpnbot/' . $adminId . $username && $dbName === 'reseller_' . $botId) {
        return [$botId, $folder, $dbName, 'reseller'];
    }
    if ($folder === 'bots/y' . $botId && $dbName === 'yazid_bot_' . $botId) {
        return [$botId, $folder, $dbName, 'standalone'];
    }
    throw new RuntimeException('ساختار ربات معتبر نیست؛ برای جلوگیری از حذف اشتباه عملیات متوقف شد.');
}

function yazid_factory_admin_delete(PDO $pdo, array $row, string $apiKey): void
{
    [$botId, $folder, $dbName, $runtimeType] = yazid_factory_admin_validate_row($row);
    $token = yazid_factory_admin_decrypt_token((string) ($row['token_cipher'] ?? ''), $apiKey);
    $root = dirname(__DIR__);
    $target = $root . '/' . $folder;
    $parentName = $runtimeType === 'reseller' ? 'vpnbot' : 'bots';
    $expectedParent = realpath($root . '/' . $parentName);
    $expectedChild = $runtimeType === 'reseller'
        ? (string) $row['admin_id'] . (string) $row['bot_username']
        : 'y' . $botId;
    if ($expectedParent === false || is_link($target)
        || (is_dir($target) && realpath($target) !== $expectedParent . '/' . $expectedChild)) {
        throw new RuntimeException('مسیر فایل‌های ربات امن نیست؛ حذف متوقف شد.');
    }

    $pdo->prepare("UPDATE yazid_bot_instances SET status = 'deleting' WHERE id = ? AND admin_id = ?")
        ->execute([(int) $row['id'], (string) $row['admin_id']]);
    $hookDelete = telegram('deleteWebhook', ['drop_pending_updates' => true], $token);
    if (empty($hookDelete['ok']) && stripos((string) ($hookDelete['description'] ?? ''), 'webhook is not set') === false) {
        throw new RuntimeException('وب‌هوک ربات حذف نشد: ' . (string) ($hookDelete['description'] ?? 'خطای تلگرام'));
    }

    if ($runtimeType === 'standalone') {
        ybf_db_helper(['action' => 'delete', 'bot_id' => $botId]);
    }

    if (is_dir($target)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isLink() || $item->isFile()) {
                if (!@unlink($path)) throw new RuntimeException('پاک‌سازی فایل‌های ربات کامل نشد.');
            } elseif ($item->isDir() && !@rmdir($path)) {
                throw new RuntimeException('پاک‌سازی پوشه‌های ربات کامل نشد.');
            }
        }
        if (!@rmdir($target)) throw new RuntimeException('پوشه ربات حذف نشد.');
    }

    $pdo->beginTransaction();
    try {
        if ($runtimeType === 'reseller') {
            $pdo->prepare('DELETE FROM botsaz WHERE bot_token = ? AND id_user = ?')
                ->execute([$token, (string) $row['admin_id']]);
        }
        $pdo->prepare('DELETE FROM yazid_bot_instances WHERE id = ? AND admin_id = ?')
            ->execute([(int) $row['id'], (string) $row['admin_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}


function yazid_factory_admin_legacy_list(PDO $pdo, string $agentId): array
{
    if (yazid_factory_admin_table_ready($pdo)) {
        $stmt = $pdo->prepare("SELECT b.* FROM botsaz b LEFT JOIN yazid_bot_instances r ON r.admin_id = b.id_user AND r.bot_username = b.username WHERE b.id_user = ? AND r.id IS NULL ORDER BY b.id DESC");
        $stmt->execute([$agentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    $stmt = $pdo->prepare('SELECT * FROM botsaz WHERE id_user = ? ORDER BY id DESC');
    $stmt->execute([$agentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}


function yazid_factory_admin_legacy_get(PDO $pdo, string $agentId): ?array
{
    $rows = yazid_factory_admin_legacy_list($pdo, $agentId);
    return $rows[0] ?? null;
}
