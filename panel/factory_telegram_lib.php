<?php
require_once __DIR__ . '/factory_customizations.php';

function ybf_telegram(string $method, array $data, string $token): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('افزونه PHP cURL روی سرور فعال نیست.');
    }
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    if ($ch === false) {
        throw new RuntimeException('اتصال به API تلگرام آغاز نشد.');
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $data,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) {
        return ['ok' => false, 'description' => $error !== '' ? $error : 'Telegram connection failed'];
    }
    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'description' => 'پاسخ نامعتبر از تلگرام (HTTP ' . $httpCode . ')'];
    }
    return $decoded;
}

function ybf_key(): string {
    global $APIKEY;
    return hash('sha256', (string) $APIKEY . '|YAZID-BOT-FACTORY-V1', true);
}
function ybf_encrypt(string $plain): string {
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', ybf_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('ذخیره امن توکن ناموفق بود.');
    return base64_encode($iv . $tag . $cipher);
}
function ybf_decrypt(string $encoded): string {
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('اطلاعات امن ربات معتبر نیست.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', ybf_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if (!is_string($plain) || $plain === '') throw new RuntimeException('رمزگشایی توکن ربات ناموفق بود.');
    return $plain;
}
function ybf_remove_tree(string $path): void {
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child) && !is_link($child)) ybf_remove_tree($child);
        else @unlink($child);
    }
    @rmdir($path);
}
function ybf_copy_tree(string $source, string $destination, string $relative = ''): void {
    if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
        throw new RuntimeException('ساخت پوشه ربات ناموفق بود؛ دسترسی نوشتن وب‌سرور را بررسی کن.');
    }
    $skip = ['.', '..', '.git', '.github', 'bots', 'storage', 'error_log', '.env'];
    foreach (scandir($source) ?: [] as $item) {
        if (in_array($item, $skip, true) || ($relative === '' && $item === 'config.php')) continue;
        $src = $source . DIRECTORY_SEPARATOR . $item;
        $dst = $destination . DIRECTORY_SEPARATOR . $item;
        if (is_link($src)) continue;
        if (is_dir($src)) ybf_copy_tree($src, $dst, ltrim($relative . '/' . $item, '/'));
        elseif (is_file($src) && !copy($src, $dst)) {
            throw new RuntimeException('کپی فایل ربات ناموفق بود: ' . $item);
        }
    }
}
function ybf_write_config(string $path, string $dbhost, string $dbname, string $dbuser, string $dbpass, string $token, string $adminId, string $domain, string $username, string $factoryParentDbname): void {
    $vars = [
        'request_exec_timeout' => null,
        'dbhost' => $dbhost,
        'dbname' => $dbname,
        'usernamedb' => $dbuser,
        'passworddb' => $dbpass,
        'APIKEY' => $token,
        'adminnumber' => $adminId,
        'domainhosts' => $domain,
        'usernamebot' => $username,
        'factory_parent_dbname' => $factoryParentDbname,
    ];
    $php = "<?php\n";
    foreach ($vars as $key => $value) $php .= '$' . $key . ' = ' . var_export($value, true) . ";\n";
    $php .= <<<'PHP'
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];
$dsn = "mysql:host=$dbhost;dbname=$dbname;charset=utf8mb4";
try {
    $pdo = new PDO($dsn, $usernamedb, $passworddb, $options);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die("error: database connection failed");
}
?>
PHP;
    if (file_put_contents($path, $php . "\n", LOCK_EX) === false) throw new RuntimeException('نوشتن تنظیمات ربات جدید ناموفق بود.');
    @chmod($path, 0640);
}
function ybf_read_child_config(string $path): array {
    if (!is_file($path) || is_link($path)) throw new RuntimeException('فایل تنظیمات ربات پیدا نشد.');
    $loader = static function (string $file): array {
        $request_exec_timeout = $dbhost = $dbname = $usernamedb = $passworddb = $APIKEY = null;
        $adminnumber = $domainhosts = $usernamebot = $factory_parent_dbname = null;
        $pdo = null;
        require $file;
        return compact('dbhost', 'dbname', 'usernamedb', 'passworddb', 'adminnumber', 'domainhosts', 'usernamebot', 'factory_parent_dbname');
    };
    $data = $loader($path);
    foreach (['dbhost','dbname','usernamedb','passworddb','adminnumber','domainhosts','usernamebot','factory_parent_dbname'] as $key) {
        if (!isset($data[$key])) throw new RuntimeException('تنظیمات دیتابیس ربات ناقص است.');
    }
    return $data;
}
function ybf_update_child_source(string $botId, string $folder): string {
    $root = dirname(__DIR__);
    $expectedFolder = 'bots/y' . $botId;
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || $folder !== $expectedFolder) {
        throw new RuntimeException('مسیر ربات برای به‌روزرسانی معتبر نیست.');
    }
    $target = $root . '/' . $expectedFolder;
    if (!is_dir($target) || is_link($target)) throw new RuntimeException('پوشه ربات پیدا نشد.');
    $backupRoot = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/yazid-factory-source-backups';
    if (!is_dir($backupRoot) && !mkdir($backupRoot, 0700, true) && !is_dir($backupRoot)) {
        throw new RuntimeException('ساخت پوشه بکاپ ناموفق بود.');
    }
    $backup = $backupRoot . '/y' . $botId . '-' . date('Ymd-His');
    ybf_copy_tree($target, $backup);
    try {
        ybf_copy_tree($root, $target);
    } catch (Throwable $error) {
        try { ybf_copy_tree($backup, $target); } catch (Throwable $restoreError) {
            throw new RuntimeException('آپدیت ناموفق بود و بازیابی خودکار کامل نشد. بکاپ: ' . $backup);
        }
        throw $error;
    }
    return $backup;
}
function ybf_php_cli(): string {
    $candidates = [rtrim((string) PHP_BINDIR, '/') . '/php', '/usr/bin/php', '/bin/php'];
    foreach (array_unique($candidates) as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) return $candidate;
    }
    throw new RuntimeException('PHP CLI executable not found; install php-cli.');
}
function ybf_db_helper(array $request): void {
    $command = ['/usr/bin/sudo', '-n', '/usr/local/sbin/yazid-db-helper'];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('اجرای ابزار امن دیتابیس ناموفق بود؛ نصب‌کننده را اجرا کن.');
    fwrite($pipes[0], json_encode($request, JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 35);
    stream_set_timeout($pipes[2], 35);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !str_contains((string) $stdout, 'YAZID_DB_')) {
        error_log('YAZID DB helper failed: ' . trim((string) $stderr));
        $detail = trim((string) $stderr);
        throw new RuntimeException('عملیات دیتابیس اختصاصی ناموفق بود.' . ($detail !== '' ? ' جزئیات: ' . mb_substr($detail, 0, 220) : ' نصب ابزار Root را بررسی کن.'));
    }
}

