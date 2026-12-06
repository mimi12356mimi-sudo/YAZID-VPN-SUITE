<?php
require_once 'vendor/autoload.php';
require 'config.php';
ini_set('error_log', 'error_log');

const MIN_PHP_VERSION = PHP_VERSION_ID >= 80500 ? '8.5.12' : '8.4.27';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

#-----------shell helper utilities------------#
function assertSqlIdentifier($name, $allowFieldExpr = false)
{
    if ($name === null) {
        return;
    }
    // Identifiers (table/column names) cannot be bound as parameters, so they
    // are validated against a strict allow-list to prevent SQL injection.
    $pattern = $allowFieldExpr ? '/^[\p{L}\p{N}_*,()\s.`]+$/u' : '/^[\p{L}\p{N}_.`]+$/u';
    if (!preg_match($pattern, (string) $name)) {
        error_log('Blocked unsafe SQL identifier: ' . $name);
        throw new InvalidArgumentException('Invalid SQL identifier');
    }
}
function isShellExecAvailable()
{
    static $isAvailable;

    if ($isAvailable !== null) {
        return $isAvailable;
    }

    if (!function_exists('shell_exec')) {
        $isAvailable = false;
        return $isAvailable;
    }

    $disabledFunctions = ini_get('disable_functions');
    if (!empty($disabledFunctions) && stripos($disabledFunctions, 'shell_exec') !== false) {
        $isAvailable = false;
        return $isAvailable;
    }

    $isAvailable = true;
    return $isAvailable;
}

function isExecAvailable()
{
    static $isAvailable;

    if ($isAvailable !== null) {
        return $isAvailable;
    }

    if (!function_exists('exec')) {
        $isAvailable = false;
        return $isAvailable;
    }

    $disabledFunctions = ini_get('disable_functions');
    if (!empty($disabledFunctions) && preg_match('/(^|,)\s*exec\s*(,|$)/i', $disabledFunctions)) {
        $isAvailable = false;
        return $isAvailable;
    }

    $isAvailable = true;
    return $isAvailable;
}

function getCrontabBinary()
{
    static $resolvedPath;

    if ($resolvedPath !== null) {
        return $resolvedPath ?: null;
    }

    $candidateDirectories = [
        '/usr/local/bin',
        '/usr/bin',
        '/bin',
        '/usr/sbin',
        '/sbin',
    ];

    foreach ($candidateDirectories as $directory) {
        $executablePath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'crontab';
        if (@is_file($executablePath) && @is_executable($executablePath)) {
            $resolvedPath = $executablePath;
            return $resolvedPath;
        }
    }

    $knownPaths = ['/usr/bin/crontab', '/usr/sbin/crontab', '/bin/crontab'];
    if (isShellExecAvailable()) {
        $whichOutput = @shell_exec('command -v crontab 2>/dev/null');
        if (is_string($whichOutput)) {
            $whichOutput = trim($whichOutput);
            if ($whichOutput !== '') {
                $resolvedPath = $whichOutput;
                return $resolvedPath;
            }
        }
        foreach ($knownPaths as $knownPath) {
            $probe = @shell_exec('test -x ' . escapeshellarg($knownPath) . ' && printf %s ' . escapeshellarg($knownPath));
            if (is_string($probe) && trim($probe) === $knownPath) {
                $resolvedPath = $knownPath;
                return $resolvedPath;
            }
        }
    }

    $resolvedPath = '';
    error_log('Unable to locate the crontab executable on this system.');

    return null;
}

function runShellCommand($command)
{
    if (!isShellExecAvailable()) {
        error_log('shell_exec is not available; unable to run command: ' . $command);
        return null;
    }

    if (getenv('PATH') === false || trim((string) getenv('PATH')) === '') {
        putenv('PATH=/usr/local/bin:/usr/bin:/bin');
    }

    return shell_exec($command);
}

function deleteDirectory($directory)
{
    if (!file_exists($directory)) {
        return true;
    }

    if (!is_dir($directory)) {
        return @unlink($directory);
    }

    $items = scandir($directory);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            if (!deleteDirectory($path)) {
                return false;
            }
        } else {
            if (!@unlink($path)) {
                return false;
            }
        }
    }

    return @rmdir($directory);
}

