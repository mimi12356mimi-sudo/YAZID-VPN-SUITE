<?php
declare(strict_types=1);

function yazid_backup_dump_pdo(PDO $pdo, string $file): bool
{
    $fh = @fopen($file, 'wb');
    if (!$fh) return false;
    $q = chr(96);
    try {
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $table) {
            $name = $q . str_replace($q, $q.$q, (string)$table[0]) . $q;
            $view = isset($table[1]) && strtoupper((string)$table[1]) === 'VIEW';
            $create = $pdo->query('SHOW CREATE ' . ($view ? 'VIEW ' : 'TABLE ') . $name)->fetch(PDO::FETCH_NUM);
            if (!$create || !isset($create[1])) throw new RuntimeException('Cannot read schema for ' . $table[0]);
            fwrite($fh, 'DROP ' . ($view ? 'VIEW' : 'TABLE') . ' IF EXISTS ' . $name . ";\n" . $create[1] . ";\n");
            if ($view) continue;
            $offset = 0;
            do {
                $rows = $pdo->query('SELECT * FROM ' . $name . ' LIMIT 400 OFFSET ' . $offset)->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) break;
                $cols = array_map(static fn($v) => chr(96) . str_replace(chr(96), chr(96).chr(96), (string)$v) . chr(96), array_keys($rows[0]));
                $values = [];
                foreach ($rows as $row) {
                    $cells = [];
                    foreach ($row as $value) $cells[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
                    $values[] = '(' . implode(',', $cells) . ')';
                }
                fwrite($fh, 'INSERT INTO ' . $name . ' (' . implode(',', $cols) . ") VALUES\n" . implode(",\n", $values) . ";\n");
                $offset += 400;
            } while (count($rows) === 400);
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        return is_file($file) && filesize($file) > 20;
    } catch (Throwable $e) {
        fclose($fh); @unlink($file); throw $e;
    }
}

function yazid_backup_pdo_from_config(string $configPath): ?PDO
{
    if (!is_file($configPath) || is_link($configPath)) return null;
    $loader = static function(string $path): ?PDO {
        $pdo = null; $dbhost = $dbname = $usernamedb = $passworddb = null;
        require $path;
        return $pdo instanceof PDO ? $pdo : null;
    };
    return $loader($configPath);
}

function yazid_backup_add_tree(PharData $tar, string $root, string $prefix, array $exclude = []): int
{
    if (!is_dir($root)) return 0;
    $count = 0;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        $path = $item->getPathname();
        $relative = substr($path, strlen(rtrim($root, DIRECTORY_SEPARATOR)) + 1);
        $parts = preg_split('~[\\\\/]~', $relative) ?: [];
        if (array_intersect($parts, $exclude) || $item->isLink() || !$item->isFile()) continue;
        $tar->addFile($path, rtrim($prefix, '/') . '/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative));
        $count++;
    }
    return $count;
}

function yazid_backup_send_with_token(string $method, array $payload, array $tokens): array
{
    foreach (array_values(array_unique(array_filter($tokens))) as $token) {
        try {
            $result = telegram($method, $payload, $token);
            if (!empty($result['ok'])) return $result;
        } catch (Throwable $e) { error_log('YAZID backup Telegram delivery failed: ' . $e->getMessage()); }
    }
    return ['ok' => false, 'description' => 'No configured Telegram bot could deliver the backup'];
}