function ybf_factory_selfcheck(): array {
    global $domainhosts;
    $checks = [];
    $checks['PHP cURL'] = ['ok' => function_exists('curl_init'), 'detail' => function_exists('curl_init') ? 'فعال' : 'افزونه cURL نصب نیست'];
    $checks['OpenSSL'] = ['ok' => function_exists('openssl_encrypt'), 'detail' => function_exists('openssl_encrypt') ? 'فعال' : 'افزونه OpenSSL در دسترس نیست'];
    $checks['proc_open'] = ['ok' => function_exists('proc_open'), 'detail' => function_exists('proc_open') ? 'فعال' : 'تابع proc_open غیرفعال است'];
    $checks['PHP CLI'] = ['ok' => false, 'detail' => 'PHP CLI پیدا نشد'];
    try { $checks['PHP CLI'] = ['ok' => is_executable(ybf_php_cli()), 'detail' => ybf_php_cli()]; }
    catch (Throwable $e) { $checks['PHP CLI']['detail'] = $e->getMessage(); }
    $checks['Root helper'] = ['ok' => is_file('/usr/local/sbin/yazid-db-helper'), 'detail' => is_file('/usr/local/sbin/yazid-db-helper') ? 'نصب شده' : 'helper نصب نیست'];
    $checks['Helper config'] = ['ok' => is_file('/etc/yazid-db-helper.json'), 'detail' => is_file('/etc/yazid-db-helper.json') ? 'موجود' : 'فایل تنظیمات helper موجود نیست'];
    $checks['MySQL root auth'] = ['ok' => is_file('/etc/mysql/debian.cnf'), 'detail' => is_file('/etc/mysql/debian.cnf') ? 'موجود' : 'فایل /etc/mysql/debian.cnf موجود نیست'];
    $checks['App write access'] = ['ok' => is_writable(dirname(__DIR__)), 'detail' => is_writable(dirname(__DIR__)) ? 'پوشه برنامه قابل نوشتن است' : 'www-data اجازه ساخت پوشه ربات را ندارد'];
    $checks['Domain'] = ['ok' => isset($domainhosts) && filter_var('https://' . (string) $domainhosts, FILTER_VALIDATE_URL) !== false, 'detail' => (string) ($domainhosts ?? 'دامنه تنظیم نشده')];
    try {
        ybf_db_helper(['action' => 'healthcheck']);
        $checks['MySQL helper access'] = ['ok' => true, 'detail' => 'اتصال helper به دیتابیس اصلی تأیید شد'];
    } catch (Throwable $e) {
        $checks['MySQL helper access'] = ['ok' => false, 'detail' => $e->getMessage()];
    }
    return $checks;
}