function ensureTableUtf8mb4($table)
{
    global $pdo;

    try {
        $stmt = $pdo->prepare('SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$table]);
        $currentCollation = $stmt->fetchColumn();

        if ($currentCollation === false) {
            error_log("Failed to detect current collation for table {$table}");
            return false;
        }

        if (stripos((string) $currentCollation, 'utf8mb4') === 0) {
            return true;
        }

        $pdo->exec("ALTER TABLE `{$table}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return true;
    } catch (PDOException $e) {
        error_log('Failed to convert table to utf8mb4: ' . $e->getMessage());
        return false;
    }
}

function ensureCardNumberTableSupportsUnicode()
{
    global $pdo;

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return;
    }

    try {
        $pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");

        $createQuery = "CREATE TABLE IF NOT EXISTS card_number (" .
            "cardnumber varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci PRIMARY KEY," .
            "namecard varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL" .
            ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $pdo->exec($createQuery);

        ensureTableUtf8mb4('card_number');

        $columnInfo = $pdo->query("SHOW FULL COLUMNS FROM card_number WHERE Field IN ('cardnumber', 'namecard')");
        if ($columnInfo instanceof PDOStatement) {
            while ($column = $columnInfo->fetch(PDO::FETCH_ASSOC)) {
                $collation = $column['Collation'] ?? '';
                if (!is_string($collation) || stripos($collation, 'utf8mb4') === false) {
                    $field = $column['Field'];
                    $type = $field === 'cardnumber' ? 'varchar(500)' : 'varchar(1000)';
                    $alter = sprintf(
                        "ALTER TABLE card_number MODIFY %s %s CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci%s",
                        $field,
                        $type,
                        $field === 'cardnumber' ? ' PRIMARY KEY' : ' NOT NULL'
                    );
                    $pdo->exec($alter);
                }
            }
        }
    } catch (\Throwable $e) {
        error_log('Unexpected error while ensuring card_number utf8mb4 compatibility: ' . $e->getMessage());
    }
}

function normaliseUpdateValue($value)
{
    if (is_array($value) || is_object($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $value;
}

function copyDirectoryContents($source, $destination)
{
    if (!is_dir($source)) {
        return false;
    }

    if (!is_dir($destination) && !mkdir($destination, 0777, true) && !is_dir($destination)) {
        return false;
    }

    $items = scandir($source);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $sourcePath = $source . DIRECTORY_SEPARATOR . $item;
        $destinationPath = $destination . DIRECTORY_SEPARATOR . $item;

        if (is_dir($sourcePath)) {
            if (!copyDirectoryContents($sourcePath, $destinationPath)) {
                return false;
            }
        } else {
            if (!@copy($sourcePath, $destinationPath)) {
                return false;
            }
        }
    }

    return true;
}

#-----------function------------#
function syncReportTopics($chatId, $textbotlang)
{
    $topicNames = [
        'buyreport' => $textbotlang['Admin']['report']['btnPurchaseReports'],
        'otherservice' => $textbotlang['Admin']['report']['btnServicePurchase'],
        'reporttest' => $textbotlang['Admin']['report']['btnTestAccount'],
        'otherreport' => $textbotlang['Admin']['report']['btnOther'],
        'errorreport' => $textbotlang['Admin']['report']['btnErrors'],
        'paymentreport' => $textbotlang['Admin']['report']['btnFinancial'],
        'depositreport' => $textbotlang['Admin']['report']['btnDeposits'] ?? 'واریزی ها',
        'porsantreport' => $textbotlang['Admin']['affiliates']['titleTopic'],
        'reportnight' => $textbotlang['Admin']['report']['reportNight'],
        'reportcron' => $textbotlang['Admin']['report']['reportCron'],
        'backupfile' => $textbotlang['Admin']['report']['btnBackup'],
    ];
    $topicNames['agentreport'] = $textbotlang['Admin']['report']['btnAgents'] ?? '🤝 Agent reports';
    foreach ($topicNames as $report => $name) {
        $topicId = intval(config_get('topic', $report) ?? 0);
        if ($topicId > 0) {
            $editTopic = telegram('editForumTopic', ['chat_id' => $chatId, 'message_thread_id' => $topicId, 'name' => $name]);
            if ($editTopic['ok'] || str_contains($editTopic['description'] ?? '', 'TOPIC_NOT_MODIFIED')) {
                continue;
            }
        }
        $createForumTopic = telegram('createForumTopic', ['chat_id' => $chatId, 'name' => $name]);
        if (!$createForumTopic['ok']) {
            return false;
        }
        config_set('topic', $report, $createForumTopic['result']['message_thread_id']);
    }
    return true;
}
function sendReceiptToReportTopic(string $messageText, string $photoId = '', string $photoCaption = '', string $replyMarkup = ''): bool
{
    $setting = config_all('setting');
    $chatId = (string) ($setting['Channel_Report'] ?? '');
    if (isTelegramChatIdEmpty($chatId)) {
        return false;
    }

    $payloadBase = ['chat_id' => $chatId];
    $topicId = (int) (config_get('topic', 'depositreport') ?? 0);
    if ($topicId > 0) {
        $payloadBase['message_thread_id'] = $topicId;
    }

    $ok = true;
    if ($photoId !== '') {
        $photoPayload = $payloadBase + [
            'photo' => $photoId,
            'caption' => $photoCaption !== '' ? $photoCaption : '🧾 رسید پرداخت کاربر',
            'parse_mode' => 'HTML',
        ];
        $photoResult = telegram('sendphoto', $photoPayload);
        $ok = $ok && !empty($photoResult['ok']);
    }

    if (trim($messageText) !== '') {
        $messagePayload = $payloadBase + [
            'text' => $messageText,
            'parse_mode' => 'HTML',
        ];
        if ($replyMarkup !== '') {
            $messagePayload['reply_markup'] = $replyMarkup;
        }
        $messageResult = telegram('sendmessage', $messagePayload);
        $ok = $ok && !empty($messageResult['ok']);
    }

    return $ok;
}
function sendAgentReport(string $message): bool
{
    $setting = config_all('setting');
    $chatId = (string) ($setting['Channel_Report'] ?? '');
    if ($chatId === '') return false;
    $topicId = (int) (config_get('topic', 'agentreport') ?? 0);
    $payload = ['chat_id' => $chatId, 'text' => $message, 'parse_mode' => 'HTML'];
    if ($topicId > 0) $payload['message_thread_id'] = $topicId;
    $result = telegram('sendmessage', $payload);
    return !empty($result['ok']);
}
function step($step, $from_id)
{
    global $pdo;
    $stmt = $pdo->prepare('UPDATE user SET step = ? WHERE id = ?');
    $stmt->execute([$step, $from_id]);
    clearSelectCache('user');
}
function determineColumnTypeFromValue($value)
{
    if (is_bool($value)) {
        return 'TINYINT(1)';
    }

    if (is_int($value)) {
        return 'INT(11)';
    }

    if (is_float($value)) {
        return 'DOUBLE';
    }

    if ($value === null) {
        return 'VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    if (is_string($value)) {
        if (function_exists('mb_strlen')) {
            $length = mb_strlen($value, 'UTF-8');
        } else {
            $length = strlen($value);
        }

        if ($length <= 191) {
            return 'VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }

        if ($length <= 500) {
            return 'VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }

        return 'TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    return 'TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
}
function ensureColumnExistsForUpdate($tableName, $fieldName, $valueSample = null)
{
    global $pdo;

    static $knownColumns = [];
    $columnKey = $tableName . '.' . $fieldName;
    if (isset($knownColumns[$columnKey])) {
        return;
    }

    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $stmt->execute([$tableName, $fieldName]);
        if ((int) $stmt->fetchColumn() > 0) {
            $knownColumns[$columnKey] = true;
            return;
        }

        $datatype = determineColumnTypeFromValue($valueSample);

        $defaultValue = null;
        if (is_bool($valueSample)) {
            $defaultValue = $valueSample ? '1' : '0';
        } elseif (is_scalar($valueSample) && $valueSample !== null) {
            $defaultValue = (string) $valueSample;
        }

        addFieldToTable($tableName, $fieldName, $defaultValue, $datatype);
        $knownColumns[$columnKey] = true;
    } catch (PDOException $e) {
        error_log('Failed to ensure column exists: ' . $e->getMessage());
    }
}
function update($table, $field, $newValue, $whereField = null, $whereValue = null)
{
    global $pdo, $user;

    assertSqlIdentifier($table);
    assertSqlIdentifier($field, true);
    assertSqlIdentifier($whereField);

    $valueToStore = normaliseUpdateValue($newValue);

    ensureColumnExistsForUpdate($table, $field, $valueToStore);

    $executeUpdate = function ($value) use ($pdo, $table, $field, $whereField, $whereValue) {
        if ($whereField !== null) {
            $stmt = $pdo->prepare("UPDATE $table SET $field = ? WHERE $whereField = ?");
            $stmt->execute([$value, $whereValue]);
        } else {
            $stmt = $pdo->prepare("UPDATE $table SET $field = ?");
            $stmt->execute([$value]);
        }
    };

    try {
        $executeUpdate($valueToStore);
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Incorrect string value') !== false) {
            $tableConverted = ensureTableUtf8mb4($table);
            if ($tableConverted) {
                try {
                    $executeUpdate($valueToStore);
                } catch (PDOException $retryException) {
                    error_log('Retry after charset conversion failed: ' . $retryException->getMessage());
                    throw $retryException;
                }
            } else {
                $fallbackValue = is_string($valueToStore) ? @iconv('UTF-8', 'UTF-8//IGNORE', $valueToStore) : $valueToStore;
                if ($fallbackValue === false) {
                    $fallbackValue = '';
                }
                $executeUpdate($fallbackValue);
            }
        } else {
            throw $e;
        }
    }

    $date = date("Y-m-d H:i:s");
    if (!isset($user['step'])) {
        $user['step'] = '';
    }
    $sensitiveFields = ['password', 'token', 'password_panel', 'secret_code', 'datelogin'];
    $logValue = in_array(strtolower((string) $field), $sensitiveFields, true)
        ? '[redacted]'
        : (is_scalar($valueToStore) ? $valueToStore : json_encode($valueToStore, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $logss = "{$table}_{$field}_{$logValue}_{$whereField}_{$whereValue}_{$user['step']}_$date";
    if ($field != "message_count" && $field != "last_message_time") {
        $logDir = __DIR__ . '/storage';
        if (is_dir($logDir) || @mkdir($logDir, 0775, true)) {
            @file_put_contents($logDir . '/log.txt', "\n" . $logss, @filesize($logDir . '/log.txt') > 5 * 1024 * 1024 ? 0 : FILE_APPEND);
        }
    }

    clearSelectCache($table);
}
function &getSelectCacheStore()
{
    static $store = [
    'results' => [],
    'tableIndex' => [],
    ];

    return $store;
}

function clearSelectCache($table = null)
{
    $store = &getSelectCacheStore();

    if ($table === null) {
        $store['results'] = [];
        $store['tableIndex'] = [];
        return;
    }

    if (!isset($store['tableIndex'][$table])) {
        return;
    }

    foreach (array_keys($store['tableIndex'][$table]) as $cacheKey) {
        unset($store['results'][$cacheKey]);
    }

    unset($store['tableIndex'][$table]);
}

function select($table, $field, $whereField = null, $whereValue = null, $type = "select", $options = [])
{
    global $pdo;

    assertSqlIdentifier($table);
    assertSqlIdentifier($field, true);
    assertSqlIdentifier($whereField);

    $useCache = true;
    if (is_array($options) && array_key_exists('cache', $options)) {
        $useCache = (bool) $options['cache'];
    }

    $cacheKey = null;
    if ($useCache) {
        $cacheKey = hash('sha256', json_encode([
            $table,
            $field,
            $whereField,
            $whereValue,
            $type,
        ], JSON_UNESCAPED_UNICODE));

        $store = &getSelectCacheStore();
        if (isset($store['results'][$cacheKey])) {
            return $store['results'][$cacheKey];
        }
    }

    if ($type == "count") {
        $query = "SELECT COUNT(*) FROM $table";
    } else {
        $query = "SELECT $field FROM $table";
    }

    if ($whereField !== null) {
        $query .= " WHERE $whereField = :whereValue";
    }

    if (in_array($table, ['product', 'marzban_panel', 'category'], true) && ($type == "fetchAll" || $type == "FETCH_COLUMN")) {
        $query .= " ORDER BY $table.display_order, $table.id";
    }

    if ($type != "count" && $type != "fetchAll" && $type != "FETCH_COLUMN") {
        $query .= " LIMIT 1";
    }

    $result = null;
    $queryFailed = false;
    try {
        $stmt = $pdo->prepare($query);
        if ($whereField !== null) {
            $stmt->bindParam(':whereValue', $whereValue, PDO::PARAM_STR);
        }

        $stmt->execute();
        if ($type == "count") {
            $result = (int) $stmt->fetchColumn();
        } elseif ($type == "FETCH_COLUMN") {
            $results = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($table === 'admin' && $field === 'id_admin') {
                global $adminnumber;
                if (!is_array($results)) {
                    $results = [];
                }

                $results = array_values(array_unique(array_filter($results, function ($value) {
                    return $value !== null && $value !== '';
                })));

                if (empty($results) && isset($adminnumber) && $adminnumber !== '') {
                    $results[] = (string) $adminnumber;
                }
            }
            $result = $results;
        } elseif ($type == "fetchAll") {
            $result = $stmt->fetchAll();
        } else {
            $fetched = $stmt->fetch(PDO::FETCH_ASSOC);
            $result = $fetched === false ? null : $fetched;
        }
    } catch (PDOException $e) {
        $queryFailed = true;
        error_log("Query failed: " . $e->getMessage());
    }

    if (!$queryFailed && $useCache && $cacheKey !== null) {
        $store = &getSelectCacheStore();
        $store['results'][$cacheKey] = $result;
        if (!isset($store['tableIndex'][$table])) {
            $store['tableIndex'][$table] = [];
        }
        $store['tableIndex'][$table][$cacheKey] = true;
    }

    return $result;
}

function agentPaymentSettingsForToken(string $token): array
{
    global $pdo;
    static $cache = [];
    $token = trim($token);
    if ($token === '') return [];
    if (array_key_exists($token, $cache)) return $cache[$token];
    try {
        $stmt = $pdo->prepare("SELECT setting FROM botsaz WHERE bot_token = ? LIMIT 1");
        $stmt->execute([$token]);
        $raw = $stmt->fetchColumn();
        $settings = is_string($raw) ? json_decode($raw, true) : [];
        $storedPayment = is_array($settings) && is_array($settings['agent_payment'] ?? null) ? $settings['agent_payment'] : [];

        // Never inherit a missing reseller credential or gateway option from
        // the main bot's global pay scope. Empty tenant values deliberately
        // shadow global values until this reseller enters its own settings.
        $tenantPaymentKeys = [
            'Cartstatus', 'nowpaymentstatus', 'statusnowpayment', 'statusSwapWallet', 'statustarnado',
            'statusiranpay4', 'statusiranpay3', 'statusaqayepardakht', 'zarinpalstatus', 'variza_status',
            'digistatus', 'statusstar',
            'minbalancecart', 'maxbalancecart', 'chashbackcart', 'helpcart',
            'apinowpayment', 'minbalanceplisio', 'maxbalanceplisio', 'chashbackplisio', 'helpplisio',
            'marchent_tronseller', 'minbalancenowpayment', 'maxbalancenowpayment', 'cashbacknowpayment', 'helpnowpayment',
            'marchent_floypay', 'minbalanceiranpay1', 'maxbalanceiranpay1', 'chashbackiranpay1', 'helpiranpay1',
            'apiternado', 'minbalanceiranpay2', 'maxbalanceiranpay2', 'feeternado', 'feestatusternado', 'chashbackiranpay2', 'helpiranpay2',
            'apiiranpay', 'walletaddress', 'minbalanceiranpay', 'maxbalanceiranpay', 'chashbackiranpay3', 'helpiranpay3',
            'apiiranpay4', 'endpointiranpay4', 'minbalanceiranpay4', 'maxbalanceiranpay4', 'dailylimitiranpay4', 'chashbackiranpay4', 'helpiranpay4',
            'merchant_id_aqayepardakht', 'minbalanceaqayepardakht', 'maxbalanceaqayepardakht', 'chashbackaqaypardokht', 'helpaqayepardakht',
            'merchant_zarinpal', 'minbalancezarinpal', 'maxbalancezarinpal', 'chashbackzarinpal', 'helpzarinpal',
            'variza_api_token', 'variza_webhook_secret', 'minbalancevariza', 'maxbalancevariza', 'chashbackvariza', 'helpvariza',
            'minbalancedigitaltron', 'maxbalancedigitaltron', 'helpofflinearze',
            'minbalancestar', 'maxbalancestar', 'chashbackstar', 'helpstar',
        ];
        $payment = array_fill_keys($tenantPaymentKeys, '');
        $payment = array_merge($payment, $storedPayment);
        return $cache[$token] = $payment;
    } catch (Throwable $e) {
        error_log('Unable to load reseller payment settings: ' . $e->getMessage());
        return $cache[$token] = [];
    }
}

function setPaymentBotContext($paymentOrToken): void
{
    $token = is_array($paymentOrToken)
        ? trim((string)($paymentOrToken['bottype'] ?? ''))
        : trim((string)$paymentOrToken);
    if ($token === '') {
        unset($GLOBALS['paymentBotTokenOverride'], $GLOBALS['telegramBotTokenOverride']);
        return;
    }
    $GLOBALS['paymentBotTokenOverride'] = $token;
    $GLOBALS['telegramBotTokenOverride'] = $token;
}

function config_all(string $scope, bool $fresh = false): array
{
    global $pdo, $ApiToken;
    static $cache = [];
    if ($fresh || !isset($cache[$scope])) {
        try {
            $stmt = $pdo->prepare("SELECT name, value FROM config WHERE scope = ?");
            $stmt->execute([$scope]);
            $cache[$scope] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            error_log("Query failed: " . $e->getMessage());
            return [];
        }
    }
    $values = $cache[$scope];
    if ($scope === 'pay') {
        $token = trim((string)($GLOBALS['paymentBotTokenOverride'] ?? $ApiToken ?? ''));
        if ($token !== '') $values = array_merge($values, agentPaymentSettingsForToken($token));
    }
    if ($scope === 'setting' && !empty($GLOBALS['paymentBotTokenOverride'])) {
        $stmt = $pdo->prepare("SELECT setting FROM botsaz WHERE bot_token = ? LIMIT 1");
        $stmt->execute([$GLOBALS['paymentBotTokenOverride']]);
        $raw = $stmt->fetchColumn();
        $agentSettings = is_string($raw) ? json_decode($raw, true) : [];
        if (is_array($agentSettings)) {
            $values['Channel_Report'] = trim((string)($agentSettings['agent_report_group'] ?? ''));
            if (isset($agentSettings['channel'])) $values['channel'] = $agentSettings['channel'];
        }
    }
    if ($scope === 'topic' && !empty($GLOBALS['paymentBotTokenOverride'])) {
        $stmt = $pdo->prepare("SELECT setting FROM botsaz WHERE bot_token = ? LIMIT 1");
        $stmt->execute([$GLOBALS['paymentBotTokenOverride']]);
        $raw = $stmt->fetchColumn();
        $agentSettings = is_string($raw) ? json_decode($raw, true) : [];
        $topics = is_array($agentSettings['agent_report_topics'] ?? null) ? $agentSettings['agent_report_topics'] : [];
        if (!empty($topics['payments'])) $values['depositreport'] = $topics['payments'];
        if (!empty($topics['sales'])) $values['buyreport'] = $topics['sales'];
        if (!empty($topics['errors'])) $values['errorreport'] = $topics['errors'];
        if (!empty($topics['other'])) $values['otherservice'] = $topics['other'];
    }
    return $values;
}

function config_get(string $scope, string $name, $default = null)
{
    $all = config_all($scope);
    return array_key_exists($name, $all) ? $all[$name] : $default;
}

function config_set(string $scope, string $name, $value): void
{
    global $pdo;
    if (is_array($value)) {
        $value = json_encode($value, JSON_UNESCAPED_UNICODE);
    }
    $value = $value === null ? null : (string) $value;
    $pdo->prepare("INSERT INTO config (scope, name, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$scope, $name, $value]);
    config_all($scope, true);
}

function rowExists($table, $field, $value)
{
    global $pdo;

    assertSqlIdentifier($table);
    assertSqlIdentifier($field);

    try {
        $stmt = $pdo->prepare("SELECT 1 FROM $table WHERE $field = ? LIMIT 1");
        $stmt->execute([$value]);
        return $stmt->fetchColumn() !== false;
    } catch (PDOException $e) {
        error_log("Query failed: " . $e->getMessage());
        return false;
    }
}
function getPaySettingValue($name, $default = null)
{
    foreach (config_all('pay') as $payName => $payValue) {
        if (strcasecmp(trim((string) $payName), trim((string) $name)) === 0) {
            return $payValue;
        }
    }

    return $default;
}
function generateUUID()
{
    $data = openssl_random_pseudo_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));

    return $uuid;
}
function rate_arze()
{
    $ch = curl_init('https://demo.mirzabot.com/b.php');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    $response = curl_exec($ch);
    if ($response === false) {
        error_log('rate_arze failed: ' . curl_error($ch));
        return null;
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded) || !isset($decoded['result']) || !is_array($decoded['result'])) {
        error_log('rate_arze: unexpected response');
        return null;
    }
    return $decoded['result'];
}
function updatePaymentMessageId($response, $orderId)
{
    if (!is_array($response)) {
        error_log("Failed to send payment message for order {$orderId}: unexpected response");
        return false;
    }

    if (empty($response['ok'])) {
        error_log("Failed to send payment message for order {$orderId}: " . json_encode($response));
        return false;
    }

    if (!isset($response['result']['message_id'])) {
        error_log("Missing message_id for order {$orderId}: " . json_encode($response));
        return false;
    }

    update("payment_report", "message_id", intval($response['result']['message_id']), "id_order", $orderId);
    return true;
}
function nowPayments($payment, $price_amount, $order_id, $order_description)
{
    global $domainhosts;
    $apinowpayments = config_get('pay', "marchent_tronseller");
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://api.nowpayments.io/v1/' . $payment,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT_MS => 7000,
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => 1,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array(
            'x-api-key:' . $apinowpayments,
            'Content-Type: application/json'
        ),
    ));
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode([
        'price_amount' => $price_amount,
        'price_currency' => 'usd',
        'order_id' => $order_id,
        'order_description' => $order_description,
        'ipn_callback_url' => "https://" . $domainhosts . "/payment/nowpayment.php"
    ]));

    $response = curl_exec($curl);
    return json_decode($response, true);
}
function StatusPayment($paymentid)
{
    $apinowpayments = config_get('pay', "marchent_tronseller");
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://api.nowpayments.io/v1/payment/' . $paymentid,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_HTTPHEADER => array(
            'x-api-key:' . $apinowpayments
        ),
    ));
    $response = curl_exec($curl);
    $response = json_decode($response, true);
    return $response;
}
function channel(array $id_channel)
{
    global $from_id;
    $channel_link = array();
    foreach ($id_channel as $channel) {
        if (isTelegramChatIdEmpty($channel)) {
            continue;
        }
        $response = telegram('getChatMember', [
            'chat_id' => $channel,
            'user_id' => $from_id
        ]);
        if ($response['ok']) {
            if (!in_array($response['result']['status'], ['member', 'creator', 'administrator'])) {
                $channel_link[] = $channel;
            }
        }
    }
    if (count($channel_link) == 0) {
        return [];
    } else {
        return $channel_link;
    }
}
function isValidDate($date)
{
    return (strtotime($date) != false);
}
function invoiceBelongsToUser($invoice, $userId)
{
    return is_array($invoice) && isset($invoice['id_user']) && (string) $invoice['id_user'] === (string) $userId;
}
function cubepayFeeValue()
{
    $raw = config_get('pay', "feeternado") ?? '0';

    return (float) str_replace([',', '،'], '', (string) $raw);
}
function cubepayApplyFee($base, $fee)
{
    $base = intval($base);
    if ($fee <= 0) {
        return $base;
    }

    return $fee <= 100
        ? (int) ceil($base * (1 + $fee / 100))
        : $base + (int) round($fee);
}
function cubepayPayableAmount($price)
{
    $status = config_get('pay', "feestatusternado") ?? 'offfeeternado';
    if ($status !== 'onfeeternado') {
        return intval($price);
    }

    return cubepayApplyFee($price, cubepayFeeValue());
}
function abangatewayEndpoint(): ?string
{
    $endpoint = trim((string) getPaySettingValue('endpointiranpay4', ''));
    if ($endpoint === '' || $endpoint === '0') {
        return null;
    }

    $parts = parse_url($endpoint);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
        return null;
    }

    return rtrim($endpoint, '/');
}

function abangatewayCardInvoice($pay, $order_id)
{
    global $textbotlang;

    $number = preg_replace('/\D/', '', (string) ($pay['card']['number'] ?? ''));
    $rial = intval($pay['payable_rial'] ?? 0);
    $toman = intval($pay['payable_toman'] ?? 0);
    $minutes = intval($pay['minutes_left'] ?? 0);
    if (empty($pay['card_in_bot']) || $number === '' || $rial < 1 || $toman < 1 || $minutes < 1) {
        return null;
    }

    $holder = htmlspecialchars(trim((string) ($pay['card']['holder'] ?? '')), ENT_QUOTES, 'UTF-8');
    $bank = trim((string) ($pay['card']['bank'] ?? ''));
    if ($bank !== '') {
        $holder .= ' (' . htmlspecialchars($bank, ENT_QUOTES, 'UTF-8') . ')';
    }

    $lang = $textbotlang['users']['Balance'];
    return [
        'text' => sprintf($lang['abangatewayCardInvoice'], $order_id, $number, $holder, number_format($toman), $rial, $toman, $minutes),
        'keyboard' => json_encode([
            'inline_keyboard' => [
                [['text' => $textbotlang['keyboard']['copyCardNumber'], 'copy_text' => ['text' => $number]]],
                [
                    ['text' => $textbotlang['keyboard']['abangatewayCopyRial'], 'copy_text' => ['text' => (string) $rial]],
                    ['text' => $textbotlang['keyboard']['abangatewayCopyToman'], 'copy_text' => ['text' => (string) $toman]],
                ],
                [['text' => $lang['payments'], 'url' => $pay['payment_link']]],
            ],
        ]),
    ];
}

function createPayiranpay4($price, $order_id, $user_id)
{
    global $domainhosts;

    $api_key = trim((string) getPaySettingValue('apiiranpay4', ''));
    $endpoint = abangatewayEndpoint();
    if ($api_key === '' || $api_key === '0' || $endpoint === null) {
        return ['success' => false, 'message' => 'iranpay4: key or endpoint is unset'];
    }

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => $endpoint . '/create',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $api_key,
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'amount' => intval($price),
            'order_id' => $order_id,
            'user_id' => (string) $user_id,
            'callback_url' => "https://$domainhosts/payment/iranpay4.php",
        ], JSON_UNESCAPED_UNICODE),
    ]);

    $response = curl_exec($curl);
    if ($response === false) {
        return ['success' => false, 'message' => 'iranpay4: gateway unreachable'];
    }

    return json_decode($response, true) ?: ['success' => false, 'message' => 'iranpay4: bad response'];
}

