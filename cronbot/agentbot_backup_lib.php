<?php

/**
 * Create and deliver a recovery archive for one agent sales bot.
 * This intentionally runs with the main YAZID bot token, not the agent token,
 * so it still works after the agent token has been revoked.
 */
function yazidAgentBotSendRecoveryBackup(array $bot, string $reason = 'health failure'): bool
{
    global $pdo, $adminnumber, $APIKEY;

    $idUser = (string) ($bot['id_user'] ?? '');
    $username = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($bot['username'] ?? 'agent'));
    $token = (string) ($bot['bot_token'] ?? '');
    if ($idUser === '' || $username === '') {
        return false;
    }

    $root = dirname(__DIR__);
    $botFolder = $root . '/vpnbot/' . $idUser . $username;
    $users = [];
    if ($token !== '') {
        $stmt = $pdo->prepare('SELECT * FROM user WHERE bottype = :token');
        $stmt->execute([':token' => $token]);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $recovery = [
        'created_at' => date(DATE_ATOM),
        'reason' => $reason,
        'agent_id' => $idUser,
        'bot_username' => $username,
        'bot_record' => $bot,
        'users' => $users,
        'note' => 'Keep this archive private. It contains bot credentials and agent user data.',
    ];

    // Include invoices associated with users belonging to this bot, when the
    // current database schema exposes the expected relation.
    $userIds = array_values(array_filter(array_map(
        static fn($row) => (string) ($row['id'] ?? ''),
        $users
    ), static fn($value) => $value !== ''));
    if ($userIds && $pdo->query("SHOW TABLES LIKE 'invoice'")->fetchColumn()) {
        $columns = $pdo->query('SHOW COLUMNS FROM invoice')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('id_user', $columns, true)) {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $invoiceStmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user IN ($placeholders)");
            $invoiceStmt->execute($userIds);
            $recovery['invoices'] = $invoiceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }

    $base = sys_get_temp_dir() . '/yazid-agent-' . $username . '-' . $idUser . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $archive = null;
    $json = json_encode($recovery, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }

    if (class_exists('ZipArchive')) {
        $zipPath = $base . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            if (is_dir($botFolder)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($botFolder, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $item) {
                    if ($item->isFile()) {
                        $relative = 'bot_files/' . substr($item->getPathname(), strlen($botFolder) + 1);
                        $zip->addFile($item->getPathname(), $relative);
                    }
                }
            }
            $zip->addFromString('recovery.json', $json);
            $zip->close();
            if (is_file($zipPath) && filesize($zipPath) > 0) {
                $archive = $zipPath;
            }
        }
    }

    if ($archive === null && class_exists('PharData')) {
        $tarPath = $base . '.tar';
        $gzPath = $tarPath . '.gz';
        try {
            $phar = new PharData($tarPath);
            if (is_dir($botFolder)) {
                $phar->buildFromDirectory($botFolder, '/.*/');
            }
            $phar->addFromString('recovery.json', $json);
            $phar->compress(Phar::GZ);
            unset($phar);
            @unlink($tarPath);
            if (is_file($gzPath) && filesize($gzPath) > 0) {
                $archive = $gzPath;
            }
        } catch (Throwable $e) {
            error_log('YAZID agent recovery backup failed: ' . $e->getMessage());
            @unlink($tarPath);
            @unlink($gzPath);
        }
    }

    if ($archive === null) {
        return false;
    }

    $setting = config_all('setting');
    $destination = $setting['Channel_Report'] ?? '';
    if (isTelegramChatIdEmpty($destination)) {
        $destination = $adminnumber;
    }
    if (isTelegramChatIdEmpty($destination)) {
        @unlink($archive);
        return false;
    }

    $caption = "🧰 بکاپ اضطراری ربات نماینده\n🤖 ربات: @{$username}\n🆔 آیدی نماینده: {$idUser}\n⚠️ علت: {$reason}\n🔐 این فایل محرمانه است.";
    $result = telegram('sendDocument', [
        'chat_id' => $destination,
        'document' => new CURLFile($archive),
        'caption' => $caption,
    ], $APIKEY);

    @unlink($archive);
    return !empty($result['ok']);
}
