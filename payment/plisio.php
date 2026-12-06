<?php
ini_set('error_log', 'error_log');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../jdf.php';
require_once __DIR__ . '/../botapi.php';
require_once __DIR__ . '/../panels/Api/Marzban.php';
require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/../keyboard.php';
require_once __DIR__ . '/../panels.php';
require __DIR__ . '/../vendor/autoload.php';

$ManagePanel = new ManagePanel();
$textbotlang = languagechange();

function plisio_callback_response(int $code, string $message): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

$data = $_POST;
if (!$data && !empty($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string) $raw, true);
    $data = is_array($decoded) ? $decoded : [];
}
$verifyHash = (string) ($data['verify_hash'] ?? '');
$orderId = trim((string) ($data['order_number'] ?? ''));
$txnId = trim((string) ($data['txn_id'] ?? ''));
if ($verifyHash === '' || $orderId === '' || $txnId === '') {
    plisio_callback_response(400, 'invalid callback');
}

$payment = select('payment_report', '*', 'id_order', $orderId, 'select');
if (!$payment || ($payment['Payment_Method'] ?? '') !== 'plisio') {
    plisio_callback_response(404, 'order not found');
}
setPaymentBotContext($payment);
$secret = trim((string) config_get('pay', 'apinowpayment', ''));
if ($secret === '') {
    error_log('Plisio callback: API key missing for order ' . $orderId);
    plisio_callback_response(500, 'payment gateway not configured');
}

unset($data['verify_hash']);
ksort($data);
if (isset($data['expire_utc'])) {
    $data['expire_utc'] = (string) $data['expire_utc'];
}
if (isset($data['tx_urls'])) {
    $data['tx_urls'] = html_entity_decode((string) $data['tx_urls']);
}
$expectedHash = hash_hmac('sha1', serialize($data), $secret);
if (!hash_equals($expectedHash, $verifyHash)) {
    error_log('Plisio callback: signature mismatch for order ' . $orderId);
    plisio_callback_response(403, 'invalid signature');
}
if ((string) ($payment['dec_not_confirmed'] ?? '') !== $txnId) {
    plisio_callback_response(409, 'invoice mismatch');
}
if (($data['ipn_type'] ?? '') !== 'invoice' || ($data['status'] ?? '') !== 'completed') {
    plisio_callback_response(200, 'ignored');
}
if (($payment['payment_Status'] ?? '') === 'expire') {
    plisio_callback_response(200, 'expired');
}
if (!claimPaymentPaid($orderId)) {
    plisio_callback_response(200, 'already processed');
}

try {
    DirectPayment($orderId, __DIR__ . '/../images.jpg');
} catch (Throwable $error) {
    error_log('Plisio callback: payment delivery failed for ' . $orderId . ': ' . $error->getMessage());
    plisio_callback_response(500, 'delivery failed');
}

$cashbackPercent = (int) config_get('pay', 'chashbackplisio', 0);
if ($cashbackPercent > 0) {
    $reward = (int) floor(((int) $payment['price']) * $cashbackPercent / 100);
    if ($reward > 0) {
        addBalance($payment['id_user'], $reward);
        sendmessage($payment['id_user'], sprintf($textbotlang['paymentGateway']['giftReport'], number_format($reward)), null, 'HTML');
    }
}

$reportSettings = config_all('setting');
$paymentTopic = config_get('topic', 'depositreport');
if (!empty($reportSettings['Channel_Report']) && $paymentTopic) {
    $buyer = select('user', '*', 'id', $payment['id_user'], 'select');
    $report = '✅ پرداخت Plisio تأیید شد'
        . "\n👤 کاربر: <code>" . htmlspecialchars((string) $payment['id_user'], ENT_QUOTES, 'UTF-8') . '</code>'
        . "\n💰 مبلغ: " . number_format((int) $payment['price']) . ' تومان'
        . "\n🧾 فاکتور: <code>" . htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8') . '</code>'
        . "\n🔗 تراکنش: <code>" . htmlspecialchars($txnId, ENT_QUOTES, 'UTF-8') . '</code>';
    telegram('sendmessage', [
        'chat_id' => $reportSettings['Channel_Report'],
        'message_thread_id' => $paymentTopic,
        'text' => $report,
        'parse_mode' => 'HTML',
    ]);
}
plisio_callback_response(200, 'ok');