function cubepay($order_id, $price, $customer_user_id)
{
    global $domainhosts;
    $token_cubepay = config_get('pay', "apiternado");
    $amount_toman = cubepayPayableAmount($price);
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://cubevps.ir/pay/create-order.php',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token_cubepay
        ),
    ));
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode([
        'price_amount' => $amount_toman,
        'order_id' => $order_id,
        'callback_url' => "https://$domainhosts/payment/iranpay2.php",
        'redirect_after_payment' => false,
        'customer_user_id' => (string) $customer_user_id,
    ], JSON_UNESCAPED_UNICODE));

    $response = curl_exec($curl);

    $decoded = json_decode($response, true);
    if (is_array($decoded) && empty($decoded['payment_link']) && !empty($decoded['pay_page_url'])) {
        $decoded['payment_link'] = $decoded['pay_page_url'];
    }

    return $decoded;
}

function cubepayCardDetailsText($payment)
{
    global $textbotlang;

    if (empty($payment['show_card_in_bot']) || empty($payment['card']['number'])) {
        return null;
    }

    $amount  = intval($payment['pay_amount_toman'] ?? 0);
    $minutes = intval($payment['expires_in_minutes'] ?? 0);
    if ($amount < 1 || $minutes < 1) {
        return null;
    }

    $holder = trim((string) ($payment['card']['holder'] ?? ''));
    if ($holder === '') {
        $holder = '-';
    }

    $template = $textbotlang['users']['Balance']['cubepayCardDetails'] ?? '';
    if ($template === '') {
        return null;
    }

    return sprintf(
        $template,
        htmlspecialchars((string) $payment['card']['number'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($holder, ENT_QUOTES, 'UTF-8'),
        number_format($amount),
        $minutes
    );
}
function formatBytes($bytes, $precision = 2): string
{
    global $textbotlang;
    $base = log($bytes, 1024);
    $power = $bytes > 0 ? floor($base) : 0;
    $suffixes = [
        $textbotlang['common']['units']['byte'],
        $textbotlang['common']['units']['kilobyte'],
        $textbotlang['common']['units']['megabyte'],
        $textbotlang['common']['units']['gigabyteAlt'],
        $textbotlang['common']['units']['terabyte'],
    ];
    return round(pow(1024, $base - $power), $precision) . ' ' . $suffixes[$power];
}
function generateUsername($from_id, $Metode, $username, $randomString, $text, $namecustome, $usernamecustom)
{
    $setting = config_all('setting');
    $user = select("user", "*", "id", $from_id, "select");
    if ($user == false) {
        $user = array('number_username' => '');
    }
    $randomString = trim((string) $randomString);
    if ($randomString === '')
        $randomString = bin2hex(random_bytes(4));
    $fallback = $from_id . "_" . $randomString;
    switch (usernameMethodKey($Metode)) {
        case 'usernameSequential':
            if ($username == "NOT_USERNAME" && preg_match('/^\w{3,32}$/', (string) $namecustome))
                $username = $namecustome;
            $generated = $username . "_" . $user['number_username'];
            break;
        case 'customUsername':
            $generated = $text;
            break;
        case 'customUsernameRandom':
            $generated = $text . "_" . rand(1000000, 9999999);
            break;
        case 'customTextRandom':
            $generated = $namecustome . "_" . $randomString;
            break;
        case 'customTextSequential':
            $generated = $namecustome . "_" . $setting['numbercount'];
            break;
        case 'numericIdSequential':
            $generated = $from_id . "_" . $user['number_username'];
            break;
        case 'agentCustomTextSequential':
            if ($usernamecustom == "none")
                $generated = $namecustome . "_" . $setting['numbercount'];
            else
                $generated = $usernamecustom . "_" . $user['number_username'];
            break;
        case 'numericIdRandom':
        default:
            $generated = $fallback;
    }
    $generated = trim((string) $generated, " _");
    if (strlen($generated) < 3)
        $generated = $fallback;
    return $generated;
}
function outputlink($text)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $text);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, ($GLOBALS['request_exec_timeout'] ?? null) ?: 10000);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36';
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    $response = curl_exec($ch);
    if ($response === false) {
        return null;
    } else {
        return $response;
    }
}

function deductBalance($user, $amount)
{
    global $pdo;
    if ($amount <= 0) {
        return true;
    }
    $minBalance = $user['agent'] == "n2" ? (intval($user['maxbuyagent']) != 0 ? -intval($user['maxbuyagent']) : null) : 0;
    $stmt = $pdo->prepare("UPDATE user SET Balance = Balance - ? WHERE id = ? AND (? IS NULL OR Balance - ? >= ?)");
    $stmt->execute([$amount, $user['id'], $minBalance, $amount, $minBalance]);
    clearSelectCache('user');
    return $stmt->rowCount() === 1;
}
function addBalance($userId, $amount)
{
    global $pdo;
    if ($amount <= 0) {
        return;
    }
    $stmt = $pdo->prepare("UPDATE user SET Balance = Balance + ? WHERE id = ?");
    $stmt->execute([$amount, $userId]);
    clearSelectCache('user');
}
function consumeDiscountCode($code, $userId): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE discountsell SET usedDiscount = CAST(usedDiscount AS UNSIGNED) + 1 WHERE codeDiscount = ? AND CAST(usedDiscount AS UNSIGNED) < CAST(limitDiscount AS UNSIGNED)");
    $stmt->execute([$code]);
    clearSelectCache('discountsell');
    if ($stmt->rowCount() !== 1) {
        return false;
    }
    $pdo->prepare("INSERT INTO giftcodeconsumed (id_user, code) VALUES (?, ?)")->execute([$userId, $code]);
    return true;
}
function releaseDiscountCode($code, $userId): void
{
    global $pdo;
    $pdo->prepare("UPDATE discountsell SET usedDiscount = CAST(usedDiscount AS UNSIGNED) - 1 WHERE codeDiscount = ? AND CAST(usedDiscount AS UNSIGNED) > 0")->execute([$code]);
    $pdo->prepare("DELETE FROM giftcodeconsumed WHERE id_user = ? AND code = ? LIMIT 1")->execute([$userId, $code]);
    clearSelectCache('discountsell');
}
function admin_order_price(array $owner, array $product): int
{
    $price = floatval($product['price_product']);
    if (intval($owner['pricediscount'] ?? 0) != 0) {
        $price = $price - ($price * $owner['pricediscount']) / 100;
    }
    return (int) max(0, round($price));
}
function cancelPendingGatewayOrders($id_user): void
{
    global $pdo;
    $pendingInvoice = "id_user = ? AND Status = 'unpaid' AND NOT EXISTS (SELECT 1 FROM payment_report pr WHERE pr.id_order = invoice.id_payment AND pr.payment_Status IN ('Unpaid', 'waiting'))";
    $pendingService = "id_user = ? AND status = 'unpaid' AND NOT EXISTS (SELECT 1 FROM payment_report pr WHERE pr.id_order = service_other.id_payment AND pr.payment_Status IN ('Unpaid', 'waiting'))";
    $stmt = $pdo->prepare("SELECT discount_code FROM invoice WHERE $pendingInvoice AND discount_code IS NOT NULL AND discount_code != ''");
    $stmt->execute([$id_user]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
        releaseDiscountCode($code, $id_user);
    }
    $stmt = $pdo->prepare("SELECT value FROM service_other WHERE $pendingService");
    $stmt->execute([$id_user]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $value) {
        $code = json_decode((string) $value, true)['discount_code'] ?? '';
        if ($code !== '') {
            releaseDiscountCode($code, $id_user);
        }
    }
    $stmt = $pdo->prepare("DELETE FROM invoice WHERE $pendingInvoice");
    $stmt->execute([$id_user]);
    $stmt = $pdo->prepare("DELETE FROM service_other WHERE $pendingService");
    $stmt->execute([$id_user]);
    clearSelectCache('invoice');
    clearSelectCache('service_other');
}
function generatePaymentOrderId(): string
{
    global $pdo;

    // Mixed-case alphanumeric invoice code; globally unique across all users.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $maxIndex = strlen($alphabet) - 1;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $orderId = '';
        for ($i = 0; $i < 12; $i++) {
            $orderId .= $alphabet[random_int(0, $maxIndex)];
        }
        $stmt = $pdo->prepare("SELECT 1 FROM payment_report WHERE id_order = ? LIMIT 1");
        $stmt->execute([$orderId]);
        if ($stmt->fetchColumn() === false) {
            return $orderId;
        }
    }

    throw new RuntimeException('Unable to allocate a unique payment invoice code.');
}
function linkPaymentToOrder(string $order_id, $user): void
{
    if ($user['step'] == "get_step_payment_buy") {
        update("invoice", "id_payment", $order_id, "id_invoice", $user['Processing_value_one']);
        step('home', $user['id']);
    } elseif ($user['step'] == "get_step_payment_service") {
        update("service_other", "id_payment", $order_id, "id", $user['Processing_value_one']);
        step('home', $user['id']);
    }
}
function paymentOrder($order_id): array
{
    return [
        'invoice' => select("invoice", "*", "id_payment", $order_id, "select") ?: false,
        'service' => select("service_other", "*", "id_payment", $order_id, "select") ?: false,
    ];
}
function claimPaymentPaid($order_id)
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE payment_report SET payment_Status = 'paid' WHERE id_order = :id_order AND payment_Status <> 'paid'");
    $stmt->bindValue(':id_order', $order_id);
    $stmt->execute();
    clearSelectCache('payment_report');
    return $stmt->rowCount() >= 1;
}

