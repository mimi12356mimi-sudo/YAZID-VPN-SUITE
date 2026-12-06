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
    global $pdo, $dbhost, $dbname, $domainhosts;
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
    if (!preg_match('/^\d{5,15}:[A-Za-z0-9_-]{20,}$/', $token)) throw new InvalidArgumentException('فرمت توکن BotFather معتبر نیست.');
    if (!preg_match('/^[1-9]\d{4,19}$/', $adminId)) throw new InvalidArgumentException('آیدی عددی ادمین معتبر نیست.');
    if (!function_exists('openssl_encrypt') || !function_exists('proc_open')) throw new RuntimeException('روی سرور PHP OpenSSL و proc_open باید فعال باشند.');
    ybf_db_helper(['action' => 'healthcheck']);
    if (!is_writable(dirname(__DIR__))) throw new RuntimeException('پوشه اصلی برنامه برای ساخت پوشه ربات توسط www-data قابل نوشتن نیست.');
    $me = ybf_telegram('getMe', [], $token);
    if (empty($me['ok']) || empty($me['result']['id']) || empty($me['result']['username'])) throw new RuntimeException('توکن به تلگرام وصل نشد؛ از BotFather توکن صحیح بگیر.');
    $botId = (string) $me['result']['id'];
    if (!preg_match('/^[1-9]\d{4,14}$/', $botId)) throw new RuntimeException('شناسه ربات تلگرام معتبر نیست.');
    $username = (string) $me['result']['username'];
    $check = $pdo->prepare('SELECT id FROM yazid_bot_instances WHERE bot_id = ?');
    $check->execute([$botId]);
    if ($check->fetchColumn()) throw new RuntimeException('این ربات قبلاً به‌عنوان ربات نماینده ثبت شده است.');

    $root = dirname(__DIR__);
    $folder = 'bots/y' . $botId;
    $target = $root . '/' . $folder;
    if (file_exists($target)) throw new RuntimeException('پوشه مقصد از قبل وجود دارد؛ برای جلوگیری از حذف اطلاعات متوقف شد.');
    $dbNew = 'yazid_bot_' . $botId;
    $dbUser = 'yzb_' . $botId;
    $dbPass = bin2hex(random_bytes(32));
    $folderCreated = false; $dbProvisioned = false; $rowCreated = false;

    // Serialize creation per representative so simultaneous requests cannot bypass the 3-bot cap.
    $quotaLock = 'yazid_factory_' . substr(hash('sha256', $adminId), 0, 40);
    $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lockStmt->execute([$quotaLock]);
    if ((int) $lockStmt->fetchColumn() !== 1) {
        throw new RuntimeException('درخواست ساخت ربات دیگری برای این نماینده در حال انجام است؛ چند لحظه بعد دوباره تلاش کن.');
    }
    $quotaStmt = $pdo->prepare("SELECT COUNT(*) FROM yazid_bot_instances WHERE admin_id = ? AND status IN ('provisioning', 'active', 'paused', 'deleting')");
    $quotaStmt->execute([$adminId]);
    $factoryBotCount = (int) $quotaStmt->fetchColumn();
    // A legacy botsaz bot belongs to the same representative quota.
    $legacyQuotaStmt = $pdo->prepare('SELECT COUNT(*) FROM botsaz WHERE id_user = ?');
    $legacyQuotaStmt->execute([$adminId]);
    $legacyBotCount = (int) $legacyQuotaStmt->fetchColumn();
    $representativeBotCount = $factoryBotCount + $legacyBotCount;
    if ($representativeBotCount >= 3) {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$quotaLock]);
        throw new RuntimeException('سقف ساخت ربات برای این نماینده تکمیل شده است؛ هر نماینده حداکثر ۳ ربات می‌تواند داشته باشد.');
    }

    try {
        $insert = $pdo->prepare("INSERT INTO yazid_bot_instances (bot_id, bot_username, admin_id, db_name, folder, token_cipher, webhook_secret, status) VALUES (?, ?, ?, ?, ?, ?, '', 'provisioning')");
        $insert->execute([$botId, $username, $adminId, $dbNew, $folder, ybf_encrypt($token)]);
        $rowCreated = true;
        ybf_db_helper(['action' => 'create', 'bot_id' => $botId, 'password' => $dbPass]);
        $dbProvisioned = true;

        ybf_copy_tree($root, $target);
        $folderCreated = true;
        ybf_write_config($target . '/config.php', (string) $dbhost, $dbNew, $dbUser, $dbPass, $token, $adminId, (string) $domainhosts, $username, (string) $dbname);

        $command = [ybf_php_cli(), $target . '/panel/factory_child_init.php'];
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $target);
        if (!is_resource($process)) throw new RuntimeException('اجرای نصب اولیه ربات جدید ناموفق بود.');
        fclose($pipes[0]); stream_set_timeout($pipes[1], 60); stream_set_timeout($pipes[2], 60);
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exitCode = proc_close($process);
        if ($exitCode !== 0 || !str_contains((string) $stdout, 'YAZID_CHILD_INIT_OK')) throw new RuntimeException('راه‌اندازی دیتابیس ربات جدید ناموفق بود. ' . mb_substr(trim($stderr . ' ' . $stdout), 0, 350));

        $childPdo = new PDO('mysql:host=' . $dbhost . ';dbname=' . $dbNew . ';charset=utf8mb4', $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $copiedCustomizationCount = yazid_factory_copy_customizations($pdo, $childPdo);
        $secretStmt = $childPdo->prepare("SELECT value FROM config WHERE scope = 'setting' AND name = 'webhook_secret' LIMIT 1");
        $secretStmt->execute(); $secret = (string) $secretStmt->fetchColumn();
        if ($secret === '') throw new RuntimeException('کلید وبهوک در دیتابیس ربات جدید ساخته نشد.');
        $hook = ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $folder . '/index.php?secret=' . $secret], $token);
        if (empty($hook['ok'])) throw new RuntimeException('ثبت وبهوک ناموفق بود: ' . ($hook['description'] ?? 'خطای تلگرام'));
        $pdo->prepare("UPDATE yazid_bot_instances SET webhook_secret = ?, status = 'active' WHERE bot_id = ?")->execute([$secret, $botId]);
        $result = ['username' => $username, 'admin_id' => $adminId, 'url' => 'https://t.me/' . $username, 'folder' => $folder];
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$quotaLock]);
        return $result;
    } catch (Throwable $e) {
        try { ybf_telegram('deleteWebhook', ['drop_pending_updates' => true], $token); } catch (Throwable $ignored) {}
        if ($folderCreated || is_dir($target)) ybf_remove_tree($target);
        if ($dbProvisioned) {
            try { ybf_db_helper(['action' => 'rollback', 'bot_id' => $botId]); $pdo->prepare('DELETE FROM yazid_bot_instances WHERE bot_id = ?')->execute([$botId]); }
            catch (Throwable $cleanupError) { error_log('YAZID factory cleanup failed: ' . $cleanupError->getMessage()); }
        } elseif ($rowCreated) { $pdo->prepare('DELETE FROM yazid_bot_instances WHERE bot_id = ?')->execute([$botId]); }
        try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$quotaLock]); } catch (Throwable $ignored) {}
        throw $e;
    }
}
