<?php
declare(strict_types=1);

/** Private HMAC-authenticated bridge for YAZID BOT FACTORY. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function yazid_bridge_reply(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function yazid_bridge_fail(int $status, string $code, string $message): never
{
    yazid_bridge_reply($status, ['ok' => false, 'error' => $code, 'message' => $message]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    yazid_bridge_fail(405, 'method_not_allowed', 'Only POST is supported.');
}
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    yazid_bridge_fail(400, 'https_required', 'The private bridge requires HTTPS.');
}

$secret = (string) getenv('YAZID_FACTORY_BRIDGE_SECRET');
if (strlen($secret) < 32) {
    yazid_bridge_fail(503, 'bridge_not_configured', 'The private bridge is not configured.');
}
$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 16384) {
    yazid_bridge_fail(413, 'body_too_large', 'Request body is too large.');
}

$timestamp = (string) ($_SERVER['HTTP_X_YAZID_TIMESTAMP'] ?? '');
$idempotencyKey = (string) ($_SERVER['HTTP_X_YAZID_IDEMPOTENCY_KEY'] ?? '');
$signature = (string) ($_SERVER['HTTP_X_YAZID_SIGNATURE'] ?? '');
$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
if (!preg_match('/^\d{10}$/', $timestamp)
    || abs(time() - (int) $timestamp) > 300
    || !preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $idempotencyKey)
    || !preg_match('/^[a-f0-9]{64}$/', $signature)
    || $path !== '/panel/factory_bridge.php') {
    yazid_bridge_fail(401, 'invalid_auth_headers', 'Bridge authentication headers are invalid.');
}

$decoded = json_decode($rawBody, true);
if (!is_array($decoded) || array_is_list($decoded)) {
    yazid_bridge_fail(400, 'invalid_json', 'A JSON object is required.');
}
$canonical = implode("\n", ['POST', $path, $timestamp, $idempotencyKey, hash('sha256', $rawBody)]);
if (!hash_equals(hash_hmac('sha256', $canonical, $secret), $signature)) {
    yazid_bridge_fail(401, 'invalid_signature', 'Bridge request signature is invalid.');
}

$action = (string) ($decoded['action'] ?? '');
$customerId = (string) ($decoded['customer_telegram_id'] ?? '');
if (!preg_match('/^[1-9]\d{4,19}$/', $customerId)) {
    yazid_bridge_fail(422, 'invalid_customer', 'Customer Telegram ID is invalid.');
}
if ($action === 'provision') {
    if (count($decoded) !== 3 || !is_string($decoded['bot_token'] ?? null) || $decoded['bot_token'] === '') {
        yazid_bridge_fail(422, 'invalid_payload', 'Provision request fields are invalid.');
    }
} elseif ($action === 'lifecycle') {
    if (count($decoded) !== 4
        || !preg_match('/^[1-9]\d{4,14}$/', (string) ($decoded['bot_id'] ?? ''))
        || !in_array(($decoded['operation'] ?? null), ['pause', 'resume', 'restart', 'delete'], true)) {
        yazid_bridge_fail(422, 'invalid_payload', 'Lifecycle request fields are invalid.');
    }
} else {
    yazid_bridge_fail(400, 'unsupported_action', 'The requested bridge action is not supported.');
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/botapi.php';
require_once __DIR__ . '/factory_standalone_lib.php';
require_once __DIR__ . '/factory_bot_admin_lib.php';
global $pdo, $APIKEY, $domainhosts;
if (!$pdo instanceof PDO || !is_string($APIKEY ?? null)) {
    yazid_bridge_fail(503, 'database_unavailable', 'YAZID database is unavailable.');
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS yazid_factory_bridge_requests (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        idempotency_key VARCHAR(128) NOT NULL UNIQUE,
        request_hash CHAR(64) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        response_json MEDIUMTEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $lockName = 'yazid_bridge_' . substr(hash('sha256', $idempotencyKey), 0, 40);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        yazid_bridge_fail(409, 'request_in_progress', 'This idempotency key is currently being processed.');
    }

    $requestHash = hash('sha256', $rawBody);
    $existing = $pdo->prepare('SELECT request_hash, status, response_json FROM yazid_factory_bridge_requests WHERE idempotency_key = ? LIMIT 1');
    $existing->execute([$idempotencyKey]);
    $row = $existing->fetch(PDO::FETCH_ASSOC);
    if (is_array($row)) {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        if (!hash_equals((string) $row['request_hash'], $requestHash)) {
            yazid_bridge_fail(409, 'idempotency_conflict', 'This idempotency key was already used for a different request.');
        }
        if ($row['status'] === 'completed' && is_string($row['response_json'])) {
            yazid_bridge_reply(200, json_decode($row['response_json'], true) ?: ['ok' => false, 'error' => 'invalid_cached_response']);
        }
        yazid_bridge_fail(409, 'request_incomplete', 'The previous request did not complete; use a new idempotency key after checking instance status.');
    }

    $insert = $pdo->prepare("INSERT INTO yazid_factory_bridge_requests (idempotency_key, request_hash, status) VALUES (?, ?, 'pending')");
    $insert->execute([$idempotencyKey, $requestHash]);

    try {
        if ($action === 'provision') {
            $result = yazid_factory_standalone_create($pdo, (string) $decoded['bot_token'], $customerId);
        } else {
            $botId = (string) $decoded['bot_id'];
            $operation = (string) $decoded['operation'];
            $find = $pdo->prepare('SELECT * FROM yazid_bot_instances WHERE bot_id = ? AND admin_id = ? LIMIT 1');
            $find->execute([(int) $botId, $customerId]);
            $instance = $find->fetch(PDO::FETCH_ASSOC);
            if (!is_array($instance)) throw new RuntimeException('ربات متعلق به این حساب نیست یا پیدا نشد.');
            [$validatedBotId, $folder, $dbName, $runtimeType] = yazid_factory_admin_validate_row($instance);
            if ($runtimeType !== 'standalone') throw new RuntimeException('این عملیات فقط برای ربات اختصاصی مجاز است.');
            if (!in_array((string) ($instance['status'] ?? ''), ['active', 'paused'], true)) {
                throw new RuntimeException('وضعیت فعلی ربات اجازه این عملیات را نمی‌دهد.');
            }
            $botToken = yazid_factory_admin_decrypt_token((string) $instance['token_cipher'], (string) $APIKEY);
            $hookUrl = 'https://' . $domainhosts . '/' . $folder . '/index.php?secret=' . (string) $instance['webhook_secret'];

            if ($operation === 'pause') {
                $hook = ybf_telegram('deleteWebhook', ['drop_pending_updates' => false], $botToken);
                if (empty($hook['ok']) && stripos((string) ($hook['description'] ?? ''), 'webhook is not set') === false) {
                    throw new RuntimeException('توقف وب‌هوک ربات ناموفق بود.');
                }
                $pdo->prepare("UPDATE yazid_bot_instances SET status = 'paused' WHERE bot_id = ? AND admin_id = ?")
                    ->execute([(int) $validatedBotId, $customerId]);
            } elseif ($operation === 'resume' || $operation === 'restart') {
                if ($operation === 'restart') {
                    ybf_telegram('deleteWebhook', ['drop_pending_updates' => false], $botToken);
                }
                $hook = ybf_telegram('setWebhook', ['url' => $hookUrl], $botToken);
                if (empty($hook['ok'])) throw new RuntimeException('فعال‌سازی وب‌هوک ربات ناموفق بود.');
                $pdo->prepare("UPDATE yazid_bot_instances SET status = 'active' WHERE bot_id = ? AND admin_id = ?")
                    ->execute([(int) $validatedBotId, $customerId]);
            } else {
                yazid_factory_admin_delete($pdo, $instance, (string) $APIKEY);
            }
            $result = ['bot_id' => $validatedBotId, 'operation' => $operation, 'status' => $operation === 'delete' ? 'deleted' : ($operation === 'pause' ? 'paused' : 'active')];
        }

        $response = ['ok' => true, 'instance' => $result];
        $save = $pdo->prepare("UPDATE yazid_factory_bridge_requests SET status = 'completed', response_json = ? WHERE idempotency_key = ?");
        $save->execute([json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $idempotencyKey]);
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        yazid_bridge_reply(201, $response);
    } catch (Throwable $error) {
        error_log('YAZID Factory bridge action failed: ' . $error->getMessage());
        $safe = ['ok' => false, 'error' => 'operation_failed', 'message' => 'عملیات انجام نشد؛ گزارش خطا در سرور ثبت شد.'];
        $save = $pdo->prepare("UPDATE yazid_factory_bridge_requests SET status = 'failed', response_json = ? WHERE idempotency_key = ?");
        $save->execute([json_encode($safe, JSON_UNESCAPED_UNICODE), $idempotencyKey]);
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        yazid_bridge_reply(422, $safe);
    }
} catch (Throwable $error) {
    error_log('YAZID Factory bridge error: ' . $error->getMessage());
    yazid_bridge_fail(500, 'bridge_error', 'The YAZID bridge could not process this request.');
}