function DirectPayment($order_id, $image = 'images.jpg')
{
    global $pdo, $ManagePanel, $textbotlang, $keyboardextendfnished, $keyboard, $Confirm_pay, $from_id, $message_id;
    $Payment_report = select("payment_report", "*", "id_order", $order_id, "select");
    if (!is_array($Payment_report)) {
        throw new RuntimeException("Payment order not found: " . (string)$order_id);
    }
    setPaymentBotContext($Payment_report);
    if (!empty($GLOBALS['paymentBotTokenOverride'])) $keyboard = null;
    $buyreport = config_get('topic', "buyreport");
    $admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
    $otherservice = config_get('topic', "otherservice");
    $otherreport = config_get('topic', "otherreport");
    $errorreport = config_get('topic', "errorreport");
    $porsantreport = config_get('topic', "porsantreport");
    $setting = config_all('setting');
    $format_price_cart = number_format($Payment_report['price']);
    $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
    $linkedOrder = paymentOrder($Payment_report['id_order']);
    $get_invoice = $linkedOrder['invoice'];
    $service_order = $linkedOrder['service'];
    if (($get_invoice && $get_invoice['Status'] == "active") || (!$get_invoice && $service_order && $service_order['status'] == "paid")) {
        addBalance($Balance_id['id'], intval($Payment_report['price']));
        sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['addedNotice5'], number_format(intval($Payment_report['price']))), $keyboard, 'HTML');
        return;
    }
    $orderType = "topup";
    $orderPrice = 0;
    if ($get_invoice) {
        $orderType = "buy";
        $orderPrice = intval($get_invoice['price_product']);
    } elseif ($service_order && in_array($service_order['type'], ['extend_user', 'extra_user', 'extra_time_user'], true)) {
        $orderType = $service_order['type'];
        $orderPrice = intval($service_order['price']);
        $serviceParams = json_decode($service_order['value'] ?? '', true) ?: [];
        $nameloc = select("invoice", "*", "username", $service_order['username'], "select");
    }
    if ($orderType != "topup") {
        $paidAmount = intval($Payment_report['price']);
        $walletPortion = max(0, $orderPrice - $paidAmount);
        addBalance($Balance_id['id'], $paidAmount - $orderPrice);
        if ($walletPortion > 0 && !deductBalance($Balance_id, $walletPortion)) {
            addBalance($Balance_id['id'], min($paidAmount, $orderPrice));
            if ($orderType != "buy") {
                update("service_other", "status", "failed", "id", $service_order['id']);
                if (!empty($serviceParams['discount_code'])) {
                    releaseDiscountCode($serviceParams['discount_code'], $Balance_id['id']);
                }
            } elseif (!empty($get_invoice['discount_code'])) {
                releaseDiscountCode($get_invoice['discount_code'], $Balance_id['id']);
                $pdo->prepare("UPDATE invoice SET discount_code = NULL WHERE id_invoice = ?")->execute([$get_invoice['id_invoice']]);
            }
            sendmessage($Balance_id['id'], $textbotlang['users']['Balance']['notEnoughBalance'], null, 'HTML');
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['addedNotice5'], number_format(min($paidAmount, $orderPrice))), $keyboard, 'HTML');
            return;
        }
    }
    $stmtReset = $pdo->prepare("UPDATE user SET Processing_value = '0', Processing_value_one = '0', Processing_value_tow = '0', Processing_value_four = '0' WHERE id = ?");
    $stmtReset->execute([$Balance_id['id']]);
    clearSelectCache('user');
    if ($orderType == "buy") {
        $stmt = $pdo->prepare("SELECT * FROM product WHERE name_product = :name_product AND (Location = :Service_location  or Location = '/all')");
        $stmt->bindParam(':name_product', $get_invoice['name_product'], PDO::PARAM_STR);
        $stmt->bindParam(':Service_location', $get_invoice['Service_location'], PDO::PARAM_STR);
        $stmt->execute();
        $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($get_invoice['name_product'] == $textbotlang['users']['customSellVolume']['btnVolume'] || $get_invoice['name_product'] == $textbotlang['users']['customSellVolume']['btnService']) {
            $info_product['data_limit_reset'] = "no_reset";
            $info_product['Volume_constraint'] = $get_invoice['Volume'];
            $info_product['name_product'] = $textbotlang['users']['customSellVolume']['title'];
            $info_product['code_product'] = "customvolume";
            $info_product['Service_time'] = $get_invoice['Service_time'];
            $info_product['price_product'] = $get_invoice['price_product'];
        }
        $username_ac = $get_invoice['username'];
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $get_invoice['Service_location'], "select");
        $date = strtotime("+" . $get_invoice['Service_time'] . "days");
        if (intval($get_invoice['Service_time']) == 0) {
            $timestamp = 0;
        } else {
            $timestamp = strtotime(date("Y-m-d H:i:s", $date));
        }
        $datac = array(
            'expire' => $timestamp,
            'data_limit' => $get_invoice['Volume'] * pow(1024, 3),
            'from_id' => $Balance_id['id'],
            'username' => $Balance_id['username'],
            'type' => 'buy'
        );
        $invoiceStatusBefore = $get_invoice['Status'] ?? null;
        $claimInvoice = $pdo->prepare("UPDATE invoice SET Status = 'active' WHERE id_invoice = ? AND Status <> 'active'");
        $claimInvoice->execute([$get_invoice['id_invoice']]);
        clearSelectCache('invoice');
        if ($claimInvoice->rowCount() === 0) {
            addBalance($Balance_id['id'], $orderPrice);
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['addedNotice5'], number_format($orderPrice)), $keyboard, 'HTML');
            return;
        }
        $dataoutput = $ManagePanel->createUser($marzban_list_get['name_panel'], $info_product['code_product'], $username_ac, $datac);
        if (!is_array($dataoutput) || empty($dataoutput['username'])) {
            update("invoice", "Status", $invoiceStatusBefore, "id_invoice", $get_invoice['id_invoice']);
            $dataoutput['msg'] = json_encode($dataoutput['msg'] ?? $dataoutput ?? 'unknown error');
            addBalance($Balance_id['id'], $orderPrice);
            if (!empty($get_invoice['discount_code'])) {
                releaseDiscountCode($get_invoice['discount_code'], $Balance_id['id']);
                $pdo->prepare("UPDATE invoice SET discount_code = NULL WHERE id_invoice = ?")->execute([$get_invoice['id_invoice']]);
            }
            sendmessage($Balance_id['id'], $textbotlang['users']['sell']['errorConfig'], $keyboard, 'HTML');
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['refundCreateFailed'], number_format($orderPrice)), $keyboard, 'HTML');
            $texterros = sprintf($textbotlang['Admin']['reportgroup']['errorConfigCreate'], $dataoutput['msg'], $Balance_id['id'], $Balance_id['username'], $marzban_list_get['name_panel']);
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $errorreport,
                    'text' => $texterros,
                    'parse_mode' => "HTML"
                ]);
            }
            return;
        }
        $output_config_link = $marzban_list_get['sublink'] == "onsublink" ? ($dataoutput['subscription_url'] ?? '') : "";
        $deliveryButtons = [];
        if ($output_config_link !== '') {
            $deliveryButtons[] = ['text' => $textbotlang['users']['status']['linksub'], 'callback_data' => 'subscriptionurl_' . $get_invoice['id_invoice']];
        }
        $hasOpenVpnProfiles = !empty($dataoutput['openvpn']['profiles']) || !empty($dataoutput['openvpn']['content']);
        $hasOtherConfigs = is_array($dataoutput['configs'] ?? null) && count(array_filter($dataoutput['configs'], static fn($item) => is_string($item) && trim($item) !== '' && strcasecmp(trim($item), 'OpenVPN') !== 0)) > 0;
        if ($marzban_list_get['config'] == "onconfig" && ($hasOpenVpnProfiles || $hasOtherConfigs || !empty($dataoutput['wireguard']))) {
            $deliveryButtons[] = ['text' => $textbotlang['users']['status']['config'], 'callback_data' => 'config_' . $get_invoice['id_invoice']];
        }
        $deliveryButtons[] = ['text' => $textbotlang['keyboard']['viewTutorial'], 'callback_data' => 'helpbtn'];
        $Shoppinginfo = json_encode(['inline_keyboard' => array_map(static fn($button) => [$button], $deliveryButtons)], JSON_UNESCAPED_UNICODE);
        $config = "";
        if ($marzban_list_get['config'] == "onconfig" && is_array($dataoutput['configs'])) {
            foreach ($dataoutput['configs'] as $link) {
                $config .= "\n" . $link;
            }
        }
        $textbotlang['textbot']['afterPay'] = $marzban_list_get['type'] == "Manualsale" ? $textbotlang['textbot']['manual'] : $textbotlang['textbot']['afterPay'];
        $textbotlang['textbot']['afterPay'] = $marzban_list_get['type'] == "WGDashboard" ? $textbotlang['textbot']['wgDashboard'] : $textbotlang['textbot']['afterPay'];
        $textbotlang['textbot']['afterPay'] = $marzban_list_get['type'] == "ibsng" || $marzban_list_get['type'] == "mikrotik" ? $textbotlang['textbot']['afterPayIbsng'] : $textbotlang['textbot']['afterPay'];
        if (intval($get_invoice['Service_time']) == 0)
            $get_invoice['Service_time'] = $textbotlang['users']['status']['unlimited'];
        $textcreatuser = str_replace('{username}', $dataoutput['username'], $textbotlang['textbot']['afterPay']);
        $textcreatuser = str_replace('{name_service}', $get_invoice['name_product'], $textcreatuser);
        $textcreatuser = str_replace('{location}', $marzban_list_get['name_panel'], $textcreatuser);
        $textcreatuser = str_replace('{day}', $get_invoice['Service_time'], $textcreatuser);
        $textcreatuser = str_replace('{volume}', $get_invoice['Volume'], $textcreatuser);
        // Configs and subscription are delivered in dedicated messages below.
        // Keep the receipt/summary clean even when a customized template contains
        // the legacy {config}, {links} or {links2} placeholders.
        $textcreatuser = str_replace('{config}', '', $textcreatuser);
        $textcreatuser = str_replace('{links}', '', $textcreatuser);
        $textcreatuser = str_replace('{links2}', '', $textcreatuser);
        if ($marzban_list_get['type'] == "Manualsale" || $marzban_list_get['type'] == "ibsng" || $marzban_list_get['type'] == "mikrotik") {
            $textcreatuser = str_replace('{password}', $dataoutput['subscription_url'], $textcreatuser);
            update("invoice", "user_info", $dataoutput['subscription_url'], "id_invoice", $get_invoice['id_invoice']);
        }
        sendMessageService($marzban_list_get, $dataoutput['configs'], $output_config_link, $dataoutput['username'], $Shoppinginfo, $textcreatuser, $get_invoice['id_invoice'], $get_invoice['id_user'], $image, wireguard: $dataoutput['wireguard'] ?? [], openvpn: $dataoutput['openvpn'] ?? []);
        if (!empty($get_invoice['discount_code'])) {
            $text_report = sprintf($textbotlang['Admin']['reportgroup']['discountCodeUsed'], $Balance_id['username'], $Balance_id['id'], $get_invoice['discount_code']);
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $otherreport,
                    'text' => $text_report,
                ]);
            }
        }
        $affiliatescommission = select("affiliates", "*", null, null, "select");
        $marzbanporsant_one_buy = select("affiliates", "*", null, null, "select");
        $stmt = $pdo->prepare("SELECT * FROM invoice WHERE name_product != :name_product  AND id_user = :id_user AND Status != 'Unpaid'");
        $stmt->bindParam(':id_user', $Balance_id['id']);
        $stmt->bindParam(':name_product', $textbotlang['common']['labels']['testServiceName']);
        $stmt->execute();
        $countinvoice = $stmt->rowCount();
        if ($affiliatescommission['status_commission'] == "oncommission" && ($Balance_id['affiliates'] != null && intval($Balance_id['affiliates']) != 0)) {
            if ($marzbanporsant_one_buy['porsant_one_buy'] == "on_buy_porsant") {
                if ($countinvoice <= 1) {
                    $result = ($orderPrice * $setting['affiliatespercentage']) / 100;
                    $user_Balance = select("user", "*", "id", $Balance_id['affiliates'], "select");
                    if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['affiliates'], $admin_ids)) {
                        sendmessage($Balance_id['affiliates'], $textbotlang['users']['affiliates']['pointsEarned2Alt'], null, 'html');
                        $scorenew = $user_Balance['score'] + 2;
                        update("user", "score", $scorenew, "id", $Balance_id['affiliates']);
                    }
                    $dateacc = date('Y/m/d H:i:s');
                    addBalance($Balance_id['affiliates'], $result);
                    $result = number_format($result);
                    $textadd = sprintf($textbotlang['users']['affiliates']['commissionPaidFn'], $result);
                    $textreportport = sprintf($textbotlang['Admin']['reportgroup']['commissionPaidFn'], $result, $Balance_id['affiliates'], $Balance_id['id'], $dateacc);
                    if (strlen($setting['Channel_Report']) > 0) {
                        telegram('sendmessage', [
                            'chat_id' => $setting['Channel_Report'],
                            'message_thread_id' => $porsantreport,
                            'text' => $textreportport,
                            'parse_mode' => "HTML"
                        ]);
                    }
                    sendmessage($Balance_id['affiliates'], $textadd, null, 'HTML');
                }
            } else {

                $result = ($orderPrice * $setting['affiliatespercentage']) / 100;
                $user_Balance = select("user", "*", "id", $Balance_id['affiliates'], "select");
                if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['affiliates'], $admin_ids)) {
                    sendmessage($Balance_id['affiliates'], $textbotlang['users']['affiliates']['pointsEarned2Alt'], null, 'html');
                    $scorenew = $user_Balance['score'] + 2;
                    update("user", "score", $scorenew, "id", $Balance_id['affiliates']);
                }
                $dateacc = date('Y/m/d H:i:s');
                addBalance($Balance_id['affiliates'], $result);
                $result = number_format($result);
                $textadd = sprintf($textbotlang['users']['affiliates']['commissionPaidFn2'], $result);
                $textreportport = sprintf($textbotlang['Admin']['reportgroup']['commissionPaidFn2'], $result, $Balance_id['affiliates'], $Balance_id['id'], $dateacc);
                if (strlen($setting['Channel_Report']) > 0) {
                    telegram('sendmessage', [
                        'chat_id' => $setting['Channel_Report'],
                        'message_thread_id' => $porsantreport,
                        'text' => $textreportport,
                        'parse_mode' => "HTML"
                    ]);
                }
                sendmessage($Balance_id['affiliates'], $textadd, null, 'HTML');
            }
        }
        if (in_array(usernameMethodKey($marzban_list_get['MethodUsername']), ['customTextSequential', 'usernameSequential', 'numericIdSequential', 'agentCustomTextSequential'], true)) {
            $value = intval($Balance_id['number_username']) + 1;
            update("user", "number_username", $value, "id", $Balance_id['id']);
            if (in_array(usernameMethodKey($marzban_list_get['MethodUsername']), ['customTextSequential', 'agentCustomTextSequential'], true)) {
                $value = intval($setting['numbercount']) + 1;
                config_set('setting', "numbercount", $value);
            }
        }
        $balanceformatsell = select("user", "Balance", "id", $get_invoice['id_user'], "select")['Balance'];
        $balanceformatsell = number_format($balanceformatsell, 0);
        $balancebefore = number_format($Balance_id['Balance'], 0);
        $timejalali = jdate('Y/m/d H:i:s');
        $textonebuy = "";
        if ($countinvoice == 1) {
            $textonebuy = $textbotlang['common']['labels']['firstPurchaseAlt'];
        }
        $Response = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['Admin']['manageUser']['manageUserBtn'], 'callback_data' => 'manageuser_' . $Balance_id['id']],
                ],
            ]
        ]);
        $text_report = sprintf($textbotlang['Admin']['reportgroup']['accountCreatedAfterPay'], $textonebuy, $Balance_id['id'], $Balance_id['username'], $username_ac, $get_invoice['Service_location'], $get_invoice['Service_time'], $get_invoice['name_product'], $get_invoice['Volume'], $balancebefore, $balanceformatsell, $get_invoice['id_invoice'], $Balance_id['agent'], $Balance_id['number'], $get_invoice['price_product'], $Payment_report['price'], $timejalali);
        if (strlen($setting['Channel_Report']) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => $buyreport,
                'text' => $text_report,
                'parse_mode' => "HTML",
                'reply_markup' => $Response
            ]);
        }
        if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['id'], $admin_ids)) {
            sendmessage($Balance_id['id'], $textbotlang['users']['affiliates']['pointsEarned1Alt'], null, 'html');
            $scorenew = $Balance_id['score'] + 1;
            update("user", "score", $scorenew, "id", $Balance_id['id']);
        }
        if ($Payment_report['Payment_Method'] == "cart to cart" or $Payment_report['Payment_Method'] == "arze digital offline") {
            update("invoice", "Status", "active", "id_invoice", $get_invoice['id_invoice']);
            $textconfrom = sprintf($textbotlang['Admin']['reportgroup']['paymentConfirmedService'], $username_ac, $get_invoice['Service_location'], $Balance_id['id'], $Payment_report['id_order'], $Balance_id['username'], $Balance_id['Balance'], $format_price_cart, $Payment_report['dec_not_confirmed']);
            if (!isTelegramChatIdEmpty($from_id) && intval($message_id) != 0) {
                Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
            }
        }
    } elseif ($orderType == "extend_user") {
        $balanceformatsell = number_format(select("user", "Balance", "id", $Balance_id['id'], "select")['Balance'], 0);
        $usernamepanel = $service_order['username'];
        $codeproduct = $serviceParams['code_product'] ?? null;
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
        if ($codeproduct == "custom_volume") {
            $prodcut['code_product'] = "custom_volume";
            $prodcut['name_product'] = $nameloc['name_product'];
            $prodcut['price_product'] = $service_order['price'];
            $prodcut['Service_time'] = $serviceParams['Service_time'];
            $prodcut['Volume_constraint'] = $serviceParams['volumebuy'];
        } else {
            $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :mp2 OR Location = '/all') AND agent= :mp3 AND code_product = :mp4");
            $stmt->execute([':mp2' => $nameloc['Service_location'], ':mp3' => $Balance_id['agent'], ':mp4' => $codeproduct]);
            $prodcut = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if ($nameloc['name_product'] == $textbotlang['common']['labels']['testServiceFn']) {
            update("invoice", "name_product", $prodcut['name_product'], "id_invoice", $nameloc['id_invoice']);
            update("invoice", "price_product", $prodcut['price_product'], "id_invoice", $nameloc['id_invoice']);
        }
        $extend = $ManagePanel->extend($marzban_list_get['Methodextend'], $prodcut['Volume_constraint'], $prodcut['Service_time'], $nameloc['username'], $prodcut['code_product'], $marzban_list_get['code_panel']);
        if ($extend['status'] == false) {
            update("service_other", "output", json_encode($extend), "id", $service_order['id']);
            update("service_other", "status", "failed", "id", $service_order['id']);
            addBalance($Balance_id['id'], $orderPrice);
            if (!empty($serviceParams['discount_code'])) {
                releaseDiscountCode($serviceParams['discount_code'], $Balance_id['id']);
            }
            sendmessage($Balance_id['id'], $textbotlang['users']['sell']['errorConfig'], $keyboard, 'HTML');
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['refundRenewFailed'], number_format($orderPrice)), $keyboard, 'HTML');
            $extend['msg'] = json_encode($extend['msg']);
            $textreports = sprintf($textbotlang['Admin']['reportgroup']['errorRenewServiceFn'], $marzban_list_get['name_panel'], $nameloc['username'], $extend['msg']);
            sendmessage($nameloc['id_user'], $textbotlang['users']['extend']['errorSupport'], null, 'HTML');
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $errorreport,
                    'text' => $textreports,
                    'parse_mode' => "HTML"
                ]);
            }
            return;
        }

        update("service_other", "output", json_encode($extend), "id", $service_order['id']);
        update("service_other", "status", "paid", "id", $service_order['id']);
        if (!empty($serviceParams['discount_code'])) {
            $text_report = sprintf($textbotlang['Admin']['reportgroup']['discountCodeUsedFn'], $Balance_id['username'], $Balance_id['id'], $serviceParams['discount_code']);
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $otherreport,
                    'text' => $text_report,
                ]);
            }
        }
        $keyboardextendfnished = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => "backorder"],
                ],
                [
                    ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $nameloc['id_invoice']],
                ]
            ]
        ]);
        if ($Balance_id['agent'] == "f") {
            $valurcashbackextend = config_get('shop', "chashbackextend");
        } else {
            $valurcashbackextend = json_decode(config_get('shop', "chashbackextend_agent"), true)[$Balance_id['agent']];
        }
        if (intval($valurcashbackextend) != 0) {
            $result = ($orderPrice * $valurcashbackextend) / 100;
            addBalance($Balance_id['id'], $result);
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['extend']['giftChargedFn'], $result), null, 'HTML');
        }
        $priceproductformat = number_format($prodcut['price_product']);
        $textextend = sprintf($textbotlang['users']['extend']['successFn'], $usernamepanel, $prodcut['name_product'], $priceproductformat);
        sendmessage($Balance_id['id'], $textextend, $keyboardextendfnished, 'HTML');
        if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['id'], $admin_ids)) {
            sendmessage($Balance_id['id'], $textbotlang['users']['affiliates']['pointsEarned2Alt'], null, 'html');
            $scorenew = $Balance_id['score'] + 2;
            update("user", "score", $scorenew, "id", $Balance_id['id']);
        }
        $timejalali = jdate('Y/m/d H:i:s');
        $text_report = sprintf($textbotlang['Admin']['reportgroup']['renewedFn'], $Balance_id['id'], $Balance_id['username'], $usernamepanel, $nameloc['Service_location'], $prodcut['name_product'], $prodcut['Volume_constraint'], $prodcut['Service_time'], $priceproductformat, $balanceformatsell, $timejalali);
        if (strlen($setting['Channel_Report']) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => $otherservice,
                'text' => $text_report,
                'parse_mode' => "HTML"
            ]);
        }
        update("invoice", "Status", "active", "id_invoice", $nameloc['id_invoice']);
        if ($Payment_report['Payment_Method'] == "cart to cart" or $Payment_report['Payment_Method'] == "arze digital offline") {

            $textconfrom = sprintf($textbotlang['Admin']['reportgroup']['paymentConfirmedRenew'], $usernamepanel, $prodcut['name_product'], $nameloc['Service_location'], $Balance_id['id'], $Payment_report['id_order'], $Balance_id['username'], $Balance_id['Balance'], $format_price_cart, $Payment_report['dec_not_confirmed']);
            if (!isTelegramChatIdEmpty($from_id) && intval($message_id) != 0) {
                Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
            }
        }
    } elseif ($orderType == "extra_user") {
        $usernamepanel = $service_order['username'];
        $volume = $serviceParams['volume_value'] ?? 0;
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
        $extra_volume = $ManagePanel->extra_volume($nameloc['username'], $marzban_list_get['code_panel'], $volume);
        if ($extra_volume['status'] == false) {
            update("service_other", "output", json_encode($extra_volume), "id", $service_order['id']);
            update("service_other", "status", "failed", "id", $service_order['id']);
            addBalance($Balance_id['id'], $orderPrice);
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['addedNotice5'], number_format($orderPrice)), null, 'HTML');
            $extra_volume['msg'] = json_encode($extra_volume['msg']);
            $textreports = sprintf($textbotlang['Admin']['reportgroup']['errorExtraVolumeFn'], $marzban_list_get['name_panel'], $nameloc['username'], $extra_volume['msg']);
            sendmessage($nameloc['id_user'], $textbotlang['users']['extraVolume']['serviceError'], null, 'HTML');
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $errorreport,
                    'text' => $textreports,
                    'parse_mode' => "HTML"
                ]);
            }
            return;
        }
        update("service_other", "output", json_encode($extra_volume), "id", $service_order['id']);
        update("service_other", "status", "paid", "id", $service_order['id']);
        $keyboardextrafnished = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $nameloc['id_invoice']],
                ]
            ]
        ]);
        $volumesformat = number_format($Payment_report['price'], 0);
        if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['id'], $admin_ids)) {
            sendmessage($Balance_id['id'], $textbotlang['users']['affiliates']['pointsEarned1Alt'], null, 'html');
            $scorenew = $Balance_id['score'] + 1;
            update("user", "score", $scorenew, "id", $Balance_id['id']);
        }
        $textvolume = sprintf($textbotlang['users']['extraVolume']['successFn'], $usernamepanel, $volume, $volumesformat);
        sendmessage($Balance_id['id'], $textvolume, $keyboardextrafnished, 'HTML');
        $volumes = $volume;
        if ($Payment_report['Payment_Method'] == "cart to cart") {
            $textconfrom = sprintf($textbotlang['Admin']['reportgroup']['paymentConfirmedExtraVolume'], $volumes, $usernamepanel, $Balance_id['id'], $Payment_report['id_order'], $Balance_id['username'], $Balance_id['Balance'], $format_price_cart);
            if (!isTelegramChatIdEmpty($from_id) && intval($message_id) != 0) {
                Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
            }
        }
        update("invoice", "Status", "active", "id_invoice", $nameloc['id_invoice']);
        $text_report = sprintf($textbotlang['Admin']['reportgroup']['extraVolumeFn'], $Balance_id['id'], $volumes, $Payment_report['price'], $usernamepanel, $Balance_id['Balance']);
        if (strlen($setting['Channel_Report']) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => $otherservice,
                'text' => $text_report,
                'parse_mode' => "HTML"
            ]);
        }
    } elseif ($orderType == "extra_time_user") {
        $usernamepanel = $service_order['username'];
        $tmieextra = $serviceParams['day'] ?? 0;
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
        $extra_time = $ManagePanel->extra_time($nameloc['username'], $marzban_list_get['code_panel'], $tmieextra);
        if ($extra_time['status'] == false) {
            update("service_other", "output", json_encode($extra_time), "id", $service_order['id']);
            update("service_other", "status", "failed", "id", $service_order['id']);
            addBalance($Balance_id['id'], $orderPrice);
            sendmessage($Balance_id['id'], sprintf($textbotlang['users']['Balance']['addedNotice5'], number_format($orderPrice)), null, 'HTML');
            $extra_time['msg'] = json_encode($extra_time['msg']);
            $textreports = sprintf($textbotlang['Admin']['reportgroup']['errorExtraTimeFn'], $marzban_list_get['name_panel'], $nameloc['username'], $extra_time['msg']);
            sendmessage($Balance_id['id'], $textbotlang['users']['extraVolume']['serviceError'], null, 'HTML');
            if (strlen($setting['Channel_Report']) > 0) {
                telegram('sendmessage', [
                    'chat_id' => $setting['Channel_Report'],
                    'message_thread_id' => $errorreport,
                    'text' => $textreports,
                    'parse_mode' => "HTML"
                ]);
            }
            return;
        }
        update("service_other", "output", json_encode($extra_time), "id", $service_order['id']);
        update("service_other", "status", "paid", "id", $service_order['id']);
        $keyboardextrafnished = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $nameloc['id_invoice']],
                ]
            ]
        ]);
        $volumesformat = number_format($Payment_report['price']);
        if (intval($setting['scorestatus']) == 1 and !in_array($Balance_id['id'], $admin_ids)) {
            sendmessage($Balance_id['id'], $textbotlang['users']['affiliates']['pointsEarned1Alt'], null, 'html');
            $scorenew = $Balance_id['score'] + 1;
            update("user", "score", $scorenew, "id", $Balance_id['id']);
        }
        $textextratime = sprintf($textbotlang['users']['extraTime']['successFn'], $usernamepanel, $tmieextra, $volumesformat);
        sendmessage($Balance_id['id'], $textextratime, $keyboardextrafnished, 'HTML');
        $volumes = $tmieextra;
        if ($Payment_report['Payment_Method'] == "cart to cart") {
            $textconfrom = sprintf($textbotlang['Admin']['reportgroup']['paymentConfirmedExtraTime'], $volumes, $usernamepanel, $Balance_id['id'], $Payment_report['id_order'], $Balance_id['username'], $Balance_id['Balance'], $format_price_cart);
            if (!isTelegramChatIdEmpty($from_id) && intval($message_id) != 0) {
                Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
            }
        }
        update("invoice", "Status", "active", "id_invoice", $nameloc['id_invoice']);
        $text_report = sprintf($textbotlang['Admin']['reportgroup']['extraTimeFn'], $Balance_id['id'], $volumes, $Payment_report['price'], $usernamepanel);
        if (strlen($setting['Channel_Report']) > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'message_thread_id' => $otherservice,
                'text' => $text_report,
            ]);
        }
    } else {
        addBalance($Payment_report['id_user'], intval($Payment_report['price']));
        update("payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
        $Payment_report['price'] = number_format($Payment_report['price'], 0);
        $format_price_cart = $Payment_report['price'];
        if ($Payment_report['Payment_Method'] == "cart to cart" or $Payment_report['Payment_Method'] == "arze digital offline") {
            $textconfrom = sprintf($textbotlang['Admin']['reportgroup']['newPaymentBalanceFn'], $Balance_id['id'], $Payment_report['id_order'], $Balance_id['username'], $format_price_cart, $Balance_id['Balance'], $Payment_report['dec_not_confirmed']);
            if (!isTelegramChatIdEmpty($from_id) && intval($message_id) != 0) {
                Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
            }
        }
        $successNotice = sprintf($textbotlang['users']['Balance']['chargedThanks'], $Payment_report['price'], $Payment_report['id_order']);
        // Use the reseller bot token for reseller-originated top-ups; never send their customer back to the main bot.
        $agentToken = trim((string)($Payment_report['bottype'] ?? ''));
        if ($agentToken !== '') {
            telegram('sendMessage', [
                'chat_id' => $Payment_report['id_user'],
                'text' => $successNotice,
                'parse_mode' => 'HTML',
            ], $agentToken);
        } else {
            sendmessage($Payment_report['id_user'], $successNotice, null, 'HTML');
        }
    }
}
function plisio($order_id, $price, $from_id)
{
    global $domainhosts;
    $apinowpayments = config_get('pay', "apinowpayment");
    $api_key = $apinowpayments;

    $url = 'https://api.plisio.net/api/v1/invoices/new';
    $url .= '?source_currency=USD';
    $url .= '&source_amount=' . urlencode($price);
    $url .= '&order_number=' . urlencode($order_id);
    $url .= '&email=customer@plisio.net';
    $url .= '&order_name=' . urlencode('TopUp - ' . $from_id);
    $url .= '&callback_url=' . urlencode('https://' . $domainhosts . '/payment/plisio.php');
    $url .= '&language=en_US';
    $url .= '&api_key=' . urlencode($api_key);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = json_decode(curl_exec($ch), true);
    return $response['data'];
}
function checkConnection($address, $port)
{
    $socket = @stream_socket_client("tcp://$address:$port", $errno, $errstr, 5);
    if ($socket) {
        fclose($socket);
        return true;
    } else {
        return false;
    }
}
function savedata($type, $namefiled, $valuefiled)
{
    global $from_id;
    if ($type == "clear") {
        $datauser = [];
        $datauser[$namefiled] = $valuefiled;
        $data = json_encode($datauser);
        update("user", "Processing_value", $data, "id", $from_id);
    } elseif ($type == "save") {
        $userdata = select("user", "*", "id", $from_id, "select");
        // Processing_value must be a JSON object string. It can also be null, "", or a
        // plain scalar left over from older flows — those decode to null/int/string.
        $dataperevieos = json_decode((string) ($userdata['Processing_value'] ?? ''), true);
        if (!is_array($dataperevieos)) {
            $dataperevieos = [];
        }
        $dataperevieos[$namefiled] = $valuefiled;
        update("user", "Processing_value", json_encode($dataperevieos), "id", $from_id);
    }
}
function finishAddPanel()
{
    global $pdo, $from_id, $textbotlang, $keyboardadmin;
    $userdata = json_decode(select("user", "Processing_value", "id", $from_id, "select")['Processing_value'], true);
    $defaultPrice = json_encode(['f' => "4000", 'n' => "4000", 'n2' => "4000"]);
    $defaultMain = json_encode(['f' => "1", 'n' => "1", 'n2' => "1"]);
    $defaultMax = json_encode(['f' => "1000", 'n' => "1000", 'n2' => "1000"]);
    $panelData = [
        'code_panel' => bin2hex(random_bytes(2)),
        'name_panel' => $userdata['namepanel'],
        'sublink' => "onsublink",
        'config' => "offconfig",
        'MethodUsername' => "numericIdRandom",
        'TestAccount' => "ONTestAccount",
        'status' => "active",
        'limit_panel' => "unlimited",
        'namecustom' => "none",
        'Methodextend' => "resetVolumeTime",
        'type' => $userdata['type'] == "pasarguard" ? "marzban" : $userdata['type'],
        'conecton' => "offconecton",
        'inboundid' => "1",
        'agent' => "all",
        'inbound_deactive' => "1",
        'inboundstatus' => "offinbounddisable",
        'url_panel' => $userdata['url_panel'],
        'linksubx' => $userdata['url_panel'],
        'username_panel' => $userdata['username'],
        'password_panel' => $userdata['password'],
        'time_usertest' => "1",
        'val_usertest' => "100",
        'priceextravolume' => $defaultPrice,
        'priceextratime' => $defaultPrice,
        'pricecustomvolume' => $defaultPrice,
        'pricecustomtime' => $defaultPrice,
        'mainvolume' => $defaultMain,
        'maxvolume' => $defaultMax,
        'maintime' => $defaultMain,
        'maxtime' => $defaultMax,
        'status_extend' => "on_extend",
        'subvip' => "offsubvip",
        'changeloc' => "offchangeloc",
        'customvolume' => json_encode(['f' => "0", 'n' => "0", 'n2' => "0"]),
        'on_hold_test' => "1",
        'version_panel' => $userdata['type'] == "pasarguard" ? "1" : "0",
    ];
    if ($userdata['type'] === 'vpn_ui') {
        // VPN-UI returns real UDP/TCP .ovpn profiles and a separate subId URL.
        // Do not advertise a subscription until its public subscription base is configured.
        $panelData['config'] = 'onconfig';
        $panelData['sublink'] = 'offsublink';
        $panelData['linksubx'] = '';
    }
    $stmt = $pdo->prepare("INSERT INTO marzban_panel (" . implode(',', array_keys($panelData)) . ") VALUES (:" . implode(', :', array_keys($panelData)) . ")");
    $stmt->execute($panelData);
    $pdo->prepare("UPDATE marzban_panel SET display_order = id WHERE id = ?")->execute([$pdo->lastInsertId()]);
    step("home", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['addedPanel'] . " 🥳", $keyboardadmin, 'HTML');
    $panelNotes = [
        "x-ui_single" => "noteSetInboundAndDomain",
        "marzban" => "noteSetProtocolInbound",
        "WGDashboard" => "noteSetInboundId",
        "ibsng" => "noteSetGroupNameIbsng",
        "mikrotik" => "noteMikrotikAccounting",
        "hiddify" => "noteSetAdminUuid",
        "vpn_ui" => "noteVpnUiInbound",
    ];
    if (isset($panelNotes[$panelData['type']])) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel'][$panelNotes[$panelData['type']]], null, 'HTML');
    }
}
function addFieldToTable($tableName, $fieldName, $defaultValue = null, $datatype = "VARCHAR(500)")
{
    global $pdo;

    assertSqlIdentifier($tableName);
    assertSqlIdentifier($fieldName);
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM information_schema.tables WHERE table_name = :tableName");
    $stmt->bindParam(':tableName', $tableName);
    $stmt->execute();
    $tableExists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($tableExists['count'] == 0)
        return;
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$pdo->query("SELECT DATABASE()")->fetchColumn(), $tableName, $fieldName]);
    $filedExists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($filedExists['count'] != 0)
        return;
    $query = "ALTER TABLE $tableName ADD $fieldName $datatype";
    $statement = $pdo->prepare($query);
    $statement->execute();
    if ($defaultValue != null) {
        $stmt = $pdo->prepare("UPDATE $tableName SET $fieldName= ?");
        $stmt->bindParam(1, $defaultValue);
        $stmt->execute();
    }
}
function outtypepanel($typepanel, $message)
{
    global $from_id, $panelOptions;
    if (isset($panelOptions[$typepanel])) {
        sendmessage($from_id, $message, $panelOptions[$typepanel], 'HTML');
    }
}