function yazid_secure_backup_send(string $label = 'YAZID full backup', string $reason = 'scheduled 24-hour backup', array $extraPaths = []): bool
{
    global $pdo, $APIKEY, $adminnumber, $setting, $dbname;
    $label = mb_substr($label, 0, 180);
    $reason = mb_substr($reason, 0, 500);
    $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeReason = htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $root = dirname(__DIR__);
    $settings = isset($setting) && is_array($setting) ? $setting : config_all('setting');
    $chat = (string)($settings['Channel_Report'] ?? '');
    if ($chat === '' || (function_exists('isTelegramChatIdEmpty') && isTelegramChatIdEmpty($chat))) {
        error_log('YAZID backup skipped: backup group is not configured'); return false;
    }

    $tmp = sys_get_temp_dir() . '/yazid-backup-' . bin2hex(random_bytes(6));
    if (!@mkdir($tmp, 0700, true)) return false;
    $tarPath = $tmp . '/recovery.tar'; $gzPath = $tarPath . '.gz'; $encPath = $gzPath . '.enc';
    $passwordFile = $tmp . '/key';
    $password = rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
    $ok = false;
    try {
        $tar = new PharData($tarPath);
        yazid_backup_add_tree($tar, $root, 'application', ['.git', 'node_modules', 'cache', 'logs', 'tmp']);
        $mainDump = $tmp . '/primary.sql';
        if (!yazid_backup_dump_pdo($pdo, $mainDump)) throw new RuntimeException('Primary database dump failed');
        $tar->addFile($mainDump, 'databases/' . preg_replace('/[^A-Za-z0-9_]/', '_', (string)$dbname) . '.sql');
        foreach ($extraPaths as $index => $path) if (is_dir($path)) yazid_backup_add_tree($tar, $path, 'emergency/' . $index);

        foreach (glob($root . '/bots/y*/config.php') ?: [] as $childConfig) {
            $childPdo = yazid_backup_pdo_from_config($childConfig);
            if ($childPdo instanceof PDO) {
                $childDump = $tmp . '/child-' . bin2hex(random_bytes(4)) . '.sql';
                if (!yazid_backup_dump_pdo($childPdo, $childDump)) throw new RuntimeException('Factory child database dump failed');
                $childName = basename(dirname($childConfig));
                $tar->addFile($childDump, 'databases/factory-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $childName) . '.sql');
            }
        }

        $manifest = [
            'product' => 'YAZID VPN SUITE', 'created_at' => date(DATE_ATOM),
            'label' => $label, 'reason' => $reason, 'primary_database' => (string)$dbname,
            'includes' => ['application files and configs', 'primary SQL database', 'agent and factory bot files', 'factory child SQL databases'],
            'restore' => 'Keep this archive and its private password. Decrypt with: openssl enc -d -aes-256-cbc -pbkdf2 -in backup.enc -out recovery.tar.gz -pass pass:YOUR_PASSWORD ; extract, restore SQL dump(s), then restore application and bot folders and re-register webhooks.',
            'warning' => 'Confidential: contains credentials, bot tokens, database passwords and customer records.'
        ];
        $manifestFile = $tmp . '/RECOVERY-MANIFEST.json';
        file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $tar->addFile($manifestFile, 'RECOVERY-MANIFEST.json'); unset($tar);

        $phar = new PharData($tarPath); $phar->compress(Phar::GZ); unset($phar);
        if (!is_file($gzPath) || filesize($gzPath) < 100) throw new RuntimeException('Compressed archive validation failed');
        if (file_put_contents($passwordFile, $password) === false) throw new RuntimeException('Cannot write temporary encryption key');
        @chmod($passwordFile, 0600);
        $command = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-salt', '-in', $gzPath, '-out', $encPath, '-pass', 'file:' . $passwordFile];
        $pipes = []; $process = proc_open($command, [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('OpenSSL encryption could not start');
        fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || !is_file($encPath) || filesize($encPath) < 100) throw new RuntimeException('OpenSSL encryption failed: ' . trim((string)$stderr . ' ' . (string)$stdout));

        $tokens = [(string)$APIKEY];
        try { foreach (select('botsaz', 'bot_token', null, null, 'FETCH_COLUMN') ?: [] as $agentToken) $tokens[] = (string)$agentToken; } catch (Throwable $ignored) {}
        // Factory bot tokens are encrypted in the parent DB; derive the same
        // application key used by the factory and use healthy children as fallback senders.
        try {
            $factoryRows = $pdo->query("SELECT token_cipher FROM yazid_bot_instances WHERE status='active'")->fetchAll(PDO::FETCH_COLUMN);
            $factoryKey = hash('sha256', (string)$APIKEY . '|YAZID-BOT-FACTORY-V1', true);
            foreach ($factoryRows as $encoded) {
                $raw = base64_decode((string)$encoded, true);
                if ($raw === false || strlen($raw) < 29) continue;
                $childToken = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $factoryKey, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
                if (is_string($childToken) && $childToken !== '') $tokens[] = $childToken;
            }
        } catch (Throwable $ignored) {}
        $private = yazid_backup_send_with_token('sendMessage', [
            'chat_id' => $adminnumber,
            'text' => "🔐 رمز بازیابی بکاپ YAZID\nعنوان: {$safeLabel}\nعلت: {$safeReason}\nرمز: <code>{$password}</code>\n\nاین رمز را خارج از گروه بکاپ و در محل امن نگه‌دار.",
            'parse_mode' => 'HTML'
        ], $tokens);
        if (empty($private['ok'])) throw new RuntimeException('Could not privately deliver the archive password to the owner');
        $topic = config_get('topic', 'backupfile');
        $caption = "🔐 {$label}\n🕒 " . date('Y-m-d H:i:s') . "\n⚠️ علت: {$reason}\n🔒 فایل رمزگذاری شده؛ رمز فقط خصوصی برای مالک ارسال شده است.";
        $archiveSize = filesize($encPath);
        $chunkLimit = 40 * 1024 * 1024;
        if ($archiveSize <= $chunkLimit) {
            $sent = yazid_backup_send_with_token('sendDocument', [
                'chat_id' => $chat, 'message_thread_id' => $topic ?: null,
                'document' => new CURLFile($encPath), 'caption' => $caption
            ], $tokens);
            if (empty($sent['ok'])) throw new RuntimeException('Encrypted archive could not be delivered to backup group');
        } else {
            $input = fopen($encPath, 'rb');
            if (!$input) throw new RuntimeException('Cannot read encrypted archive for Telegram upload');
            $part = 0;
            while (!feof($input)) {
                $chunk = fread($input, $chunkLimit);
                if ($chunk === '' || $chunk === false) break;
                $part++;
                $partPath = $tmp . '/backup-part-' . $part . '.enc';
                file_put_contents($partPath, $chunk);
                $partCaption = $caption . "\n📦 بخش {$part}";
                $sent = yazid_backup_send_with_token('sendDocument', [
                    'chat_id' => $chat, 'message_thread_id' => $topic ?: null,
                    'document' => new CURLFile($partPath), 'caption' => $partCaption
                ], $tokens);
                @unlink($partPath);
                if (empty($sent['ok'])) { fclose($input); throw new RuntimeException('Encrypted backup part ' . $part . ' could not be delivered'); }
            }
            fclose($input);
            if ($part < 2) throw new RuntimeException('Encrypted backup chunking did not produce valid parts');
        }
        $ok = true;
    } catch (Throwable $e) {
        error_log('YAZID secure backup failed: ' . $e->getMessage());
        $tokens = [(string)$APIKEY];
        try { foreach (select('botsaz', 'bot_token', null, null, 'FETCH_COLUMN') ?: [] as $t) $tokens[] = (string)$t; } catch (Throwable $ignored) {}
        try {
            $factoryRows = $pdo->query("SELECT token_cipher FROM yazid_bot_instances WHERE status='active'")->fetchAll(PDO::FETCH_COLUMN);
            $factoryKey = hash('sha256', (string)$APIKEY . '|YAZID-BOT-FACTORY-V1', true);
            foreach ($factoryRows as $encoded) {
                $raw = base64_decode((string)$encoded, true);
                if ($raw === false || strlen($raw) < 29) continue;
                $childToken = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $factoryKey, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
                if (is_string($childToken) && $childToken !== '') $tokens[] = $childToken;
            }
        } catch (Throwable $ignored) {}
        yazid_backup_send_with_token('sendMessage', [
            'chat_id' => $chat, 'message_thread_id' => config_get('topic', 'backupfile'),
            'text' => '❌ بکاپ YAZID ناموفق بود: ' . mb_substr($e->getMessage(), 0, 700)
        ], $tokens);
    } finally {
        foreach (glob($tmp . '/*') ?: [] as $file) @unlink($file);
        @rmdir($tmp);
    }
    return $ok;
}