function ybf_create(string $token, string $adminId): array {
    global $pdo, $dbname, $domainhosts;
    $pdo->exec("CREATE TABLE IF NOT EXISTS yazid_bot_instances (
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

    if (!preg_match('/^\\d{5,15}:[A-Za-z0-9_-]{20,}$/', $token)) throw new InvalidArgumentException('فرمت توکن BotFather معتبر نیست.');
    if (!preg_match('/^[1-9]\\d{4,19}$/', $adminId)) throw new InvalidArgumentException('آیدی نماینده معتبر نیست.');
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('PHP OpenSSL باید فعال باشد.');
    if (!function_exists('copyDirectoryContents')) throw new RuntimeException('تابع کپی قالب ربات نمایندگی در دسترس نیست.');

    $me = ybf_telegram('getMe', [], $token);
    if (empty($me['ok']) || empty($me['result']['id']) || empty($me['result']['username'])) {
        throw new RuntimeException('توکن به تلگرام وصل نشد؛ توکن صحیح BotFather را بفرست.');
    }
    $botId = (string) $me['result']['id'];
    $username = preg_replace('/[^A-Za-z0-9_]/', '', (string) $me['result']['username']);
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || $username === '') throw new RuntimeException('مشخصات ربات دریافتی از تلگرام معتبر نیست.');

    $duplicate = $pdo->prepare('SELECT id FROM botsaz WHERE bot_token = ? LIMIT 1');
    $duplicate->execute([$token]);
    if ($duplicate->fetchColumn()) throw new RuntimeException('این توکن قبلاً در YAZID ثبت شده است.');

    $registryCheck = $pdo->prepare('SELECT id FROM yazid_bot_instances WHERE bot_id = ? LIMIT 1');
    $registryCheck->execute([$botId]);
    if ($registryCheck->fetchColumn()) throw new RuntimeException('این ربات قبلاً به‌عنوان ربات نمایندگی ثبت شده است.');

    $root = dirname(__DIR__);
    $folder = 'vpnbot/' . $adminId . $username;
    $target = $root . '/' . $folder;
    $template = $root . '/vpnbot/Default';
    if (file_exists($target)) throw new RuntimeException('پوشه مقصد از قبل وجود دارد؛ برای جلوگیری از حذف اطلاعات متوقف شد.');
    if (!is_dir($template) || !is_writable($root . '/vpnbot')) throw new RuntimeException('قالب ربات نمایندگی یا دسترسی پوشه vpnbot آماده نیست.');

    // Lock quota checks and provisioning so two simultaneous requests cannot
    // exceed the three reseller bots allowed for one representative.
    $quotaLock = 'yazid_factory_' . substr(hash('sha256', $adminId), 0, 40);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lockStmt->execute([$quotaLock]);
    if ((int) $lockStmt->fetchColumn() !== 1) throw new RuntimeException('درخواست افزودن ربات دیگری برای این نماینده در حال انجام است؛ کمی بعد دوباره تلاش کن.');

    $folderCreated = false;
    $registryCreated = false;
    $botRowCreated = false;
    $secret = bin2hex(random_bytes(24));
    try {
        $quotaStmt = $pdo->prepare("SELECT COUNT(*) FROM yazid_bot_instances WHERE admin_id = ? AND status IN ('provisioning', 'active', 'paused', 'deleting')");
        $quotaStmt->execute([$adminId]);
        $registeredCount = (int) $quotaStmt->fetchColumn();
        $legacyStmt = $pdo->prepare("SELECT COUNT(*) FROM botsaz b LEFT JOIN yazid_bot_instances r ON r.admin_id = b.id_user AND r.bot_username = b.username WHERE b.id_user = ? AND r.id IS NULL");
        $legacyStmt->execute([$adminId]);
        $legacyCount = (int) $legacyStmt->fetchColumn();
        if ($registeredCount + $legacyCount >= 3) throw new RuntimeException('سقف سه ربات نمایندگی این کاربر تکمیل شده است.');

        if (!copyDirectoryContents($template, $target)) throw new RuntimeException('کپی قالب اصلی ربات نمایندگی کامل نشد.');
        $folderCreated = true;
        $configPath = $target . '/config.php';
        $config = @file_get_contents($configPath);
        if (!is_string($config) || $config === '' || !str_contains($config, 'BotTokenNew')) {
            throw new RuntimeException('فایل config قالب ربات نمایندگی معتبر نیست.');
        }
        $config = str_replace('BotTokenNew', $token, $config);
        if (str_contains($config, 'BotTokenNew') || @file_put_contents($configPath, $config, LOCK_EX) === false) {
            throw new RuntimeException('ذخیره توکن در قالب ربات نمایندگی ناموفق بود.');
        }
        foreach (['index.php', 'admin.php', 'keyboard.php', 'func.php', 'botapi.php'] as $required) {
            if (!is_file($target . '/' . $required)) throw new RuntimeException('فایل ضروری قالب نمایندگی موجود نیست: ' . $required);
        }

        $setting = [
            'minpricetime' => 4000,
            'pricetime' => 4000,
            'minpricevolume' => 4000,
            'pricevolume' => 4000,
            'support_username' => '@YazidSup',
            'Channel_Report' => 0,
            'cart_info' => '',
            'card_number' => '',
            'card_owner' => '',
            'card_bank' => '',
            'card_description' => '',
            'show_product' => true,
        ];
        $adminIds = json_encode([(string) $adminId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $settingJson = json_encode($setting, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($adminIds === false || $settingJson === false) throw new RuntimeException('ساخت تنظیمات اولیه ربات نمایندگی ناموفق بود.');

        $pdo->beginTransaction();
        $botInsert = $pdo->prepare("INSERT INTO botsaz (id_user,bot_token,admin_ids,username,time,setting,hide_panel,webhook_secret) VALUES (?,?,?,?,?,?,?,?)");
        $botInsert->execute([$adminId, $token, $adminIds, $username, date('Y/m/d H:i:s'), $settingJson, '{}', $secret]);
        $botRowCreated = true;

        // db_name is retained as a unique runtime identifier for compatibility
        // with existing management records. Reseller bots use the shared YAZID
        // database with token-scoped settings and the real vpnbot/Default runtime.
        $runtimeId = 'reseller_' . $botId;
        $registryInsert = $pdo->prepare("INSERT INTO yazid_bot_instances (bot_id,bot_username,admin_id,db_name,folder,token_cipher,webhook_secret,status) VALUES (?,?,?,?,?,?,?,'provisioning')");
        $registryInsert->execute([(int) $botId, $username, $adminId, $runtimeId, $folder, ybf_encrypt($token), $secret]);
        $registryCreated = true;
        $pdo->commit();

        $hook = ybf_telegram('setWebhook', [
            'url' => 'https://' . $domainhosts . '/' . $folder . '/index.php?secret=' . $secret,
        ], $token);
        if (empty($hook['ok'])) throw new RuntimeException('ثبت وب‌هوک ربات نمایندگی ناموفق بود: ' . ($hook['description'] ?? 'خطای تلگرام'));

        $pdo->prepare("UPDATE yazid_bot_instances SET status = 'active' WHERE bot_id = ?")->execute([(int) $botId]);
        $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$quotaLock]);
        return [
            'username' => $username,
            'admin_id' => $adminId,
            'url' => 'https://t.me/' . $username,
            'folder' => $folder,
            'runtime' => 'reseller',
        ];
    } catch (Throwable $e) {
        try { ybf_telegram('deleteWebhook', ['drop_pending_updates' => true], $token); } catch (Throwable $ignored) {}
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($botRowCreated) {
            try { $pdo->prepare('DELETE FROM botsaz WHERE bot_token = ?')->execute([$token]); } catch (Throwable $ignored) {}
        }
        if ($registryCreated) {
            try { $pdo->prepare('DELETE FROM yazid_bot_instances WHERE bot_id = ?')->execute([(int) $botId]); } catch (Throwable $ignored) {}
        }
        if ($folderCreated || is_dir($target)) ybf_remove_tree($target);
        try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$quotaLock]); } catch (Throwable $ignored) {}
        throw $e;
    }
}