function addBackgroundImage($urlimage, $qrCodeResult, $backgroundPath)
{
    if (!file_exists($backgroundPath)) {
        error_log("addBackgroundImage: File not found at $backgroundPath");
        file_put_contents($urlimage, $qrCodeResult->getString());
        return;
    }

    $qrString = $qrCodeResult->getString();
    $qrCodeImage = imagecreatefromstring($qrString);
    if (!$qrCodeImage) {
        error_log("addBackgroundImage: Failed to create QR Code resource");
        return;
    }

    $backgroundImage = null;

    try {
        $backgroundImage = imagecreatefromjpeg($backgroundPath);
    } catch (Throwable $t) {
        error_log("addBackgroundImage::EXCEPTION loading image: " . $t->getMessage());
    }

    if (!$backgroundImage) {
        $lastError = error_get_last();
        error_log("addBackgroundImage::System Error: " . $lastError['message']);

        imagepng($qrCodeImage, $urlimage);
        return;
    }

    $qrCodeWidth = imagesx($qrCodeImage);
    $qrCodeHeight = imagesy($qrCodeImage);
    $backgroundWidth = imagesx($backgroundImage);
    $backgroundHeight = imagesy($backgroundImage);

    $x = ($backgroundWidth - $qrCodeWidth) / 2;
    $y = ($backgroundHeight - $qrCodeHeight) / 2;

    imagecopy($backgroundImage, $qrCodeImage, $x, $y, 0, 0, $qrCodeWidth, $qrCodeHeight);

    if (!@imagepng($backgroundImage, $urlimage)) {
        error_log("addBackgroundImage: Failed to write image to $urlimage");
        @file_put_contents($urlimage, $qrString);
    }

}

