<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/factory_customizations.php';
require_auth();

if (isset($factory_parent_dbname) && (string) $factory_parent_dbname !== (string) $dbname) {
    http_response_code(403);
    exit('دسترسی ربات‌ساز فقط برای ربات اصلی YAZID فعال است.');
}

global $pdo, $APIKEY, $dbhost, $dbname, $usernamedb, $passworddb, $domainhosts, $adminnumber;

$ownerStmt = $pdo->prepare("SELECT id_admin FROM admin WHERE username = ? AND rule = 'administrator' LIMIT 1");
$ownerStmt->execute([$_SESSION['admin_user'] ?? '']);
$ownerId = $ownerStmt->fetchColumn();
if ($ownerId === false || !isset($adminnumber) || !hash_equals((string) $adminnumber, (string) $ownerId)) { http_response_code(403); exit('دسترسی ربات‌ساز فقط برای مالک اصلی YAZID مجاز است.'); }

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
    if ($check->fetchColumn()) throw new RuntimeException('این ربات قبلاً در ربات‌ساز ثبت شده است.');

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
$message = '';
$messageType = 'success';
$factoryChecks = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'healthcheck') {
            $factoryChecks = ybf_factory_selfcheck();
            $failed = array_filter($factoryChecks, static fn($check) => empty($check['ok']));
            $messageType = $failed ? 'error' : 'success';
            $message = $failed ? 'بررسی سلامت انجام شد؛ ' . count($failed) . ' مورد نیاز به اصلاح دارد.' : 'همه بررسی‌های ربات‌ساز موفق بود.';
        } elseif ($action === 'create') {
            $result = ybf_create(trim((string) ($_POST['bot_token'] ?? '')), trim((string) ($_POST['admin_id'] ?? '')));
            $message = 'ربات @' . $result['username'] . ' ساخته و راه‌اندازی شد. لینک: ' . $result['url'];
        } elseif ($action === 'sync_customizations') {
            $rows = $pdo->query("SELECT bot_id, folder, bot_username FROM yazid_bot_instances WHERE status IN ('active', 'paused') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            $synced = 0;
            $failed = [];
            foreach ($rows as $row) {
                $botId = (string) ($row['bot_id'] ?? '');
                $expectedFolder = 'bots/y' . $botId;
                if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || (string) ($row['folder'] ?? '') !== $expectedFolder) {
                    $failed[] = '@' . (string) ($row['bot_username'] ?? $botId) . ': مسیر نامعتبر';
                    continue;
                }
                try {
                    $childRoot = dirname(__DIR__) . '/' . $expectedFolder;
                    $childPdo = yazid_factory_open_child_pdo($childRoot . '/config.php');
                    yazid_factory_copy_customizations($pdo, $childPdo);
                    $childPdo = null;
                    // A previous Premium-permission rejection is cached per child bot.
                    // Clear it so the newly synced icons are retried on the next message.
                    @unlink($childRoot . '/storage/cache/custom_emoji_v3.json');
                    $synced++;
                } catch (Throwable $syncError) {
                    $failed[] = '@' . (string) ($row['bot_username'] ?? $botId) . ': ' . $syncError->getMessage();
                }
            }
            $message = 'همگام‌سازی ظاهر انجام شد: ' . $synced . ' ربات موفق.';
            if ($failed) $message .= ' ناموفق: ' . implode(' | ', array_slice($failed, 0, 5));
        } elseif ($action === 'update_source') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT bot_id, folder, bot_username FROM yazid_bot_instances WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) throw new RuntimeException('ربات موردنظر پیدا نشد.');
            $backup = ybf_update_child_source((string) $row['bot_id'], (string) $row['folder']);
            $message = 'فایل‌های برنامه ربات @' . $row['bot_username'] . ' به‌روزرسانی شد. بکاپ: ' . $backup . ' . دیتابیس و اطلاعات کاربران دست‌نخورده ماندند.';
        } elseif ($action === 'rotate_token') {
            $id = (int) ($_POST['id'] ?? 0);
            $newToken = trim((string) ($_POST['new_token'] ?? ''));
            if (!preg_match('/^\\d{5,15}:[A-Za-z0-9_-]{20,}$/', $newToken)) throw new InvalidArgumentException('فرمت توکن BotFather معتبر نیست.');
            $stmt = $pdo->prepare('SELECT * FROM yazid_bot_instances WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) throw new RuntimeException('ربات موردنظر پیدا نشد.');
            $oldToken = ybf_decrypt((string) $row['token_cipher']);
            $botId = (string) $row['bot_id'];
            $expectedFolder = 'bots/y' . $botId;
            if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || (string) $row['folder'] !== $expectedFolder) throw new RuntimeException('ساختار ربات معتبر نیست.');
            $me = ybf_telegram('getMe', [], $newToken);
            if (empty($me['ok']) || (string) ($me['result']['id'] ?? '') !== $botId) throw new RuntimeException('توکن جدید معتبر نیست یا متعلق به همین ربات نیست.');
            $configPath = dirname(__DIR__) . '/' . $expectedFolder . '/config.php';
            $cfg = ybf_read_child_config($configPath);
            $backupConfig = $configPath . '.yazid-backup-' . time();
            $tempConfig = $configPath . '.yazid-new';
            if (!copy($configPath, $backupConfig)) throw new RuntimeException('بکاپ تنظیمات ربات ساخته نشد.');
            try {
                ybf_write_config($tempConfig, (string) $cfg['dbhost'], (string) $cfg['dbname'], (string) $cfg['usernamedb'], (string) $cfg['passworddb'], $newToken, (string) $cfg['adminnumber'], (string) $cfg['domainhosts'], (string) $me['result']['username'], (string) $cfg['factory_parent_dbname']);
                if (!rename($tempConfig, $configPath)) throw new RuntimeException('جایگزینی تنظیمات توکن ناموفق بود.');
                if ((string) $row['status'] === 'active') {
                    $api = ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $expectedFolder . '/index.php?secret=' . $row['webhook_secret']], $newToken);
                } else {
                    $api = ybf_telegram('deleteWebhook', [], $newToken);
                }
                if (empty($api['ok'])) throw new RuntimeException($api['description'] ?? 'ثبت توکن جدید در تلگرام ناموفق بود.');
                $pdo->prepare('UPDATE yazid_bot_instances SET token_cipher = ?, bot_username = ? WHERE id = ?')->execute([ybf_encrypt($newToken), (string) $me['result']['username'], $id]);
                @unlink($backupConfig);
                $message = 'توکن ربات @' . $me['result']['username'] . ' با موفقیت تغییر کرد.';
            } catch (Throwable $rotateError) {
                @unlink($tempConfig);
                @copy($backupConfig, $configPath);
                if ((string) $row['status'] === 'active') {
                    try { ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $expectedFolder . '/index.php?secret=' . $row['webhook_secret']], $oldToken); } catch (Throwable $ignored) {}
                }
                throw $rotateError;
            }
        } elseif ($action === 'card_save' || $action === 'card_remove') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT bot_id, folder FROM yazid_bot_instances WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('ربات نماینده پیدا نشد.');
            $botId = (string) $row['bot_id'];
            $expectedFolder = 'bots/y' . $botId;
            if (!preg_match('/^[1-9]\\d{4,14}$/', $botId) || (string) $row['folder'] !== $expectedFolder) {
                throw new RuntimeException('مسیر دیتابیس ربات معتبر نیست.');
            }
            $child = ybf_read_child_config(dirname(__DIR__) . '/' . $expectedFolder . '/config.php');
            $childPdo = new PDO(
                'mysql:host=' . $child['dbhost'] . ';dbname=' . $child['dbname'] . ';charset=utf8mb4',
                $child['usernamedb'],
                $child['passworddb'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
            $childPdo->exec("CREATE TABLE IF NOT EXISTS card_number (cardnumber varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci PRIMARY KEY, namecard varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if ($action === 'card_remove') {
                $childPdo->exec('DELETE FROM card_number');
                $message = 'شماره کارت ربات نماینده حذف شد؛ پرداخت کارت‌به‌کارت برای آن غیرفعال شد.';
            } else {
                $card = preg_replace('/[\\s-]+/', '', (string) ($_POST['card_number'] ?? ''));
                $holder = trim((string) ($_POST['card_holder'] ?? ''));
                $template = trim((string) ($_POST['card_message'] ?? ''));
                if (!preg_match('/^\\d{16}$/', $card)) throw new InvalidArgumentException('شماره کارت باید دقیقاً ۱۶ رقم باشد.');
                if ($holder === '' || mb_strlen($holder, 'UTF-8') > 100) throw new InvalidArgumentException('نام صاحب کارت را وارد کن.');
                if ($template === '') $template = "💳 <b>پرداخت کارت‌به‌کارت</b>\\n\\nمبلغ: {price}\\nشماره کارت: <code>{card_number}</code>\\nبه نام: {name_card}\\n\\nپس از واریز، رسید را ارسال کن.";
                if (mb_strlen($template, 'UTF-8') > 3500) throw new InvalidArgumentException('متن راهنمای پرداخت بیش از حد طولانی است.');
                $childPdo->beginTransaction();
                $childPdo->exec('DELETE FROM card_number');
                $childPdo->prepare('INSERT INTO card_number (cardnumber, namecard) VALUES (?, ?)')->execute([$card, $holder]);
                $cfg = $childPdo->query("SELECT value FROM config WHERE scope = 'setting' AND name = 'text_edit' LIMIT 1")->fetchColumn();
                $overrides = json_decode((string) $cfg, true);
                if (!is_array($overrides)) $overrides = [];
                if (!isset($overrides['fa']) || !is_array($overrides['fa'])) $overrides['fa'] = [];
                if (!isset($overrides['fa']['textbot']) || !is_array($overrides['fa']['textbot'])) $overrides['fa']['textbot'] = [];
                $overrides['fa']['textbot']['cart'] = $template;
                $childPdo->prepare("INSERT INTO config (scope, name, value) VALUES ('setting', 'text_edit', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([json_encode($overrides, JSON_UNESCAPED_UNICODE)]);
                $childPdo->commit();
                $message = 'شماره کارت، نام صاحب کارت و متن پرداخت برای ربات نماینده ذخیره شد.';
            }
            $childPdo = null;
        } elseif ($action === 'status') {
            $id = (int) ($_POST['id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');
            if (!in_array($status, ['active', 'paused'], true)) throw new RuntimeException('وضعیت انتخاب‌شده معتبر نیست.');
            $stmt = $pdo->prepare('SELECT * FROM yazid_bot_instances WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) throw new RuntimeException('ربات موردنظر پیدا نشد.');
            $token = ybf_decrypt((string) $row['token_cipher']);
            if ($status === 'paused') $api = ybf_telegram('deleteWebhook', [], $token);
            else $api = ybf_telegram('setWebhook', ['url' => 'https://' . $domainhosts . '/' . $row['folder'] . '/index.php?secret=' . $row['webhook_secret']], $token);
            if (empty($api['ok'])) throw new RuntimeException($api['description'] ?? 'عملیات تلگرام ناموفق بود.');
            $pdo->prepare('UPDATE yazid_bot_instances SET status = ? WHERE id = ?')->execute([$status, $id]);
            $message = $status === 'paused' ? 'ربات متوقف شد.' : 'ربات دوباره فعال شد.';
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM yazid_bot_instances WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) throw new RuntimeException('ربات موردنظر پیدا نشد.');
            $token = ybf_decrypt((string) $row['token_cipher']);
            $botId = (string) $row['bot_id'];
            $expectedDb = 'yazid_bot_' . $botId;
            $expectedFolder = 'bots/y' . $botId;
            if (!preg_match('/^[1-9]\d{4,14}$/', $botId) || (string) $row['db_name'] !== $expectedDb || (string) $row['folder'] !== $expectedFolder) throw new RuntimeException('ساختار قدیمی یا نامعتبر است؛ حذف خودکار برای جلوگیری از آسیب متوقف شد.');
            $pdo->prepare("UPDATE yazid_bot_instances SET status = 'deleting' WHERE id = ?")->execute([$id]);
            ybf_telegram('deleteWebhook', ['drop_pending_updates' => true], $token);
            ybf_db_helper(['action' => 'delete', 'bot_id' => $botId]);
            ybf_remove_tree(dirname(__DIR__) . '/' . $expectedFolder);
            $pdo->prepare('DELETE FROM yazid_bot_instances WHERE id = ?')->execute([$id]);
            $message = 'ربات، فایل‌ها و دیتابیس اختصاصی آن حذف شدند.';
        }
    } catch (Throwable $e) {
        $messageType = 'error';
        $message = $e->getMessage();
    }
}

$bots = $pdo->query('SELECT id, bot_username, admin_id, status, created_at FROM yazid_bot_instances ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'ربات‌ساز اختصاصی YAZID';
$pageLede = 'ساخت و مدیریت ربات‌های مستقل';
$activeNav = 'bot_factory';
include __DIR__ . '/inc/layout_head.php';
?>
<style>
.factory-hero{padding:22px;border:1px solid rgba(64,171,255,.24);border-radius:18px;background:linear-gradient(125deg,#102f50,#10223c);margin-bottom:16px}
.factory-hero h2{margin:0 0 7px;font-size:20px}.factory-hero p{margin:0;color:var(--mute);font-size:12px;line-height:2}
.factory-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.factory-field{display:block;font-size:12px;color:var(--mute);margin:12px 0}.factory-field input{display:block;width:100%;margin-top:7px;padding:12px;border-radius:10px;border:1px solid var(--bd);background:var(--sf);color:var(--tx);font:inherit}
.factory-actions{display:flex;gap:8px;flex-wrap:wrap}.factory-actions form{display:inline}.factory-bot{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px;border:1px solid var(--bd);border-radius:13px;background:var(--sf);margin:9px 0}.factory-bot strong,.factory-bot small{display:block}.factory-bot small{color:var(--mute);font-size:11px;margin-top:5px}.factory-status{font-size:11px;color:#39c99b}.factory-status.paused{color:#e6a84b}.factory-note{font-size:11px;color:var(--mute);line-height:2}.factory-danger{background:#542a35!important;color:#ffdce3!important}
@media(max-width:600px){.factory-grid{grid-template-columns:1fr}.factory-bot{align-items:flex-start;flex-direction:column}}
</style>
<div class="factory-hero">
  <div style="font-size:11px;color:#75caff;font-weight:800;letter-spacing:1px">YAZID BOT FACTORY</div>
  <h2>ربات اختصاصی خودت رو بساز</h2>
  <p>فقط توکن BotFather و آیدی عددی مدیر را وارد کن. هر نماینده در مجموع حداکثر ۳ ربات دارد؛ ربات قدیمی نماینده هم جزو همین سهمیه حساب می‌شود. برای هر ربات فایل‌ها و دیتابیس جداگانه ساخته می‌شود؛ کاربران، سفارش‌ها و گزارش‌های ربات اصلی کپی نمی‌شوند.</p>
</div>
<?php if ($message !== ''): ?>
<div class="card" style="margin-bottom:14px;border-color:<?= $messageType === 'error' ? '#d45a6b' : '#31b98b' ?>"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<div class="card fade-up" style="margin-bottom:14px">
  <h3 style="margin-top:0">بررسی سلامت ربات‌ساز</h3>
  <p class="factory-note">قبل از ساخت ربات، دسترسی PHP، ابزار دیتابیس، مجوزهای www-data و اتصال MySQL را بررسی کن.</p>
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="healthcheck">
    <button class="btn btn-ghost" type="submit">🔍 اجرای تست کامل ربات‌ساز</button>
  </form>
  <?php if ($factoryChecks): ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px;margin-top:14px">
      <?php foreach ($factoryChecks as $name => $check): ?>
        <div class="factory-note" style="padding:10px;border:1px solid var(--bd);border-radius:10px">
          <strong style="color:<?= !empty($check['ok']) ? '#39c99b' : '#e16b7b' ?>"><?= !empty($check['ok']) ? '✓' : '✕' ?> <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></strong>
          <div><?= htmlspecialchars((string) ($check['detail'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<div class="card fade-up">
  <h3 style="margin-top:0">ساخت ربات جدید</h3>
  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="create">
    <div class="factory-grid">
      <label class="factory-field">توکن ربات از BotFather<input type="password" name="bot_token" required minlength="30" autocomplete="new-password" placeholder="123456789:••••••••••••••••"></label>
      <label class="factory-field">آیدی عددی مدیر<input type="text" name="admin_id" required inputmode="numeric" pattern="[0-9]{5,20}" placeholder="مثلاً 123456789"></label>
    </div>
    <p class="factory-note">توکن قبل از ذخیره رمزنگاری می‌شود و در صفحه مدیریت نمایش داده نمی‌شود. ابتدا با تلگرام اعتبارسنجی می‌شود.</p>
    <button class="btn btn-primary" type="submit">ساخت و راه‌اندازی ربات</button>
  </form>
</div>
<div class="card fade-up" style="margin-top:15px;margin-bottom:15px">
  <h3 style="margin-top:0">همگام‌سازی ظاهر ربات‌های نمایندگی</h3>
  <p class="factory-note">متن‌های ویرایش‌شده، ایموجی‌های Premium و رنگ مستقل دکمه‌ها از ربات اصلی به ربات‌های ساخته‌شده منتقل می‌شوند؛ اطلاعات مشتری، سفارش، کیف پول و تنظیمات اتصال دست‌نخورده می‌مانند.</p>
  <form method="post" onsubmit="return confirm('فقط متن‌ها و ظاهر ربات‌های ساخته‌شده با ربات اصلی همگام شود؟')">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="sync_customizations">
    <button class="btn btn-primary" type="submit">✨ همگام‌سازی متن‌ها و ایموجی‌های Premium</button>
  </form>
</div>
<div class="card fade-up" style="margin-top:15px">
  <h3 style="margin-top:0">مدیریت ربات‌های ساخته‌شده <span class="tag"><?= count($bots) ?></span></h3>
  <?php if (!$bots): ?><p class="factory-note">هنوز رباتی ساخته نشده است.</p><?php endif; ?>
  <?php foreach ($bots as $bot): ?>
    <div class="factory-bot">
      <div>
        <strong>@<?= htmlspecialchars($bot['bot_username'], ENT_QUOTES, 'UTF-8') ?></strong>
        <small>مدیر: <?= htmlspecialchars($bot['admin_id'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($bot['created_at'], ENT_QUOTES, 'UTF-8') ?></small>
        <small class="factory-status <?= $bot['status'] === 'paused' ? 'paused' : '' ?>"><?= $bot['status'] === 'paused' ? 'متوقف' : 'فعال' ?></small>
      </div>
      <details style="margin-top:12px">
        <summary class="btn btn-ghost btn-sm" style="cursor:pointer">💳 تنظیم کارت‌به‌کارت این نماینده</summary>
        <form method="post" class="factory-grid" style="padding:12px;max-width:760px">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="card_save"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
          <label class="factory-field">شماره کارت ۱۶ رقمی<input class="input" name="card_number" inputmode="numeric" pattern="[0-9 -]{16,24}" required placeholder="6037 0000 0000 0000"></label>
          <label class="factory-field">نام صاحب کارت<input class="input" name="card_holder" maxlength="100" required placeholder="نام و نام خانوادگی"></label>
          <label class="factory-field" style="grid-column:1/-1">متن قابل ویرایش پرداخت<textarea class="input" name="card_message" rows="5" style="width:100%">💳 <b>پرداخت کارت‌به‌کارت</b>

مبلغ: {price}
شماره کارت: <code>{card_number}</code>
به نام: {name_card}

پس از واریز، رسید را ارسال کن.</textarea><small class="factory-note">جای‌نگهدارها: {price} ، {card_number} ، {name_card}</small></label>
          <button class="btn btn-primary" type="submit">ذخیره تنظیمات پرداخت</button>
        </form>
        <form method="post" onsubmit="return confirm('شماره کارت این نماینده حذف و پرداخت کارت‌به‌کارت غیرفعال شود؟')">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="card_remove"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
          <button class="btn btn-ghost btn-sm factory-danger" type="submit">حذف شماره کارت</button>
        </form>
      </details>
      <div class="factory-actions">
        <a class="btn btn-ghost btn-sm" href="https://t.me/<?= rawurlencode($bot['bot_username']) ?>" target="_blank" rel="noopener">باز کردن ربات</a>
        <form method="post" onsubmit="return confirm('فایل‌های برنامه این ربات از نسخه اصلی YAZID همگام شود؟')">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="update_source"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
          <button class="btn btn-ghost btn-sm" type="submit">آپدیت فایل‌ها</button>
        </form>
        <details style="display:inline-block">
          <summary class="btn btn-ghost btn-sm" style="cursor:pointer">تغییر توکن</summary>
          <form method="post" style="padding:10px;min-width:240px">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="rotate_token"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
            <input class="input" type="password" name="new_token" required minlength="30" autocomplete="new-password" placeholder="توکن جدید BotFather">
            <button class="btn btn-primary btn-sm" type="submit" style="margin-top:8px">ذخیره توکن جدید</button>
          </form>
        </details>
        <form method="post">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
          <input type="hidden" name="status" value="<?= $bot['status'] === 'active' ? 'paused' : 'active' ?>">
          <button class="btn btn-ghost btn-sm" type="submit"><?= $bot['status'] === 'active' ? '⏸ توقف ربات' : '▶️ فعال‌سازی ربات' ?></button>
        </form>
        <form method="post" onsubmit="return confirm('ربات، دیتابیس و اطلاعات همین ربات برای همیشه حذف شود؟')">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $bot['id'] ?>">
          <button class="btn btn-ghost btn-sm factory-danger" type="submit">حذف کامل</button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/inc/layout_foot.php'; ?>