/**
 * Convert a previously-created standalone/main-bot clone into the real
 * YAZID reseller runtime without changing its Telegram token or username.
 */
function ybf_convert_existing_to_reseller(PDO $pdo, array $row): array {
    global $domainhosts;
    $botId = (string) ($row['bot_id'] ?? '');
    $adminId = (string) ($row['admin_id'] ?? '');
    $username = (string) ($row['bot_username'] ?? '');
    $oldFolder = (string) ($row['folder'] ?? '');
    if (!preg_match('/^[1-9]\\d{4,14}$/', $botId)
        || !preg_match('/^[1-9]\\d{4,19}$/', $adminId)
        || !preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)
        || $oldFolder !== 'bots/y' . $botId
        || (string) ($row['db_name'] ?? '') !== 'yazid_bot_' . $botId) {
        throw new RuntimeException('این ربات قبلاً از نوع ربات مستقل نیست یا ساختار آن معتبر نیست.');
    }
    $token = ybf_decrypt((string) ($row['token_cipher'] ?? ''));
    $root = dirname(__DIR__);
    $targetFolder = 'vpnbot/' . $adminId . $username;
    $target = $root . '/' . $targetFolder;
    $oldTarget = $root . '/' . $oldFolder;
    $template = $root . '/vpnbot/Default';
    if (file_exists($target)) throw new RuntimeException('پوشه ربات نمایندگی از قبل وجود دارد؛ چیزی جایگزین نشد.');
    if (!is_dir($template) || !is_dir($root . '/vpnbot')) throw new RuntimeException('قالب ربات نمایندگی در سرور پیدا نشد.');

    $createdFolder = false;
    $createdBotRow = false;
    $newWebhookSet = false;
    $secret = bin2hex(random_bytes(24));
    try {
        if (!copyDirectoryContents($template, $target)) throw new RuntimeException('کپی قالب ربات نمایندگی کامل نشد.');
        $createdFolder = true;
        $configPath = $target . '/config.php';
        $config = @file_get_contents($configPath);
        if (!is_string($config) || $config === '' || !str_contains($config, 'BotTokenNew')) throw new RuntimeException('فایل تنظیمات قالب ربات نمایندگی معتبر نیست.');
        $config = str_replace('BotTokenNew', $token, $config);
        if (str_contains($config, 'BotTokenNew') || @file_put_contents($configPath, $config, LOCK_EX) === false) throw new RuntimeException('ثبت توکن در قالب ربات نمایندگی ناموفق بود.');

        $existing = $pdo->prepare('SELECT id, id_user FROM botsaz WHERE bot_token = ? LIMIT 1');
        $existing->execute([$token]);
        $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
        if ($existingRow && (string) $existingRow['id_user'] !== $adminId) throw new RuntimeException('این توکن به نماینده دیگری متصل است.');
        if (!$existingRow) {
            $setting = [
                'minpricetime' => 4000, 'pricetime' => 4000,
                'minpricevolume' => 4000, 'pricevolume' => 4000,
                'support_username' => '@YazidSup', 'Channel_Report' => 0,
                'cart_info' => '', 'card_number' => '', 'card_owner' => '',
                'card_bank' => '', 'card_description' => '', 'show_product' => true,
            ];
            $stmt = $pdo->prepare('INSERT INTO botsaz (id_user,bot_token,admin_ids,username,time,setting,hide_panel,webhook_secret) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([$adminId, $token, json_encode([$adminId], JSON_UNESCAPED_UNICODE), $username, date('Y/m/d H:i:s'), json_encode($setting, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '{}', $secret]);
            $createdBotRow = true;
        } else {
            $secret = (string) ($row['webhook_secret'] ?? '');
            if ($secret === '') $secret = bin2hex(random_bytes(24));
            $pdo->prepare('UPDATE botsaz SET webhook_secret = ? WHERE bot_token = ?')->execute([$secret, $token]);
        }

        $hook = ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $targetFolder . '/index.php?secret=' . $secret], $token);
        if (empty($hook['ok'])) throw new RuntimeException('وب‌هوک ربات نمایندگی ثبت نشد: ' . ($hook['description'] ?? 'خطای تلگرام'));
        $newWebhookSet = true;

        // The restricted helper validates the old DB name while status=deleting,
        // so retire that DB before changing the registry to its reseller runtime path.
        try {
            $pdo->prepare("UPDATE yazid_bot_instances SET status = 'deleting' WHERE id = ?")->execute([(int) $row['id']]);
            ybf_db_helper(['action' => 'delete', 'bot_id' => $botId]);
        } catch (Throwable $dbCleanupError) {
            error_log('YAZID old standalone DB cleanup after reseller conversion: ' . $dbCleanupError->getMessage());
        }
        $pdo->prepare("UPDATE yazid_bot_instances SET folder = ?, db_name = ?, webhook_secret = ?, status = 'active' WHERE id = ? AND admin_id = ?")
            ->execute([$targetFolder, 'reseller_' . $botId, $secret, (int) $row['id'], $adminId]);

        $expectedParent = realpath($root . '/bots');
        if ($expectedParent !== false && !is_link($oldTarget) && is_dir($oldTarget) && realpath($oldTarget) === $expectedParent . '/y' . $botId) {
            ybf_remove_tree($oldTarget);
        }
        return ['username' => $username, 'folder' => $targetFolder, 'url' => 'https://t.me/' . $username];
    } catch (Throwable $e) {
        if ($newWebhookSet) {
            $oldSecret = (string) ($row['webhook_secret'] ?? '');
            if ($oldSecret !== '') {
                try { ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $oldFolder . '/index.php?secret=' . $oldSecret], $token); } catch (Throwable $ignored) {}
            }
        }
        if ($createdBotRow) {
            try { $pdo->prepare('DELETE FROM botsaz WHERE bot_token = ?')->execute([$token]); } catch (Throwable $ignored) {}
        }
        if ($createdFolder) ybf_remove_tree($target);
        throw $e;
    }
}