function checktelegramip()
{
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($clientIp) || $clientIp === '') {
        return false;
    }

    $clientIp = trim($clientIp);
    if (!filter_var($clientIp, FILTER_VALIDATE_IP)) {
        return false;
    }

    $telegramIpRanges = [
        ['lower' => '149.154.160.0', 'upper' => '149.154.175.255'],
        ['lower' => '91.108.4.0', 'upper' => '91.108.7.255'],
        ['lower' => '2001:67c:4e8::', 'upper' => '2001:67c:4e8:ffff:ffff:ffff:ffff:ffff']
    ];

    foreach ($telegramIpRanges as $range) {
        if (isClientIpInRange($clientIp, $range['lower'], $range['upper'])) {
            return true;
        }
    }

    return false;
}

function isClientIpInRange($clientIp, $lowerBound, $upperBound)
{
    $clientPacked = inet_pton($clientIp);
    $lowerPacked = inet_pton($lowerBound);
    $upperPacked = inet_pton($upperBound);

    if ($clientPacked === false || $lowerPacked === false || $upperPacked === false) {
        return false;
    }

    $length = strlen($clientPacked);
    if ($length !== strlen($lowerPacked) || $length !== strlen($upperPacked)) {
        return false;
    }

    return strcmp($clientPacked, $lowerPacked) >= 0 && strcmp($clientPacked, $upperPacked) <= 0;
}

function webhookSecretMatches($secret)
{
    $received = $_GET['secret'] ?? '';

    return is_string($received) && $received !== '' && hash_equals($secret, $received);
}

function ensureWebhookSecret()
{
    global $domainhosts;

    $stored = (string) (config_all('setting')['webhook_secret'] ?? '');
    if ($stored !== '') {
        return ['secret' => $stored, 'created' => false];
    }

    $secret = bin2hex(random_bytes(24));
    config_set('setting', "webhook_secret", $secret);

    $stored = (string) (config_all('setting', true)['webhook_secret'] ?? '');
    if ($stored !== '') {
        $secret = $stored;
    }

    telegram('setWebhook', [
        'url' => "https://$domainhosts/index.php?secret=$secret",
    ]);

    return ['secret' => $secret, 'created' => true];
}

function setAgentWebhook($token, $id_user, $username, $secret)
{
    global $domainhosts;

    return telegram('setWebhook', [
        'url' => "https://$domainhosts/vpnbot/{$id_user}{$username}/index.php?secret=$secret",
    ], $token);
}

function ensureAgentWebhookSecret($bot)
{
    $secret = (string) ($bot['webhook_secret'] ?? '');
    if ($secret !== '') {
        return ['secret' => $secret, 'created' => false];
    }

    if (empty($bot['bot_token'])) {
        return ['secret' => '', 'created' => false];
    }

    $secret = bin2hex(random_bytes(24));
    update("botsaz", "webhook_secret", $secret, "bot_token", $bot['bot_token']);
    setAgentWebhook($bot['bot_token'], $bot['id_user'], $bot['username'], $secret);

    return ['secret' => $secret, 'created' => true];
}

function addCronIfNotExists($cronCommand)
{
    $commands = is_array($cronCommand) ? $cronCommand : [$cronCommand];
    $commands = array_values(array_filter(array_map('trim', $commands), static function ($command) {
        return $command !== '';
    }));

    if (empty($commands)) {
        return true;
    }

    $logContext = implode('; ', $commands);

    if (!isShellExecAvailable()) {
        error_log('shell_exec is not available; unable to register cron job(s): ' . $logContext);
        return false;
    }

    $crontabBinary = getCrontabBinary();
    if ($crontabBinary === null) {
        error_log('crontab executable not found; unable to register cron job(s): ' . $logContext);
        return false;
    }

    $existingCronJobs = runShellCommand(sprintf('%s -l 2>/dev/null', escapeshellarg($crontabBinary)));
    $existingCronJobs = trim((string) $existingCronJobs);
    $cronLines = $existingCronJobs === '' ? [] : preg_split('/\r?\n/', $existingCronJobs);
    $cronLines = array_values(array_filter(array_map('trim', $cronLines), static function ($line) {
        return $line !== ''
            && stripos($line, 'no crontab for') !== 0;
    }));

    $newLineAdded = false;
    foreach ($commands as $command) {
        if (!in_array($command, $cronLines, true)) {
            $cronLines[] = $command;
            $newLineAdded = true;
        }
    }

    if (!$newLineAdded) {
        return true;
    }

    $cronLines = array_values(array_unique($cronLines));
    $cronContent = implode(PHP_EOL, $cronLines) . PHP_EOL;

    $temporaryFile = tempnam(sys_get_temp_dir(), 'cron');
    if ($temporaryFile === false) {
        error_log('Unable to create temporary file for cron job registration.');
        return false;
    }

    if (file_put_contents($temporaryFile, $cronContent) === false) {
        error_log('Unable to write cron configuration to temporary file: ' . $temporaryFile);
        unlink($temporaryFile);
        return false;
    }

    $applyMarker = 'MIRZA_CRON_OK';
    $applyOutput = runShellCommand(sprintf(
        '%s %s >/dev/null 2>&1 && echo %s',
        escapeshellarg($crontabBinary),
        escapeshellarg($temporaryFile),
        $applyMarker
    ));
    unlink($temporaryFile);

    if (strpos((string) $applyOutput, $applyMarker) === false) {
        error_log('crontab install failed; unable to register cron job(s): ' . $logContext);
        return false;
    }

    return true;
}

function removeCron($pattern)
{
    $crontabBinary = getCrontabBinary();
    if ($crontabBinary === null) {
        return false;
    }

    $crontab = escapeshellarg($crontabBinary);
    if (strpos((string) runShellCommand("$crontab -l 2>/dev/null"), $pattern) === false) {
        return true;
    }

    runShellCommand("$crontab -l 2>/dev/null | grep -vF " . escapeshellarg($pattern) . " | $crontab -");
    return true;
}

function activecron()
{
    global $domainhosts;

    if (!is_string($domainhosts) || $domainhosts === '') {
        return;
    }

    require_once __DIR__ . '/cronbot/jobs.php';

    removeCron("https://$domainhosts/cronbot/");
    removeCron(__DIR__ . '/cronbot/');

    addCronIfNotExists(mirza_cron_dispatcher_command($domainhosts));
}
function createInvoice($amount)
{
    $PaySetting = config_get('pay', "apiiranpay");
    $walletaddress = config_get('pay', "walletaddress");

    $curl = curl_init();

    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://pay.melorinabeauty.com/api/factor/create',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => array('amount' => $amount, 'address' => $walletaddress, 'base' => 'trx'),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Token ' . $PaySetting
        ),
    ));

    $response = curl_exec($curl);
    return json_decode($response, true);
}
function verifpay($id)
{
    $PaySetting = config_get('pay', "apiiranpay");
    $curl = curl_init();

    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://pay.melorinabeauty.com/api/factor/status?id=' . $id,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_HTTPHEADER => array(
            'Authorization: Token ' . $PaySetting
        ),
    ));

    $response = curl_exec($curl);


    return $response;
}
function createInvoiceiranpay1($amount, $id_invoice)
{
    global $domainhosts;
    $PaySetting = config_get('pay', "marchent_floypay");
    $curl = curl_init();
    $amount = intval($amount);
    $data = [
        "ApiKey" => $PaySetting,
        "Hash_id" => $id_invoice,
        "Amount" => $amount . "0",
        "CallbackURL" => "https://$domainhosts/payment/iranpay1.php"
    ];
    curl_setopt_array($curl, array(
        CURLOPT_URL => "https://tetra98.com/api/create_order",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => array(
            'accept: application/json',
            'Content-Type: application/json'
        ),
    ));

    $response = curl_exec($curl);
    return json_decode($response, true);
}
function sanitizeUserName($userName)
{
    $forbiddenCharacters = [
        "'",
        "\"",
        "<",
        ">",
        "--",
        "#",
        ";",
        "\\",
        "%",
        "(",
        ")"
    ];

    foreach ($forbiddenCharacters as $char) {
        $userName = str_replace($char, "", $userName);
    }

    return $userName;
}
function panelErrorText($rawError)
{
    global $textbotlang, $request_exec_timeout;
    if (is_array($rawError) || is_object($rawError)) {
        $raw = json_encode($rawError, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $raw = trim((string) $rawError);
    }
    if ($raw === '') {
        $raw = 'unknown error';
    }
    error_log('Panel connection error: ' . $raw);
    $messages = $textbotlang['Admin']['managepanel']['panelConnection'] ?? [];
    if (empty($messages)) {
        return $raw;
    }
    $needle = strtolower($raw);
    if (str_contains($needle, 'timed out') || str_contains($needle, 'timeout') || str_contains($needle, 'operation too slow')) {
        $seconds = 0;
        if (preg_match('/after (\d+) milliseconds/', $needle, $matched)) {
            $seconds = (int) round(intval($matched[1]) / 1000);
        }
        if ($seconds < 1) {
            $seconds = (int) round(intval($request_exec_timeout ?: 10000) / 1000);
        }
        $text = sprintf($messages['timeout'], $seconds);
    } elseif (str_contains($needle, 'could not resolve') || str_contains($needle, 'name or service not known') || str_contains($needle, 'name lookup')) {
        $text = $messages['dns'];
    } elseif (str_contains($needle, 'connection refused') || str_contains($needle, 'failed to connect') || str_contains($needle, "couldn't connect") || str_contains($needle, 'connection reset')) {
        $text = $messages['refused'];
    } elseif (str_contains($needle, 'ssl') || str_contains($needle, 'certificate')) {
        $text = $messages['ssl'];
    } else {
        $text = $messages['generic'];
    }
    if (!empty($messages['detail'])) {
        $text .= sprintf($messages['detail'], htmlspecialchars($raw, ENT_NOQUOTES, 'UTF-8'));
    }
    return $text;
}
function panelProtocolsConfigured($rawProxies)
{
    $decoded = json_decode((string) $rawProxies, true);
    return is_array($decoded) && count($decoded) > 0;
}

function panelProtocolsMissingError($panelName = '')
{
    global $textbotlang;
    $panelName = (string) $panelName;
    $message = $textbotlang['Admin']['managepanel']['protocolsNotConfigured'] ?? null;
    if ($message === null) {
        $message = 'Protocols and inbounds are not configured for this location. Open panel management and run the protocol/inbound setup before selling.';
    }
    error_log('Panel protocols not configured' . ($panelName !== '' ? " [$panelName]" : ''));
    return array('error' => $message);
}
function absoluteSubscriptionUrl($subUrl, $panelUrl)
{
    $subUrl = trim((string) $subUrl);
    if ($subUrl === '') {
        return '';
    }
    if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*://#', $subUrl)) {
        return $subUrl;
    }
    if ($subUrl[0] !== '/') {
        $firstSegment = explode('/', $subUrl)[0];
        if (preg_match('/[.:]/', $firstSegment)) {
            return $subUrl;
        }
    }
    return rtrim((string) $panelUrl, '/') . '/' . ltrim($subUrl, '/');
}
function normalizePanelUrl($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return $url;
    }
    $trimmed = rtrim($url, "/");
    return $trimmed === '' ? $url : $trimmed;
}
function publickey()
{
    $privateKey = sodium_crypto_box_keypair();
    $privateKeyEncoded = base64_encode(sodium_crypto_box_secretkey($privateKey));
    $publicKey = sodium_crypto_box_publickey($privateKey);
    $publicKeyEncoded = base64_encode($publicKey);
    $presharedKey = base64_encode(random_bytes(32));
    return [
        'private_key' => $privateKeyEncoded,
        'public_key' => $publicKeyEncoded,
        'preshared_key' => $presharedKey
    ];
}
function containsHtmlMarkup($value)
{
    if (!is_string($value)) {
        return false;
    }
    return strpos($value, '<') !== false;
}
function containsUnsafeHtmlMarkup($value)
{
    if (!is_string($value) || strpos($value, '<') === false) {
        return false;
    }
    // Product names may contain Telegram's native custom-emoji markup only.
    // Every other HTML tag or malformed tg-emoji tag remains blocked.
    $safe = preg_replace(
        '#<tg-emoji\\s+emoji-id="[0-9]{5,30}">([^<>]*)</tg-emoji>#u',
        '',
        $value
    );
    return !is_string($safe) || strpos($safe, '<') !== false;
}
function stripCustomEmojiTags($value)
{
    if (!is_string($value) || stripos($value, '<tg-emoji') === false) {
        return $value;
    }
    $stripped = preg_replace('#<tg-emoji\b[^>]*>(.*?)</tg-emoji>#isu', '$1', $value);
    return is_string($stripped) ? $stripped : $value;
}
function splitCustomEmojiLabel($value)
{
    $text = is_string($value) ? $value : '';
    if ($text === '' || stripos($text, '<tg-emoji') === false) {
        return ['text' => $text, 'icon' => ''];
    }
    $icon = '';
    $stripped = preg_replace_callback(
        '#<tg-emoji\b[^>]*\bemoji-id\s*=\s*"(\d+)"[^>]*>(.*?)</tg-emoji>#isu',
        function ($match) use (&$icon) {
            if ($icon === '') {
                $icon = $match[1];
                return '';
            }
            return $match[2];
        },
        $text
    );
    $fallback = stripCustomEmojiTags($text);
    if (!is_string($stripped)) {
        return ['text' => $fallback, 'icon' => ''];
    }
    $stripped = trim(preg_replace('/[ \t]+/u', ' ', stripCustomEmojiTags($stripped)));
    if ($stripped === '') {
        return ['text' => $fallback, 'icon' => ''];
    }
    return ['text' => $stripped, 'icon' => $icon];
}
function customEmojiLabelText($value)
{
    $label = splitCustomEmojiLabel($value);
    return $label['text'];
}
function customEmojiLabels($labels = null)
{
    static $map = [];
    if (is_array($labels)) {
        $map = $labels;
    }
    return $map;
}
function restoreCustomEmojiLabel($value)
{
    if (!is_string($value) || $value === '' || stripos($value, '<tg-emoji') !== false) {
        return $value;
    }
    $map = customEmojiLabels();
    return $map[$value] ?? $value;
}
function applyKeyboardLabels($rows, array $labels)
{
    if (!is_array($rows)) {
        return [];
    }
    foreach ($rows as $rowKey => $row) {
        if (!is_array($row)) {
            unset($rows[$rowKey]);
            continue;
        }
        foreach ($row as $btnKey => $button) {
            if (is_array($button) && isset($button['text']) && is_string($button['text']) && isset($labels[$button['text']])) {
                $rows[$rowKey][$btnKey]['text'] = $labels[$button['text']];
            }
        }
    }
    return array_values($rows);
}
function languagechange($path_dir = null, string $lang = 'fa')
{
    global $from_id;
    $user_lang = select("user", "*", "id", $from_id);
    $lang = $user_lang ? $user_lang['lang'] : $lang;
    $allowed = ['fa', 'en', 'ar', 'ru', 'zh'];
    if (!in_array($lang, $allowed, true))
        $lang = 'fa';
    $base_dir = $path_dir ?: __DIR__;
    $texts = require $base_dir . '/lang/' . $lang . '.php';
    if (is_array($texts))
        bottext_apply_overrides($texts, $lang);
    return $texts;
}
function yazid_telegram_text_entities_to_html(string $text, $entities): string
{
    if (!is_array($entities) || !$entities || !function_exists('mb_convert_encoding')) {
        return $text;
    }
    $customEntities = array_values(array_filter($entities, static function ($entity) {
        return is_array($entity)
            && ($entity['type'] ?? '') === 'custom_emoji'
            && isset($entity['custom_emoji_id'])
            && preg_match('/^[0-9]+$/', (string) $entity['custom_emoji_id'])
            && isset($entity['offset'], $entity['length'])
            && (int) $entity['offset'] >= 0
            && (int) $entity['length'] > 0;
    }));
    usort($customEntities, static fn($a, $b) => (int) $b['offset'] <=> (int) $a['offset']);

    $utf16OffsetToByte = static function (string $value, int $offset): int {
        $utf16 = mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');
        $slice = substr($utf16, 0, max(0, $offset) * 2);
        return strlen(mb_convert_encoding($slice, 'UTF-8', 'UTF-16LE'));
    };

    foreach ($customEntities as $entity) {
        $start = $utf16OffsetToByte($text, (int) $entity['offset']);
        $end = $utf16OffsetToByte($text, (int) $entity['offset'] + (int) $entity['length']);
        if ($end <= $start || $end > strlen($text)) {
            continue;
        }
        $fallback = substr($text, $start, $end - $start);
        $safeFallback = htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $emojiId = htmlspecialchars((string) $entity['custom_emoji_id'], ENT_QUOTES, 'UTF-8');
        $tag = '<tg-emoji emoji-id="' . $emojiId . '">' . $safeFallback . '</tg-emoji>';
        $text = substr_replace($text, $tag, $start, $end - $start);
    }
    return $text;
}

function yazid_bottext_flatten(array $tree, string $prefix = '', array &$out = []): array
{
    foreach ($tree as $key => $value) {
        $key = (string) $key;
        $path = $prefix === '' ? $key : $prefix . '.' . $key;
        // The web panel's own interface is not a Telegram bot message.
        // bottext.items is editor metadata (labels and paths), not user-facing copy.
        if (($prefix === '' && $key === 'panel') || $path === 'bottext.items' || str_starts_with($path, 'bottext.items.')) {
            continue;
        }
        if (is_array($value)) {
            yazid_bottext_flatten($value, $path, $out);
        } elseif (is_string($value)) {
            $out[$path] = $value;
        }
    }
    return $out;
}

function yazid_bottext_path_write(array &$node, array $parts, $value, bool $remove = false, int $offset = 0): void
{
    $key = $parts[$offset] ?? null;
    if ($key === null) {
        return;
    }
    if ($offset === count($parts) - 1) {
        if ($remove) {
            unset($node[$key]);
        } else {
            $node[$key] = $value;
        }
        return;
    }
    if (!isset($node[$key]) || !is_array($node[$key])) {
        if ($remove) {
            return;
        }
        $node[$key] = [];
    }
    yazid_bottext_path_write($node[$key], $parts, $value, $remove, $offset + 1);
    if ($remove && empty($node[$key])) {
        unset($node[$key]);
    }
}

function yazid_bottext_apply_tree(array &$base, array $overrides, array &$emojiLabels): void
{
    foreach ($overrides as $key => $value) {
        if (is_array($value)) {
            if (isset($base[$key]) && is_array($base[$key])) {
                yazid_bottext_apply_tree($base[$key], $value, $emojiLabels);
            }
            continue;
        }
        if (!is_string($value) || !array_key_exists($key, $base) || !is_string($base[$key])) {
            continue;
        }
        $base[$key] = $value;
        foreach ([customEmojiLabelText($value), stripCustomEmojiTags($value)] as $plain) {
            if (is_string($plain) && $plain !== $value && $plain !== '') {
                $emojiLabels[$plain] = $value;
            }
        }
    }
}

function yazid_bottext_catalog(string $lang): array
{
    $allowed = ['fa', 'en', 'ru', 'zh'];
    if (!in_array($lang, $allowed, true)) {
        $lang = 'fa';
    }
    $file = __DIR__ . '/lang/' . $lang . '.php';
    if (!is_file($file)) {
        return [];
    }
    $texts = require $file;
    if (!is_array($texts)) {
        return [];
    }
    bottext_apply_overrides($texts, $lang);
    return yazid_bottext_flatten($texts);
}

function yazid_bottext_key_from_hash(string $lang, string $hash): ?string
{
    if (!preg_match('/^[a-f0-9]{16}$/', $hash)) {
        return null;
    }
    foreach (yazid_bottext_catalog($lang) as $path => $_value) {
        if (hash_equals(substr(hash('sha256', $path), 0, 16), $hash)) {
            return $path;
        }
    }
    return null;
}

function yazid_bottext_is_overridden(array $overrides, string $path): bool
{
    $node = $overrides;
    foreach (explode('.', $path) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return false;
        }
        $node = $node[$part];
    }
    return is_string($node);
}

function bottext_apply_overrides(array &$base, $lang)
{
    global $pdo;
    $lang = (string) $lang;
    customEmojiLabels([]);
    $overrideFile = __DIR__ . '/lang/override/' . $lang . '.php';
    static $configTableAvailable = null;
    if ($configTableAvailable === null) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->query('SELECT 1 FROM config LIMIT 1');
                $configTableAvailable = true;
            } else {
                $configTableAvailable = false;
            }
        } catch (Throwable $e) {
            $configTableAvailable = false;
        }
    }

    if (!$configTableAvailable) {
        if (is_file($overrideFile) && is_array($legacyOverrides = include $overrideFile)) {
            $base = array_replace_recursive($base, $legacyOverrides);
        }
        return;
    }

    $settings = config_all('setting');

    // Migrate old file-based web-editor overrides into the shared DB map once.
    // Keeping the marker means reset-to-default works even while the old file
    // remains on disk as a backup.
    $migrationKey = 'text_edit_legacy_migrated_' . $lang;
    if (empty($settings[$migrationKey])) {
        $legacyOverrides = is_file($overrideFile) ? include $overrideFile : [];
        $map = json_decode((string) ($settings['text_edit'] ?? ''), true);
        if (!is_array($map)) {
            $map = [];
        }
        if (is_array($legacyOverrides) && $legacyOverrides) {
            $existing = $map[$lang] ?? [];
            if (!is_array($existing)) {
                $existing = [];
            }
            $map[$lang] = array_replace_recursive($legacyOverrides, $existing);
        }
        config_set('setting', 'text_edit', empty($map) ? null : json_encode($map, JSON_UNESCAPED_UNICODE));
        config_set('setting', $migrationKey, '1');
        $settings = config_all('setting');
    }

    $map = json_decode((string) ($settings['text_edit'] ?? ''), true);
    if (!is_array($map) || !isset($map[$lang]) || !is_array($map[$lang])) {
        return;
    }
    $emojiLabels = [];
    yazid_bottext_apply_tree($base, $map[$lang], $emojiLabels);
    customEmojiLabels($emojiLabels);
}
function extendMethodKeys()
{
    return ['resetVolumeTime', 'addTimeVolumeNextMonth', 'resetTimeAddVolume', 'resetVolumeAddTime', 'addTimeConvertVolume', 'smartRenew'];
}
function extendMethodLabels()
{
    static $labels = null;
    if ($labels !== null)
        return $labels;
    $labels = [];
    foreach (['fa', 'en', 'ru', 'zh'] as $lang) {
        $file = __DIR__ . '/lang/' . $lang . '.php';
        if (!file_exists($file))
            continue;
        $texts = require $file;
        if (!is_array($texts))
            continue;
        bottext_apply_overrides($texts, $lang);
        foreach (extendMethodKeys() as $key) {
            $label = $texts['keyboard'][$key] ?? null;
            if (is_string($label) && trim($label) !== '')
                $labels[trim($label)] = $key;
        }
    }
    $legacyLabels = [
        'اضافه شدن زمان و تبدیل حجم کل به حجم باقی مانده' => 'addTimeConvertVolume',
        'اضافه شدن زمان و حجم به ماه بعد' => 'addTimeVolumeNextMonth',
        'ریست زمان و اضافه کردن حجم قبلی' => 'resetTimeAddVolume',
        'ریست شدن حجم و اضافه شدن زمان' => 'resetVolumeAddTime',
        'Adding time and converting total volume to remaining volume' => 'addTimeConvertVolume',
        'Adding time and volume to the next month' => 'addTimeVolumeNextMonth',
        'Reset time and add previous volume' => 'resetTimeAddVolume',
        'Reset volume and add time' => 'resetVolumeAddTime',
        'Добавление времени и преобразование общего объёма в остаточный' => 'addTimeConvertVolume',
        'Добавление времени и объёма на следующий месяц' => 'addTimeVolumeNextMonth',
        'Сброс времени и добавление предыдущего объёма' => 'resetTimeAddVolume',
        'Сброс объёма и добавление времени' => 'resetVolumeAddTime',
        '添加时间并将总流量转换为剩余流量' => 'addTimeConvertVolume',
        '将时间和流量添加到下个月' => 'addTimeVolumeNextMonth',
        '重置时间并添加之前的流量' => 'resetTimeAddVolume',
        '重置流量并添加时间' => 'resetVolumeAddTime',
    ];
    $labels += $legacyLabels;
    return $labels;
}
function extendMethodKey($value, $default = 'resetVolumeTime')
{
    $value = is_string($value) ? trim($value) : '';
    if ($value === '')
        return $default;
    if (in_array($value, extendMethodKeys(), true))
        return $value;
    $labels = extendMethodLabels();
    return $labels[$value] ?? $default;
}
function usernameMethodKeys()
{
    return ['usernameSequential', 'numericIdRandom', 'customUsername', 'customUsernameRandom', 'customTextRandom', 'customTextSequential', 'numericIdSequential', 'agentCustomTextSequential'];
}
function usernameMethodLabels()
{
    static $labels = null;
    if ($labels !== null)
        return $labels;
    $labels = [];
    $aliases = [
        'customUsername' => ['users.customusername'],
        'agentCustomTextSequential' => ['keyboard.usernameMethodAgentCustom'],
    ];
    foreach (['fa', 'en', 'ru', 'zh'] as $lang) {
        $file = __DIR__ . '/lang/' . $lang . '.php';
        if (!file_exists($file))
            continue;
        $texts = require $file;
        if (!is_array($texts))
            continue;
        bottext_apply_overrides($texts, $lang);
        foreach (usernameMethodKeys() as $key) {
            $candidates = [
                $texts['keyboard'][$key] ?? null,
                $texts['common']['labels'][$key] ?? null,
            ];
            foreach ($aliases[$key] ?? [] as $alias) {
                [$group, $name] = explode('.', $alias, 2);
                $candidates[] = $texts[$group][$name] ?? null;
            }
            foreach ($candidates as $label) {
                if (is_string($label) && trim($label) !== '')
                    $labels[trim($label)] = $key;
            }
        }
    }
    return $labels;
}
function usernameMethodKey($value, $default = 'numericIdRandom')
{
    $value = is_string($value) ? trim($value) : '';
    if ($value === '')
        return $default;
    if (in_array($value, usernameMethodKeys(), true))
        return $value;
    $labels = usernameMethodLabels();
    return $labels[$value] ?? $default;
}
function createqrcode($contents)
{
    $contents = (string) $contents;
    if ($contents === '') {
        return null;
    }
    if (!mb_check_encoding($contents, 'UTF-8')) {
        $contents = mb_convert_encoding($contents, 'UTF-8', 'UTF-8');
        if ($contents === false || $contents === '') {
            return null;
        }
    }
    $builder = new Builder(
        writer: new PngWriter(),
        writerOptions: [],
        data: $contents,
        encoding: new Encoding('UTF-8'),
        errorCorrectionLevel: ErrorCorrectionLevel::High,
        size: 500,
        margin: 10,
    );

    try {
        return $builder->build();
    } catch (\Throwable $e) {
        error_log('createqrcode failed: ' . $e->getMessage());
        return null;
    }
}
function qrTempPath($filename)
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mirzabot_qr';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        $dir = sys_get_temp_dir();
    }
    return rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($filename, DIRECTORY_SEPARATOR);
}
function sanitize_recursive(array $data): array
{
    $sanitized_data = [];
    foreach ($data as $key => $value) {
        $sanitized_key = htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
        if (is_array($value)) {
            $sanitized_data[$sanitized_key] = sanitize_recursive($value);
        } elseif (is_string($value)) {
            $sanitized_data[$sanitized_key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        } elseif (is_int($value)) {
            $sanitized_data[$sanitized_key] = filter_var($value, FILTER_SANITIZE_NUMBER_INT);
        } elseif (is_float($value)) {
            $sanitized_data[$sanitized_key] = filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        } elseif (is_bool($value) || is_null($value)) {
            $sanitized_data[$sanitized_key] = $value;
        } else {
            $sanitized_data[$sanitized_key] = $value;
        }
    }
    return $sanitized_data;
}

function check_active_btn($keyboard, $text_var)
{
    $trace_keyboard = json_decode($keyboard, true)['keyboard'];
    $status = false;
    foreach ($trace_keyboard as $callback_set) {
        foreach ($callback_set as $keyboard) {
            if ($keyboard['text'] == $text_var) {
                $status = true;
                break;
            }
        }
    }
    return $status;
}
function deleteFolder($folderPath)
{
    if (!is_dir($folderPath))
        return false;

    $files = array_diff(scandir($folderPath), ['.', '..']);

    foreach ($files as $file) {
        $filePath = $folderPath . DIRECTORY_SEPARATOR . $file;
        if (is_dir($filePath)) {
            deleteFolder($filePath);
        } else {
            unlink($filePath);
        }
    }

    return rmdir($folderPath);
}
function isBase64($string)
{
    if (base64_encode(base64_decode($string, true)) === $string) {
        return true;
    }
    return false;
}
function sendMessageService($panel_info, $config, $sub_link, $username_service, $reply_markup, $caption, $invoice_id, $user_id = null, $image = 'images.jpg', $wireguard = [], $openvpn = [])
{
    global $from_id, $textbotlang;
    $user_id = $user_id == null ? $from_id : $user_id;
    if (isTelegramChatIdEmpty($user_id)) {
        return;
    }

    // One clean receipt message: service details first, then exactly the
    // available delivery actions in this order: subscription, configurations.
    $markup = is_array($reply_markup) ? $reply_markup : json_decode((string) $reply_markup, true);
    $delivery = [];
    if (is_array($markup) && isset($markup['inline_keyboard']) && is_array($markup['inline_keyboard'])) {
        foreach ($markup['inline_keyboard'] as $row) {
            if (!is_array($row)) continue;
            foreach ($row as $button) {
                if (!is_array($button)) continue;
                $callback = (string) ($button['callback_data'] ?? '');
                if (str_starts_with($callback, 'subscriptionurl_')) {
                    // Telegram CopyTextButton copies a short URL directly when tapped.
                    // Test flows may append config lines after the URL; use the first line only.
                    $subscriptionCandidate = trim(explode("\n", trim((string) $sub_link), 2)[0]);
                    if (filter_var($subscriptionCandidate, FILTER_VALIDATE_URL)
                        && mb_strlen($subscriptionCandidate, 'UTF-8') <= 256) {
                        $button = [
                            'text' => (string) ($button['text'] ?? '🔗 کپی لینک اشتراک'),
                            'copy_text' => ['text' => $subscriptionCandidate],
                        ];
                    }
                    $delivery['subscription'] = $button;
                } elseif (str_starts_with($callback, 'config_')) {
                    // Short single V2Ray links can be copied directly. VPN-UI
                    // OpenVPN is still delivered as .ovpn files via its existing action.
                    $configItems = is_array($config) ? $config : (is_string($config) ? [$config] : []);
                    $copyConfig = count($configItems) === 1 ? trim((string) reset($configItems)) : '';
                    if ($copyConfig !== '' && strcasecmp($copyConfig, 'OpenVPN') !== 0
                        && filter_var($copyConfig, FILTER_VALIDATE_URL)
                        && mb_strlen($copyConfig, 'UTF-8') <= 256) {
                        $button = [
                            'text' => (string) ($button['text'] ?? '📋 کپی کانفیگ'),
                            'copy_text' => ['text' => $copyConfig],
                        ];
                    }
                    $delivery['config'] = $button;
                }
            }
        }
    }
    $orderedRows = [];
    if (isset($delivery['subscription'])) $orderedRows[] = [$delivery['subscription']];
    if (isset($delivery['config'])) $orderedRows[] = [$delivery['config']];
    $hasConfigButton = isset($delivery['config']);
    // Keep connection guidance directly under the two delivery actions.
    if ($orderedRows) {
        $orderedRows[] = [[
            'text' => $textbotlang['keyboard']['viewTutorial'] ?? '📚 آموزش اتصال',
            'callback_data' => 'helpbtn',
        ]];
    }
    $cleanMarkup = $orderedRows ? json_encode(['inline_keyboard' => $orderedRows], JSON_UNESCAPED_UNICODE) : null;

    // Always include the subscription URL in the purchase receipt as well as
    // any subscription action button, so VPN-UI users receive both artifacts.
    if (is_string($sub_link) && trim($sub_link) !== '') {
        $caption .= "\n\n🔗 لینک اشتراک:\n<code>" . htmlspecialchars(trim($sub_link), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</code>";
    }
    sendmessage($user_id, $caption, $cleanMarkup, 'HTML');

    if (($panel_info['config'] ?? 'offconfig') === 'onconfig') {
        // Some legacy purchase paths passed config data here but forgot to create
        // a config callback. Deliver those links directly so the customer never
        // receives only a "service created" receipt without connection details.
        if (!$hasConfigButton) {
            $configItems = is_array($config) ? $config : (is_string($config) ? [$config] : []);
            foreach ($configItems as $configItem) {
                if (!is_string($configItem)) continue;
                $configItem = trim($configItem);
                if ($configItem === '' || strcasecmp($configItem, 'OpenVPN') === 0) continue;
                sendmessage(
                    $user_id,
                    "📥 کانفیگ اتصال:\n<code>" . htmlspecialchars($configItem, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</code>",
                    null,
                    'HTML'
                );
            }
        }

        // Native WireGuard files respect the panel's config-delivery toggle.
        sendWireguardFiles($user_id, $wireguard, $username_service);
    }

    // OpenVPN profiles returned by VPN-UI are explicit per-customer credentials.
    // Always deliver them when present; do not silently suppress them because
    // a generic config toggle was left disabled in the panel record.
    if (is_array($openvpn['profiles'] ?? null) && !empty($openvpn['profiles'])) {
        foreach (['udp', 'tcp'] as $protocol) {
            if (!empty($openvpn['profiles'][$protocol])) {
                sendOpenVpnFile($user_id, $openvpn, $protocol);
            }
        }
    } elseif (!empty($openvpn['content'])) {
        sendOpenVpnFile($user_id, $openvpn);
    }
}
function sendOpenVpnFile($user_id, $openvpn, $protocol = null)
{
    if (!is_array($openvpn)) {
        return false;
    }
    $protocol = $protocol === null ? (string) ($openvpn['protocol'] ?? 'udp') : strtolower((string) $protocol);
    if (!in_array($protocol, ['udp', 'tcp'], true)) {
        return false;
    }
    $content = $openvpn['profiles'][$protocol] ?? ($openvpn['content'] ?? '');
    if (!is_string($content) || trim($content) === '') {
        return false;
    }
    $username = (string) ($openvpn['username'] ?? '');
    $password = (string) ($openvpn['password'] ?? '');
    $safeName = preg_replace('/[^A-Za-z0-9_-]/', '', $username);
    $fileName = (substr($safeName, 0, 32) ?: 'YAZID-OpenVPN') . '-' . strtoupper($protocol) . '.ovpn';
    $filePath = qrTempPath(bin2hex(random_bytes(8)) . '.ovpn');
    if (@file_put_contents($filePath, $content, LOCK_EX) === false) {
        return false;
    }
    $caption = "فایل اتصال OpenVPN (" . strtoupper($protocol) . ") آماده است.\n";
    if ($username !== '') {
        $caption .= "نام کاربری: <code>" . htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</code>\n";
    }
    if ($password !== '') {
        $caption .= "رمز عبور: <code>" . htmlspecialchars($password, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</code>\n";
    }
    try {
        $result = telegram('sendDocument', [
            'chat_id' => $user_id,
            'document' => new CURLFile($filePath, 'application/x-openvpn-profile', $fileName),
            'caption' => trim($caption),
            'parse_mode' => 'HTML',
        ]);
    } catch (Throwable $e) {
        error_log('[YAZID] OpenVPN document send failed for user ' . (string) $user_id . ': ' . $e->getMessage());
        $result = ['ok' => false, 'description' => $e->getMessage()];
    }
    @unlink($filePath);
    if (!is_array($result) || empty($result['ok'])) {
        error_log('[YAZID] OpenVPN document send API error for user ' . (string) $user_id . ': ' . json_encode($result, JSON_UNESCAPED_UNICODE));
    }
    return $result;
}
function sendWireguardFiles($user_id, $links, $username)
{
    global $textbotlang;
    if (!is_array($links)) {
        return;
    }
    $wireguardLinks = array_values(array_filter($links, fn($link) => is_string($link) && stripos(trim($link), 'wireguard://') === 0));
    foreach ($wireguardLinks as $index => $link) {
        [$main] = explode('#', substr(trim($link), strlen('wireguard://')), 2);
        [$auth, $queryString] = array_pad(explode('?', $main, 2), 2, '');
        $at = strrpos($auth, '@');
        $endpoint = rtrim(substr($auth, $at === false ? 0 : $at + 1), '/');
        parse_str(str_replace('+', '%2B', $queryString), $rawQuery);
        $query = [];
        foreach ($rawQuery as $key => $value) {
            $query[strtolower(str_replace(['_', '-'], '', $key))] = is_array($value) ? reset($value) : $value;
        }
        $privateKey = $at === false ? ($query['privatekey'] ?? '') : rawurldecode(substr($auth, 0, $at));
        $publicKey = $query['publickey'] ?? ($query['peerpublickey'] ?? '');
        if ($endpoint === '' || $privateKey === '' || $publicKey === '') {
            continue;
        }
        $conf = "[Interface]\nPrivateKey = $privateKey\n";
        $conf .= !empty($query['address']) ? "Address = {$query['address']}\n" : "";
        $conf .= !empty($query['dns']) ? "DNS = {$query['dns']}\n" : "";
        $conf .= !empty($query['mtu']) ? "MTU = {$query['mtu']}\n" : "";
        $conf .= "\n[Peer]\nPublicKey = $publicKey\n";
        $conf .= !empty($query['presharedkey']) ? "PresharedKey = {$query['presharedkey']}\n" : "";
        $conf .= "AllowedIPs = " . ($query['allowedips'] ?? '0.0.0.0/0, ::/0') . "\n";
        $conf .= "Endpoint = $endpoint\n";
        $conf .= "PersistentKeepalive = " . ($query['keepalive'] ?? ($query['persistentkeepalive'] ?? '25')) . "\n";
        $fileName = (substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $username), 0, 12) ?: 'wireguard') . (count($wireguardLinks) > 1 ? "_" . ($index + 1) : "") . ".conf";
        $filePath = qrTempPath(bin2hex(random_bytes(6)) . ".conf");
        if (@file_put_contents($filePath, $conf) === false) {
            continue;
        }
        telegram('sendDocument', [
            'chat_id' => $user_id,
            'document' => new CURLFile($filePath, 'text/plain', $fileName),
            'caption' => $textbotlang['users']['status']['wireguardFile'],
        ]);
        @unlink($filePath);
    }
}
function isValidInvitationCode($setting, $fromId, $verfy_status)
{
    global $textbotlang;

    if ($setting['verifybucodeuser'] == "onverify" && $verfy_status != 1) {
        sendmessage($fromId, $textbotlang['users']['account']['verified'], null, 'html');
        update("user", "verify", "1", "id", $fromId);
        update("user", "cardpayment", "1", "id", $fromId);
    }
}
function createPayZarinpal($price, $order_id)
{
    global $domainhosts;
    $marchent_zarinpal = config_get('pay', "merchant_zarinpal");
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://payment.zarinpal.com/pg/v4/payment/request.json',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Accept: application/json'
        ),
    ));
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode([
        "merchant_id" => $marchent_zarinpal,
        "currency" => "IRT",
        "amount" => $price,
        "callback_url" => "https://$domainhosts/payment/zarinpal.php",
        "description" => $order_id,
        "metadata" => array(
            "order_id" => $order_id
        )
    ]));
    $response = curl_exec($curl);
    return json_decode($response, true);
}
function createPayVariza($price, $order_id)
{
    global $domainhosts;
    $api_token = trim((string) getPaySettingValue('variza_api_token', ''));
    if ($api_token === '' || $api_token === '0') {
        return ['error' => 'variza_api_token not set'];
    }
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => 'https://variza.ir/api/v1/pay',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $api_token,
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'amount' => (int) $price,
            'return_url' => 'https://' . $domainhosts . '/payment/variza.php?order=' . $order_id,
            'title' => 'YAZID order ' . $order_id,
            'expires_in' => '1h',
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $response = curl_exec($curl);
    if ($response === false) {
        $err = curl_error($curl);
        return ['error' => 'curl: ' . $err];
    }
    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['error' => 'invalid json', 'raw' => $response, 'http_code' => $httpCode];
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return ['error' => 'http ' . $httpCode, 'raw' => $response, 'decoded' => $decoded, 'http_code' => $httpCode];
    }
    return $decoded;
}
function createPayaqayepardakht($price, $order_id)
{
    global $domainhosts;
    $merchant_aqayepardakht = config_get('pay', "merchant_id_aqayepardakht");
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://panel.aqayepardakht.ir/api/v2/create',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Accept: application/json'
        ),
    ));
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode([
        'pin' => $merchant_aqayepardakht,
        'amount' => $price,
        'callback' => $domainhosts . "/payment/aqayepardakht.php",
        'invoice_id' => $order_id,
    ]));
    $response = curl_exec($curl);
    return json_decode($response, true);
}
function parseConfigs($input)
{
    $lines = explode("\n", $input);
    $configs = [];

    $currentName = null;
    $currentData = [];

    foreach ($lines as $line) {
        $line = trim($line);

        if (strpos($line, '#') === 0) {
            if ($currentName && $currentData) {
                $configs[] = [
                    'name' => $currentName,
                    'config' => implode("\n", $currentData)
                ];
            }
            $currentName = trim(substr($line, 1));
            $currentData = [];
        } else {
            if ($line !== '') {
                $currentData[] = $line;
            }
        }
    }
    if ($currentName && $currentData) {
        $configs[] = [
            'name' => $currentName,
            'config' => implode("\n", $currentData)
        ];
    }

    return $configs;
}

function mirzaRemoveInstallerPath($path)
{
    if (is_link($path) || is_file($path)) {
        return @unlink($path);
    }
    if (!is_dir($path)) {
        return true;
    }

    $entries = @scandir($path);
    if ($entries === false) {
        return false;
    }

    $removed = true;
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $removed = mirzaRemoveInstallerPath($path . '/' . $entry) && $removed;
    }

    return @rmdir($path) && $removed;
}

function mirzaInstallerNoticeTexts()
{
    global $textbotlang;
    $lang = is_array($textbotlang) && !empty($textbotlang) ? $textbotlang : null;
    if ($lang === null) {
        $lang = @include __DIR__ . '/lang/fa.php';
    }
    $notice = is_array($lang) ? ($lang['Admin']['installerNotice'] ?? null) : null;
    return [
        'user' => $notice['user'] ?? 'The bot is temporarily unavailable. Please try again later.',
        'admin' => $notice['admin'] ?? 'The install folder still exists on the server and the bot could not remove it. Delete it manually to bring the bot back.',
    ];
}

function mirzaShouldAlertInstallerAdmin($cooldown = 3600)
{
    $cacheDir = __DIR__ . '/storage/cache';
    if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
        return true;
    }
    $marker = $cacheDir . '/installer_notice';
    $last = @file_get_contents($marker);
    if ($last !== false && (time() - intval($last)) < $cooldown) {
        return false;
    }
    @file_put_contents($marker, (string) time());
    return true;
}

function mirzaNotifyInstallerBlocked()
{
    global $from_id, $adminnumber;
    if (!function_exists('sendmessage')) {
        return;
    }
    $texts = mirzaInstallerNoticeTexts();
    $adminId = isset($adminnumber) ? trim((string) $adminnumber) : '';
    $userId = isset($from_id) ? trim((string) $from_id) : '';
    $userIsAdmin = $adminId !== '' && $userId === $adminId;
    if ($userId !== '' && !isTelegramChatIdEmpty($userId)) {
        sendmessage($userId, $userIsAdmin ? $texts['admin'] : $texts['user'], null, 'HTML');
    }
    if (!$userIsAdmin && $adminId !== '' && mirzaShouldAlertInstallerAdmin()) {
        sendmessage($adminId, $texts['admin'], null, 'HTML');
    }
}

function mirzaStopForInstaller($message)
{
    error_log($message);
    mirzaNotifyInstallerBlocked();
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo $message;
    exit;
}

function mirzaEnsureInstallerRemoved()
{
    $installerDirectory = __DIR__ . '/install';
    if (!is_dir($installerDirectory)) {
        return;
    }

    if (!mirzaRemoveInstallerPath($installerDirectory)) {
        mirzaStopForInstaller('Mirza install folder still exists and could not be removed automatically; delete it manually to enable the bot.');
    }
}

function extend_product_keyboard(array $invoice, array $user, ?string $category, ?string $month, string $backCallback): string
{
    global $pdo, $textbotlang;
    $sql = "SELECT * FROM product WHERE (Location = :loc OR Location = '/all') AND agent = :agent AND one_buy_status = '0'";
    $params = [':loc' => $invoice['Service_location'], ':agent' => $user['agent']];
    if ($category !== null) {
        $sql .= " AND category = :category";
        $params[':category'] = $category;
    }
    if ($month !== null && $month !== '') {
        $sql .= " AND Service_time = :monthe";
        $params[':monthe'] = $month;
    }
    $sql .= " ORDER BY display_order, id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $showPrice = config_get('shop', "statusshowprice");
    $kb = ['inline_keyboard' => []];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $hidden = json_decode((string) $row['hide_panel'], true);
        if (is_array($hidden) && in_array($invoice['Service_location'], $hidden))
            continue;
        $price = $row['price_product'];
        if (intval($user['pricediscount']) != 0)
            $price = $price - ($price * $user['pricediscount']) / 100;
        $label = $row['name_product'];
        if ($showPrice != "offshowprice")
            $label .= " - " . number_format($price) . $textbotlang['common']['labels']['tomanUnit'];
        $kb['inline_keyboard'][] = [['text' => $label, 'callback_data' => "serviceextendselect_" . $row['code_product']]];
    }
    if ($invoice['name_product'] == $textbotlang['users']['customSellVolume']['btnVolume'] || $invoice['name_product'] == $textbotlang['users']['customSellVolume']['btnService']) {
        $kb['inline_keyboard'][] = [['text' => $textbotlang['keyboard']['selectCurrentService'], 'callback_data' => "serviceextendselect_pre"]];
    }
    $kb['inline_keyboard'][] = [['text' => $textbotlang['keyboard']['backToPreviousMenu'], 'callback_data' => $backCallback]];
    return json_encode($kb);
}
