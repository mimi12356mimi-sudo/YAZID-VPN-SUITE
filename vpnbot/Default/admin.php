<?php

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
#----------------[  admin section  ]------------------#

$textadmin = ["panel", "/panel", "پنل مدیریت", "ادمین", "👨‍💼 پنل مدیریت", "🛠 پنل مدیریت"];
if ($datain === "admin") $text = "پنل مدیریت";
if (!in_array($from_id, $admin_idsmain) and !in_array($from_id, $admin_ids) and (int) $from_id !== (int) ($dataBase['id_user'] ?? 0)) {
    return;
}
// Remove the old inline main-menu buttons from the callback message.
// The admin controls are provided only by the persistent reply keyboard.
if ($datain === "admin" && !empty($message_id)) {
    // Delete the previous inline-menu message; admin controls are reply-keyboard only.
    telegram('deleteMessage', [
        'chat_id' => $from_id,
        'message_id' => $message_id,
    ]);
    if (!empty($callback_query_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
    }
}

$saveAgentBotSetting = static function (array $newSetting) use ($ApiToken): bool {
    $encoded = json_encode($newSetting, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }
    update("botsaz", "setting", $encoded, "bot_token", $ApiToken);
    return true;
};

$agentFinanceCatalog = [
    'card' => ['label' => '💳 کارت‌به‌کارت', 'setting' => 'Cartstatus', 'on' => 'oncard', 'off' => 'offcard', 'fields' => ['minbalancecart' => 'حداقل مبلغ', 'maxbalancecart' => 'حداکثر مبلغ', 'chashbackcart' => 'درصد کش‌بک', 'helpcart' => 'متن راهنمای پرداخت']],
    'plisio' => ['label' => '🌐 Plisio', 'setting' => 'nowpaymentstatus', 'on' => 'onnowpayment', 'off' => 'offnowpayment', 'fields' => ['apinowpayment' => 'کلید API', 'minbalanceplisio' => 'حداقل مبلغ', 'maxbalanceplisio' => 'حداکثر مبلغ', 'chashbackplisio' => 'درصد کش‌بک', 'helpplisio' => 'متن راهنمای پرداخت']],
    'nowpayment' => ['label' => '🌐 NOWPayments', 'setting' => 'statusnowpayment', 'on' => '1', 'off' => '0', 'fields' => ['marchent_tronseller' => 'کلید API', 'minbalancenowpayment' => 'حداقل مبلغ', 'maxbalancenowpayment' => 'حداکثر مبلغ', 'cashbacknowpayment' => 'درصد کش‌بک', 'helpnowpayment' => 'متن راهنمای پرداخت']],
    'iranpay1' => ['label' => '🇮🇷 ایران‌پی ۱', 'setting' => 'statusSwapWallet', 'on' => 'onSwapinoBot', 'off' => 'offSwapinoBot', 'fields' => ['marchent_floypay' => 'کلید API', 'minbalanceiranpay1' => 'حداقل مبلغ', 'maxbalanceiranpay1' => 'حداکثر مبلغ', 'chashbackiranpay1' => 'درصد کش‌بک', 'helpiranpay1' => 'متن راهنمای پرداخت']],
    'iranpay2' => ['label' => '🇮🇷 ایران‌پی ۲', 'setting' => 'statustarnado', 'on' => 'onternado', 'off' => 'offternado', 'fields' => ['apiternado' => 'کلید API', 'minbalanceiranpay2' => 'حداقل مبلغ', 'maxbalanceiranpay2' => 'حداکثر مبلغ', 'feestatusternado' => 'وضعیت کارمزد (onfeeternado/offfeeternado)', 'feeternado' => 'مقدار کارمزد', 'chashbackiranpay2' => 'درصد کش‌بک', 'helpiranpay2' => 'متن راهنمای پرداخت']],
    'iranpay3' => ['label' => '🇮🇷 ایران‌پی ۳', 'setting' => 'statusiranpay3', 'on' => 'oniranpay3', 'off' => 'offiranpay3', 'fields' => ['apiiranpay' => 'کلید API', 'walletaddress' => 'آدرس کیف پول', 'minbalanceiranpay' => 'حداقل مبلغ', 'maxbalanceiranpay' => 'حداکثر مبلغ', 'chashbackiranpay3' => 'درصد کش‌بک', 'helpiranpay3' => 'متن راهنمای پرداخت']],
    'iranpay4' => ['label' => '🇮🇷 آبان‌گیت‌وی', 'setting' => 'statusiranpay4', 'on' => 'oniranpay4', 'off' => 'offiranpay4', 'fields' => ['apiiranpay4' => 'کلید API', 'endpointiranpay4' => 'آدرس API (HTTPS)', 'minbalanceiranpay4' => 'حداقل مبلغ', 'maxbalanceiranpay4' => 'حداکثر مبلغ', 'dailylimitiranpay4' => 'سقف روزانه', 'chashbackiranpay4' => 'درصد کش‌بک', 'helpiranpay4' => 'متن راهنمای پرداخت']],
    'aqayepardakht' => ['label' => '💠 آقای پرداخت', 'setting' => 'statusaqayepardakht', 'on' => 'onaqayepardakht', 'off' => 'offaqayepardakht', 'fields' => ['merchant_id_aqayepardakht' => 'مرچنت / پین', 'minbalanceaqayepardakht' => 'حداقل مبلغ', 'maxbalanceaqayepardakht' => 'حداکثر مبلغ', 'chashbackaqaypardokht' => 'درصد کش‌بک', 'helpaqayepardakht' => 'متن راهنمای پرداخت']],
    'zarinpal' => ['label' => '💛 زرین‌پال', 'setting' => 'zarinpalstatus', 'on' => 'onzarinpal', 'off' => 'offzarinpal', 'fields' => ['merchant_zarinpal' => 'مرچنت آی‌دی', 'minbalancezarinpal' => 'حداقل مبلغ', 'maxbalancezarinpal' => 'حداکثر مبلغ', 'chashbackzarinpal' => 'درصد کش‌بک', 'helpzarinpal' => 'متن راهنمای پرداخت']],
    'variza' => ['label' => '🟣 واریزا', 'setting' => 'variza_status', 'on' => 'onvariza', 'off' => 'offvariza', 'fields' => ['variza_api_token' => 'توکن API', 'variza_webhook_secret' => 'Webhook Secret', 'minbalancevariza' => 'حداقل مبلغ', 'maxbalancevariza' => 'حداکثر مبلغ', 'chashbackvariza' => 'درصد کش‌بک', 'helpvariza' => 'متن راهنمای پرداخت']],
    'digi' => ['label' => '₿ پرداخت رمزارزی دستی', 'setting' => 'digistatus', 'on' => 'ondigi', 'off' => 'offdigi', 'fields' => ['walletaddress' => 'آدرس کیف پول', 'minbalancedigitaltron' => 'حداقل مبلغ', 'maxbalancedigitaltron' => 'حداکثر مبلغ', 'helpofflinearze' => 'متن راهنمای پرداخت']],
    'star' => ['label' => '⭐ Telegram Stars', 'setting' => 'statusstar', 'on' => '1', 'off' => '0', 'fields' => ['minbalancestar' => 'حداقل مبلغ', 'maxbalancestar' => 'حداکثر مبلغ', 'chashbackstar' => 'درصد کش‌بک', 'helpstar' => 'متن راهنمای پرداخت']],
];
$agentFinanceSettings = is_array($setting['agent_payment'] ?? null) ? $setting['agent_payment'] : [];
$agentFinanceMenu = static function () use (&$setting, $agentFinanceCatalog): string {
    $rows = [];
    foreach ($agentFinanceCatalog as $id => $gateway) {
        $current = (string) ($setting['agent_payment'][$gateway['setting']] ?? $gateway['off']);
        $mark = $current === $gateway['on'] ? '✅' : '❌';
        $rows[] = [['text' => $mark . ' ' . $gateway['label'], 'callback_data' => 'agentfinance_gateway_' . $id]];
    }
    $rows[] = [['text' => '💳 تنظیم اطلاعات کارت‌به‌کارت', 'callback_data' => 'agentfinance_cardinfo']];
    $rows[] = [['text' => '↩️ بازگشت به پنل مدیریت', 'callback_data' => 'agentfinance_back']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
};
if ($text === '💳 مالی') {
    step('home', $from_id);
    sendmessage($from_id, "💳 <b>مدیریت مالی ربات نمایندگی</b>\n\nتمام کلیدها و تنظیمات این بخش فقط برای همین ربات ذخیره می‌شوند. برای فعال شدن هر درگاه، ابتدا اطلاعات اختصاصی آن را وارد کن و سپس وضعیتش را روشن کن.", $agentFinanceMenu(), 'HTML');
    return;
} elseif ($datain === 'agentfinance') {
    step('home', $from_id);
    Editmessagetext($from_id, $message_id, "💳 <b>مدیریت مالی ربات نمایندگی</b>\n\nتمام کلیدها و تنظیمات این بخش فقط برای همین ربات ذخیره می‌شوند. برای فعال شدن هر درگاه، ابتدا اطلاعات اختصاصی آن را وارد کن و سپس وضعیتش را روشن کن.", $agentFinanceMenu(), 'HTML');
    return;
} elseif ($datain === 'agentfinance_back') {
    step('home', $from_id);
    telegram('deleteMessage', ['chat_id' => $from_id, 'message_id' => $message_id]);
    sendmessage($from_id, 'پنل مدیریت ربات نمایندگی', $keyboardadmin, 'HTML');
    return;
} elseif ($datain === 'agentfinance_cardinfo' || $text === 'متن کارت') {
    $cardNumber = trim((string) ($setting['card_number'] ?? ''));
    $cardOwner = trim((string) ($setting['card_owner'] ?? ''));
    $cardBank = trim((string) ($setting['card_bank'] ?? ''));
    $cardDescription = trim((string) ($setting['card_description'] ?? ''));
    $legacyCardInfo = trim((string) ($setting['cart_info'] ?? ''));
    $cardSummary = "💳 <b>اطلاعات کارت‌به‌کارت این ربات</b>\n\n"
        . "🔢 شماره کارت: " . ($cardNumber !== '' ? '<code>' . htmlspecialchars($cardNumber, ENT_QUOTES, 'UTF-8') . '</code>' : '❌ تنظیم نشده') . "\n"
        . "👤 نام صاحب کارت: " . ($cardOwner !== '' ? htmlspecialchars($cardOwner, ENT_QUOTES, 'UTF-8') : '❌ تنظیم نشده') . "\n"
        . "🏦 بانک: " . ($cardBank !== '' ? htmlspecialchars($cardBank, ENT_QUOTES, 'UTF-8') : 'تنظیم نشده') . "\n"
        . "📝 توضیحات: " . ($cardDescription !== '' ? htmlspecialchars($cardDescription, ENT_QUOTES, 'UTF-8') : 'ندارد');
    if ($cardNumber === '' && $cardOwner === '' && $legacyCardInfo !== '') {
        $cardSummary .= "\n\n⚠️ <b>متن قدیمی کارت:</b>\n" . htmlspecialchars($legacyCardInfo, ENT_QUOTES, 'UTF-8') . "\nبرای نمایش مرتب به مشتری، شماره کارت و نام صاحب کارت را جداگانه ثبت کن.";
    }
    $cardKeyboard = ['inline_keyboard' => [
        [['text' => '✏️ شماره کارت', 'callback_data' => 'agentfinance_card_edit_number']],
        [['text' => '✏️ نام صاحب کارت', 'callback_data' => 'agentfinance_card_edit_owner']],
        [['text' => '✏️ نام بانک', 'callback_data' => 'agentfinance_card_edit_bank']],
        [['text' => '✏️ توضیحات پرداخت', 'callback_data' => 'agentfinance_card_edit_description']],
        [['text' => '🗑 پاک‌کردن همه اطلاعات کارت', 'callback_data' => 'agentfinance_card_clear']],
        [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'agentfinance']],
    ]];
    step('home', $from_id);
    sendmessage($from_id, $cardSummary, json_encode($cardKeyboard, JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^agentfinance_card_edit_(number|owner|bank|description)$/', (string) $datain, $cardFieldMatch)) {
    $field = $cardFieldMatch[1];
    savedata('clear', 'agent_card_field', $field);
    $prompts = [
        'number' => 'شماره کارت ۱۶ رقمی را ارسال کن (مثلاً 6037-xxxx-xxxx-xxxx).',
        'owner' => 'نام و نام خانوادگی صاحب کارت را دقیق ارسال کن.',
        'bank' => 'نام بانک را ارسال کن. برای حذف نام بانک «پاک» را بفرست.',
        'description' => 'توضیحات پرداخت را ارسال کن؛ مثلاً «فقط به نام صاحب کارت واریز شود». برای حذف «پاک» را بفرست.',
    ];
    sendmessage($from_id, $prompts[$field], $backadmin, 'HTML');
    step('agentfinance_card_field_value', $from_id);
    return;
} elseif ($datain === 'agentfinance_card_clear') {
    foreach (['card_number', 'card_owner', 'card_bank', 'card_description', 'cart_info'] as $cardKey) unset($setting[$cardKey]);
    $saveAgentBotSetting($setting);
    step('home', $from_id);
    sendmessage($from_id, '🗑 اطلاعات کارت‌به‌کارت این ربات پاک شد.', $keyboardadmin, 'HTML');
    return;
} elseif (($user['step'] ?? '') === 'agentfinance_card_field_value') {
    $pending = json_decode((string) ($user['Processing_value'] ?? ''), true);
    $field = is_array($pending) ? (string) ($pending['agent_card_field'] ?? '') : '';
    if (!in_array($field, ['number', 'owner', 'bank', 'description'], true)) {
        step('home', $from_id);
        sendmessage($from_id, '❌ نشست ویرایش کارت معتبر نیست؛ دوباره از منوی مالی اقدام کن.', $keyboardadmin, 'HTML');
        return;
    }
    $value = trim((string) $text);
    if ($field === 'number') {
        $digits = preg_replace('/\\D+/', '', $value) ?? '';
        if (strlen($digits) !== 16) {
            sendmessage($from_id, '❌ شماره کارت باید دقیقاً ۱۶ رقم باشد. دوباره ارسال کن.', $backadmin, 'HTML');
            return;
        }
        $setting['card_number'] = implode('-', str_split($digits, 4));
    } elseif ($field === 'owner') {
        if ($value === '' || mb_strlen($value, 'UTF-8') < 3 || mb_strlen($value, 'UTF-8') > 80) {
            sendmessage($from_id, '❌ نام صاحب کارت را کامل و معتبر وارد کن.', $backadmin, 'HTML');
            return;
        }
        $setting['card_owner'] = $value;
    } elseif ($field === 'bank') {
        if ($value === 'پاک') unset($setting['card_bank']);
        elseif ($value !== '' && mb_strlen($value, 'UTF-8') <= 60) $setting['card_bank'] = $value;
        else { sendmessage($from_id, '❌ نام بانک معتبر نیست.', $backadmin, 'HTML'); return; }
    } else {
        if ($value === 'پاک') unset($setting['card_description']);
        elseif (mb_strlen($value, 'UTF-8') <= 500) $setting['card_description'] = $value;
        else { sendmessage($from_id, '❌ توضیحات حداکثر ۵۰۰ کاراکتر باشد.', $backadmin, 'HTML'); return; }
    }
    unset($setting['cart_info']);
    if (!$saveAgentBotSetting($setting)) {
        sendmessage($from_id, '❌ ذخیره اطلاعات کارت انجام نشد؛ دوباره تلاش کن.', $backadmin, 'HTML');
        return;
    }
    step('home', $from_id);
    sendmessage($from_id, '✅ اطلاعات کارت ذخیره شد. از منوی مالی دوباره «تنظیم اطلاعات کارت‌به‌کارت» را باز کن تا نتیجه را ببینی.', $keyboardadmin, 'HTML');
    return;
} elseif (preg_match('/^agentfinance_gateway_([a-z0-9]+)$/', (string) $datain, $financeGatewayMatch) && isset($agentFinanceCatalog[$financeGatewayMatch[1]])) {
    $gatewayId = $financeGatewayMatch[1];
    $gateway = $agentFinanceCatalog[$gatewayId];
    $current = (string) ($setting['agent_payment'][$gateway['setting']] ?? $gateway['off']);
    $enabled = $current === $gateway['on'];
    $rows = [[['text' => $enabled ? '🔴 خاموش کردن درگاه' : '🟢 روشن کردن درگاه', 'callback_data' => 'agentfinance_toggle_' . $gatewayId]]];
    foreach ($gateway['fields'] as $field => $label) {
        $rows[] = [['text' => '✏️ ' . $label, 'callback_data' => 'agentfinance_edit_' . $field]];
    }
    $rows[] = [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'agentfinance']];
    $gatewayHint = $gatewayId === 'variza' ? PHP_EOL . PHP_EOL . '🔗 آدرس وب‌هوک واریزا را در پنل درگاه ثبت کن:' . PHP_EOL . '<code>https://' . $domainhosts . '/payment/variza_webhook.php</code>' : '';
    $gatewayDescription = '⚙️ <b>' . htmlspecialchars($gateway['label'], ENT_QUOTES, 'UTF-8') . '</b>' . PHP_EOL . 'وضعیت: ' . ($enabled ? 'فعال' : 'غیرفعال') . PHP_EOL . PHP_EOL . 'ابتدا اطلاعات درگاه را کامل کن؛ سپس آن را فعال کن.' . $gatewayHint;
    Editmessagetext($from_id, $message_id, $gatewayDescription, json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^agentfinance_toggle_([a-z0-9]+)$/', (string) $datain, $financeToggleMatch) && isset($agentFinanceCatalog[$financeToggleMatch[1]])) {
    $gatewayId = $financeToggleMatch[1];
    $gateway = $agentFinanceCatalog[$gatewayId];
    $current = (string) ($setting['agent_payment'][$gateway['setting']] ?? $gateway['off']);
    $setting['agent_payment'][$gateway['setting']] = $current === $gateway['on'] ? $gateway['off'] : $gateway['on'];
    $saveAgentBotSetting($setting);
    $rows = [[['text' => '↩️ بازگشت به تنظیمات درگاه', 'callback_data' => 'agentfinance_gateway_' . $gatewayId]], [['text' => '💳 بازگشت به مالی', 'callback_data' => 'agentfinance']]];
    Editmessagetext($from_id, $message_id, 'وضعیت درگاه ذخیره شد: ' . ($setting['agent_payment'][$gateway['setting']] === $gateway['on'] ? 'فعال' : 'غیرفعال'), json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^agentfinance_edit_([a-zA-Z0-9_]+)$/', (string) $datain, $financeEditMatch)) {
    $field = $financeEditMatch[1];
    $knownField = false;
    foreach ($agentFinanceCatalog as $gateway) {
        if (array_key_exists($field, $gateway['fields'])) { $knownField = true; break; }
    }
    if (!$knownField) return;
    savedata('clear', 'agent_finance_field', $field);
    sendmessage($from_id, 'مقدار جدید را ارسال کن. برای پاک‌کردن مقدار فعلی، عبارت <code>پاک</code> را بفرست.', $backadmin, 'HTML');
    step('agentfinance_value', $from_id);
    return;
} elseif (($user['step'] ?? '') === 'agentfinance_value') {
    $pending = json_decode((string) ($user['Processing_value'] ?? ''), true);
    $field = is_array($pending) ? (string) ($pending['agent_finance_field'] ?? '') : '';
    $knownField = false;
    foreach ($agentFinanceCatalog as $gateway) {
        if (array_key_exists($field, $gateway['fields'])) { $knownField = true; break; }
    }
    if (!$knownField) {
        step('home', $from_id);
        sendmessage($from_id, '❌ فیلد تنظیمات معتبر نیست؛ دوباره از منوی مالی انتخاب کن.', $keyboardadmin, 'HTML');
        return;
    }
    $value = trim((string) $text);
    if ($field === 'feestatusternado' && !in_array($value, ['onfeeternado', 'offfeeternado'], true)) {
        sendmessage($from_id, '❌ فقط onfeeternado یا offfeeternado معتبر است.', $backadmin, 'HTML');
        return;
    }
    if ($value !== 'پاک' && preg_match('/^(minbalance|maxbalance|chashback|dailylimit|feeternado)/i', $field) && !preg_match('/^\d+(?:\.\d+)?$/', $value)) {
        sendmessage($from_id, '❌ برای این گزینه فقط عدد معتبر بفرست.', $backadmin, 'HTML');
        return;
    }
    if ($value === 'پاک') unset($setting['agent_payment'][$field]);
    else $setting['agent_payment'][$field] = $value;
    $saveAgentBotSetting($setting);
    step('home', $from_id);
    sendmessage($from_id, '✅ تنظیمات مالی این ربات ذخیره شد.', $keyboardadmin, 'HTML');
    return;
}

if ($text === "📣 گروه گزارشات") {
    $currentGroup = (string) ($setting['agent_report_group'] ?? 'تنظیم نشده');
    sendmessage($from_id, "📣 <b>گروه گزارشات اختصاصی این ربات</b>\n\nربات را در یک گروه سوپرگروه دارای Topics اضافه کن و دسترسی ادمین با مجوز <b>Manage Topics</b> بده. سپس شناسه گروه مثل <code>-1001234567890</code> یا آیدی عمومی <code>@GroupName</code> را بفرست.\n\nگروه فعلی: <code>" . htmlspecialchars($currentGroup, ENT_QUOTES, 'UTF-8') . "</code>", $backadmin, 'HTML');
    step("yazid_agent_report_group", $from_id);
    return;
} elseif (($user['step'] ?? '') === "yazid_agent_report_group") {
    $chatId = trim((string) $text);
    if (!preg_match('/^(?:-100[0-9]{6,}|@[A-Za-z0-9_]{5,})$/', $chatId)) {
        sendmessage($from_id, "❌ شناسه گروه معتبر نیست. شناسه سوپرگروه یا @username را ارسال کن.", $backadmin, 'HTML');
        return;
    }
    $chat = telegram('getChat', ['chat_id' => $chatId]);
    if (empty($chat['ok'])) {
        sendmessage($from_id, "❌ ربات نتوانست گروه را پیدا کند. اول ربات را به گروه اضافه کن و دوباره شناسه را بفرست.\n\n<code>" . htmlspecialchars((string) ($chat['description'] ?? 'Unknown error'), ENT_QUOTES, 'UTF-8') . "</code>", $backadmin, 'HTML');
        return;
    }
    if (empty($chat['result']['is_forum'])) {
        sendmessage($from_id, "❌ این گروه Topics ندارد. از تنظیمات گروه، قابلیت Topics را فعال کن و دوباره امتحان کن.", $backadmin, 'HTML');
        return;
    }
    $me = telegram('getMe');
    $botId = (int) ($me['result']['id'] ?? 0);
    $member = $botId > 0 ? telegram('getChatMember', ['chat_id' => $chatId, 'user_id' => $botId]) : ['ok' => false];
    $memberStatus = $member['result']['status'] ?? '';
    $canManageTopics = $memberStatus === 'creator' || ($memberStatus === 'administrator' && !empty($member['result']['can_manage_topics']));
    if (!$canManageTopics) {
        sendmessage($from_id, "❌ ربات باید در گروه ادمین باشد و مجوز <b>Manage Topics</b> داشته باشد.", $backadmin, 'HTML');
        return;
    }
    $oldGroup = (string) ($setting['agent_report_group'] ?? '');
    if ($oldGroup !== $chatId) {
        $setting['agent_report_topics'] = [];
    }
    $setting['agent_report_group'] = $chatId;
    $topicNames = [
        'users' => '👥 کاربران جدید',
        'sales' => '🛒 فروش و سرویس‌ها',
        'payments' => '💳 پرداخت‌ها',
        'tests' => '🧪 سرویس‌های تست',
        'errors' => '⚠️ خطاها و مشکلات',
    ];
    $topicErrors = [];
    foreach ($topicNames as $topicKey => $topicName) {
        if (!empty($setting['agent_report_topics'][$topicKey])) {
            continue;
        }
        $created = telegram('createForumTopic', ['chat_id' => $chatId, 'name' => $topicName]);
        if (empty($created['ok'])) {
            $topicErrors[] = $topicName . ': ' . (string) ($created['description'] ?? 'خطای نامشخص');
            continue;
        }
        $setting['agent_report_topics'][$topicKey] = (int) ($created['result']['message_thread_id'] ?? 0);
    }
    $saveAgentBotSetting($setting);
    step("home", $from_id);
    if ($topicErrors) {
        sendmessage($from_id, "⚠️ گروه ذخیره شد اما ساخت بعضی تاپیک‌ها کامل نشد. مجوز Manage Topics را بررسی کن و دوباره همین گروه را ثبت کن:\n\n" . htmlspecialchars(implode("\n", $topicErrors), ENT_QUOTES, 'UTF-8'), $keyboardadmin, 'HTML');
        return;
    }
    $topicSummary = [];
    foreach ($topicNames as $key => $name) {
        $topicSummary[] = $name . " — <code>" . (int) ($setting['agent_report_topics'][$key] ?? 0) . "</code>";
    }
    sendmessage($from_id, "✅ گروه گزارشات اختصاصی فعال شد. پنج تاپیک ساخته/بررسی شد:\n\n" . implode("\n", $topicSummary), $keyboardadmin, 'HTML');
    return;
} elseif ($text === "🎨 رنگ‌بندی دکمه‌ها") {
    $catalog = is_array($setting['agent_button_catalog'] ?? null) ? $setting['agent_button_catalog'] : [];
    if (!$catalog) {
        sendmessage($from_id, "هنوز دکمه‌ای ثبت نشده. چند بخش از ربات را باز کن تا دکمه‌ها شناسایی شوند، بعد دوباره این قسمت را بزن.", $keyboardadmin, 'HTML');
        return;
    }
    $buttons = ['inline_keyboard' => []];
    foreach (array_slice($catalog, 0, 25, true) as $id => $item) {
        $kind = ($item['keyboard'] ?? '') === 'reply' ? '⌨️' : '🔘';
        $label = mb_substr((string) ($item['text'] ?? 'دکمه'), 0, 42);
        $buttons['inline_keyboard'][] = [[
            'text' => $kind . ' ' . $label,
            'callback_data' => 'agentbtn_' . $id
        ]];
    }
    sendmessage($from_id, "🎨 <b>انتخاب دکمه برای رنگ‌بندی</b>\n\n⌨️ کیبورد معمولی | 🔘 دکمه زیر پیام\nرنگ هر دکمه جداگانه ذخیره می‌شود.", json_encode($buttons, JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^agentbtn_([a-f0-9]{32})$/', (string) $datain, $buttonMatch)) {
    $buttonId = $buttonMatch[1];
    $catalog = is_array($setting['agent_button_catalog'] ?? null) ? $setting['agent_button_catalog'] : [];
    if (!isset($catalog[$buttonId])) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دکمه پیدا نشد؛ فهرست را تازه کن.', 'show_alert' => true]);
        return;
    }
    $currentStyle = $setting['agent_button_styles'][$buttonId] ?? 'primary';
    $stylesKeyboard = ['inline_keyboard' => [
        [
            ['text' => '⚪ پیش‌فرض', 'callback_data' => 'agentstyle_' . $buttonId . '_default'],
            ['text' => '🔵 آبی', 'callback_data' => 'agentstyle_' . $buttonId . '_primary']
        ],
        [
            ['text' => '🟢 سبز', 'callback_data' => 'agentstyle_' . $buttonId . '_success'],
            ['text' => '🔴 قرمز', 'callback_data' => 'agentstyle_' . $buttonId . '_danger']
        ]
    ]];
    $label = htmlspecialchars((string) ($catalog[$buttonId]['text'] ?? ''), ENT_QUOTES, 'UTF-8');
    Editmessagetext($from_id, $message_id, "🎨 رنگ دکمه: <b>{$label}</b>\nرنگ فعلی: <code>" . htmlspecialchars((string) $currentStyle, ENT_QUOTES, 'UTF-8') . "</code>", json_encode($stylesKeyboard, JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^agentstyle_([a-f0-9]{32})_(default|primary|success|danger)$/', (string) $datain, $styleMatch)) {
    $buttonId = $styleMatch[1];
    $style = $styleMatch[2];
    $catalog = is_array($setting['agent_button_catalog'] ?? null) ? $setting['agent_button_catalog'] : [];
    if (!isset($catalog[$buttonId])) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دکمه پیدا نشد.', 'show_alert' => true]);
        return;
    }
    if (!is_array($setting['agent_button_styles'] ?? null)) {
        $setting['agent_button_styles'] = [];
    }
    if ($style === 'default') {
        $setting['agent_button_styles'][$buttonId] = 'default';
    } else {
        $setting['agent_button_styles'][$buttonId] = $style;
    }
    $saveAgentBotSetting($setting);
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'رنگ دکمه ذخیره شد.']);
    Editmessagetext($from_id, $message_id, "✅ رنگ دکمه ذخیره شد. برای دیدن نتیجه، آن بخش از ربات را دوباره باز کن.", null, 'HTML');
    return;
} elseif ($text === "➕ ویرایش هر متن") {
    sendmessage($from_id, "✏️ عبارت فعلی یا بخشی از هر پیامی که ربات می‌فرستد را دقیقاً ارسال کن. این عبارت در متن پیام‌ها و کپشن‌ها جایگزین خواهد شد.", $backadmin, 'HTML');
    step("yazid_generic_text_find", $from_id);
    return;
} elseif (($user['step'] ?? '') === "yazid_generic_text_find") {
    $findText = trim((string) $text);
    if ($findText === '' || mb_strlen($findText) > 500) {
        sendmessage($from_id, "❌ عبارت جستجو باید بین ۱ تا ۵۰۰ کاراکتر باشد.", $backadmin, 'HTML');
        return;
    }
    update("user", "Processing_value", $findText, "id", $from_id);
    step("yazid_generic_text_replace", $from_id);
    sendmessage($from_id, "📝 حالا متن جایگزین را بفرست. برای حذف عبارت، فقط یک خط تیره بفرست.", $backadmin, 'HTML');
    return;
} elseif (($user['step'] ?? '') === "yazid_generic_text_replace") {
    $findText = (string) ($user['Processing_value'] ?? '');
    if ($findText === '') {
        step("home", $from_id);
        sendmessage($from_id, "❌ عبارت اصلی پیدا نشد؛ دوباره شروع کن.", $keyboardadmin, 'HTML');
        return;
    }
    $replaceText = $text === '-' ? '' : (string) $text;
    if (mb_strlen($replaceText) > 3500) {
        sendmessage($from_id, "❌ متن جایگزین خیلی طولانی است.", $backadmin, 'HTML');
        return;
    }
    if (!is_array($text_bot_var['message_overrides'] ?? null)) {
        $text_bot_var['message_overrides'] = [];
    }
    $text_bot_var['message_overrides'][hash('sha256', $findText)] = ['find' => $findText, 'replace' => $replaceText];
    $saved = file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
    update("user", "Processing_value", "0", "id", $from_id);
    step("home", $from_id);
    sendmessage($from_id, $saved === false ? "❌ ذخیره متن انجام نشد." : "✅ ویرایش عمومی ذخیره شد و روی پیام‌ها و کپشن‌های بعدی اعمال می‌شود.", $keyboard_change_price, 'HTML');
    return;
} elseif ($text === "📋 متن‌های سفارشی") {
    $overrides = is_array($text_bot_var['message_overrides'] ?? null) ? $text_bot_var['message_overrides'] : [];
    if (!$overrides) {
        sendmessage($from_id, "هنوز ویرایش عمومی ثبت نشده است.", $keyboard_change_price, 'HTML');
        return;
    }
    $rows = ['inline_keyboard' => []];
    $summary = "📋 <b>ویرایش‌های عمومی ذخیره‌شده</b>\nبرای حذف هر مورد، دکمه روبه‌رویش را بزن.\n\n";
    $count = 0;
    foreach ($overrides as $id => $entry) {
        if (!is_array($entry)) continue;
        $count++;
        $findPreview = htmlspecialchars(mb_substr((string) ($entry['find'] ?? ''), 0, 55), ENT_QUOTES, 'UTF-8');
        $replacePreview = htmlspecialchars(mb_substr((string) ($entry['replace'] ?? ''), 0, 55), ENT_QUOTES, 'UTF-8');
        $summary .= "<b>{$count}.</b> {$findPreview} ← {$replacePreview}\n";
        $rows['inline_keyboard'][] = [[
            'text' => '🗑 حذف ' . $count,
            'callback_data' => 'delmsg_' . substr((string) $id, 0, 32)
        ]];
        if ($count >= 20) break;
    }
    sendmessage($from_id, $summary, json_encode($rows, JSON_UNESCAPED_UNICODE), 'HTML');
    return;
} elseif (preg_match('/^delmsg_([a-f0-9]{32})$/', (string) $datain, $deleteMatch)) {
    $shortId = $deleteMatch[1];
    foreach (($text_bot_var['message_overrides'] ?? []) as $id => $entry) {
        if (substr((string) $id, 0, 32) === $shortId) {
            unset($text_bot_var['message_overrides'][$id]);
            break;
        }
    }
    $saved = file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => $saved === false ? 'ذخیره حذف انجام نشد' : 'ویرایش حذف شد']);
    Editmessagetext($from_id, $message_id, "فهرست ویرایش‌های عمومی به‌روزرسانی شد.", null, 'HTML');
    return;
}

$agentBotEditableTextOptions = [
    "متن خوش‌آمدگویی" => ["welcome", "messages", "👋 متن خوش‌آمدگویی", "متغیر قابل استفاده: {first_name}"],
    "متن بازگشت به خانه" => ["back_home", "messages", "🏠 متن بازگشت به خانه", ""],
    "متن سرویس‌های من" => ["no_services", "messages", "📭 متن سرویس‌های من", ""],
    "متن راهنمای پشتیبانی" => ["support_prompt", "messages", "🎧 متن راهنمای پشتیبانی", ""],
    "متن تست غیرفعال" => ["test_disabled", "messages", "🧪 متن تست غیرفعال", ""],
    "متن پایان سهمیه تست" => ["test_limit", "messages", "⏳ متن پایان سهمیه تست", ""],
];
// اول وضعیت ویرایش بررسی می‌شود تا متن ارسالی کاربر با عنوان یکی از دکمه‌ها اشتباه نشود.
if (($user['step'] ?? '') === "edit_agent_bot_text") {
    $textPath = explode(".", (string) ($user['Processing_value'] ?? ''), 2);
    if (count($textPath) !== 2 || $textPath[0] !== 'messages'
        || !in_array($textPath[1], ['welcome', 'back_home', 'no_services', 'support_prompt', 'test_disabled', 'test_limit'], true)) {
        update("user", "Processing_value", "0", "id", $from_id);
        step("home", $from_id);
        sendmessage($from_id, "❌ مسیر متن نامعتبر است. دوباره از منوی تنظیم متون انتخاب کن.", $keyboard_change_price, 'HTML');
        return;
    }
    $text_bot_var['messages'] = is_array($text_bot_var['messages'] ?? null) ? $text_bot_var['messages'] : [];
    $text_bot_var['messages'][$textPath[1]] = (string) $text;
    $setting['agent_bot_messages'] = is_array($setting['agent_bot_messages'] ?? null) ? $setting['agent_bot_messages'] : [];
    $setting['agent_bot_messages'][$textPath[1]] = (string) $text;
    if (!$saveAgentBotSetting($setting)) {
        sendmessage($from_id, "❌ ذخیره متن در تنظیمات ربات انجام نشد. دوباره متن را ارسال کن.", $backadmin, 'HTML');
        return;
    }
    update("user", "Processing_value", "0", "id", $from_id);
    step("home", $from_id);
    sendmessage($from_id, "✅ متن با موفقیت ذخیره شد.", $keyboard_change_price, 'HTML');
    return;
} elseif (isset($agentBotEditableTextOptions[$text])) {
    [$textKey, $textGroup, $label, $hint] = $agentBotEditableTextOptions[$text];
    $text_bot_var[$textGroup] = is_array($text_bot_var[$textGroup] ?? null) ? $text_bot_var[$textGroup] : [];
    $currentText = (string) ($text_bot_var[$textGroup][$textKey] ?? '');
    $prompt = "✏️ <b>{$label}</b>\n\n";
    if ($hint !== '') {
        $prompt .= "📌 {$hint}\n\n";
    }
    $prompt .= "متن فعلی:\n" . htmlspecialchars($currentText !== '' ? $currentText : "—", ENT_QUOTES, 'UTF-8');
    update("user", "Processing_value", $textGroup . "." . $textKey, "id", $from_id);
    step("edit_agent_bot_text", $from_id);
    sendmessage($from_id, $prompt, $backadmin, 'HTML');
    return;
}

if (in_array($text, $textadmin) || $datain == "admin") {
    $text_admin = "Version Bot : $version
Panel Admin";
    sendmessage($from_id, $text_admin, $keyboardadmin, 'HTML');
    step("home", $from_id);
    return;
}
if ($text == "بازگشت به منوی ادمین") {
    sendmessage($from_id, "به منوی ادمین بازگشتید", $keyboardadmin, 'HTML');
    step("home", $from_id);
    return;
}
if ($text == "📞 تنظیم نام کاربری پشتیبانی") {
    sendmessage($from_id, "📌 نام کاربری جدید خود را بدون @ ارسال کنید", $backadmin, 'HTML');
    step("getusernamesupport", $from_id);
} elseif ($user['step'] == "getusernamesupport") {
    sendmessage($from_id, "✅ نام کاربری پشتیبانی برای شما با موفقیت تنظیم گردید.", $keyboardadmin, 'HTML');
    step("home", $from_id);
    $setting['support_username'] = $text;
    update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
} elseif ($text == "🔋 قیمت حجم") {
    sendmessage($from_id, "📌 قیمت هر گیگ حجم را ارسال نمایید. 
قیمت پایه حجم. : {$setting['minpricevolume']} تومان
قیمت فعلی حجم. : {$setting['pricevolume']} تومان", $backadmin, 'HTML');
    step("getpricvolumeadmin", $from_id);
} elseif ($user['step'] == "getpricvolumeadmin") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['common']['invalidInput'], $backadmin, 'HTML');
        return;
    }
    if (intval($text) < intval($setting['minpricevolume'])) {
        sendmessage($from_id, "❌ قیمت حجم باید بزرگ تر از قیمت پایه حجم باشد.", $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, "✅ قیمت حجم با موفقیت تنظیم گردید.", $keyboardprice, 'HTML');
    step("home", $from_id);
    $setting['pricevolume'] = $text;
    update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
} elseif ($text == "⌛️ قیمت زمان") {
    sendmessage($from_id, "
📌 قیمت هر روز زمان را ارسال نمایید.
 قیمت پایه زمان. : {$setting['minpricetime']} تومان
قیمت فعلی شما : {$setting['pricetime']} تومان", $backadmin, 'HTML');
    step("getpricvtimeadmin", $from_id);
} elseif ($user['step'] == "getpricvtimeadmin") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['common']['invalidInput'], $backadmin, 'HTML');
        return;
    }
    if (intval($text) < intval($setting['minpricetime'])) {
        sendmessage($from_id, "❌ قیمت زمان باید بزرگ تر از قیمت پایه زمان باشد.", $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, "✅ قیمت زمان با موفقیت تنظیم گردید.", $keyboardprice, 'HTML');
    step("home", $from_id);
    $setting['pricetime'] = $text;
    update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
} elseif (preg_match('/Confirm_pay_(\w+)/', $datain, $dataget)) {
    $order_id = $dataget[1];
    $Confirm_pay = json_encode([
        'inline_keyboard' => [
            [],
            [
                ['text' => "✅ تایید شده", 'callback_data' => "confirmpaid"],
            ]
        ]
    ]);
    $stmt = $pdo->prepare("SELECT * FROM payment_report WHERE id_order = ? AND bottype = ?");
    $stmt->execute([$order_id, $ApiToken]);
    $Payment_report = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($Payment_report == false) {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => "تراکنش حذف شده است",
            'show_alert' => true,
            'cache_time' => 5,
        ));
        return;
    }
    $format_price_cart = number_format($Payment_report['price']);
    $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
    if ($Payment_report['payment_Status'] == "paid" || $Payment_report['payment_Status'] == "reject") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['Admin']['Payment']['reviewedPayment'],
            'show_alert' => true,
            'cache_time' => 5,
        ));
        $textconfrom = "✅. پرداخت توسط ادمین دیگری تایید شده
👤 شناسه کاربر: <code>{$Balance_id['id']}</code>
🛒 کد پیگیری پرداخت: {$Payment_report['id_order']}
⚜️ نام کاربری: @{$Balance_id['username']}
    💸 مبلغ پرداختی: $format_price_cart تومان
";
        Editmessagetext($from_id, $message_id, $textconfrom, $Confirm_pay);
        return;
    }
    DirectPaymentbot($order_id);
    $manualCashbackKey = [
        'cart to cart' => 'chashbackcart',
        'Currency Rial 3' => 'chashbackiranpay3',
    ][$Payment_report['Payment_Method']] ?? '';
    if ($manualCashbackKey !== '') {
        $manualCashbackPercent = max(0, (int) config_get('pay', $manualCashbackKey, 0));
        $manualCashbackAmount = (int) floor(((int) $Payment_report['price']) * $manualCashbackPercent / 100);
        if ($manualCashbackAmount > 0) {
            addBalance($Balance_id['id'], $manualCashbackAmount);
            sendmessage($Balance_id['id'], '🎁 کش‌بک پرداخت: ' . number_format($manualCashbackAmount) . ' تومان', null, 'HTML');
        }
    }
    $Payment_report['price'] = number_format($Payment_report['price']);
    $text_report = "📣 نماینده رسیبد پرداخت کارت به کارت را تایید کرد.
        
اطلاعات :
👤آیدی عددی  ادمین تایید کننده : $from_id
💰 مبلغ پرداخت : {$Payment_report['price']}
👤 ایدی عددی کاربر : <code>{$Payment_report['id_user']}</code>
👤 نام کاربری کاربر : @{$Balance_id['username']} 
        کد پیگیری پرداحت : $order_id";
    yazidSendAgentReport('payments', $text_report);
    if (strlen($settingmain['Channel_Report']) > 0) {
        telegram('sendmessage', [
            'chat_id' => $settingmain['Channel_Report'],
            'message_thread_id' => $paymentreports,
            'text' => $text_report,
            'parse_mode' => "HTML"
        ]);
    }
    update("payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
    update("user", "Processing_value_one", "none", "id", $Balance_id['id']);
    update("user", "Processing_value_tow", "none", "id", $Balance_id['id']);
    update("user", "Processing_value_four", "none", "id", $Balance_id['id']);
} elseif (preg_match('/reject_pay_(\w+)/', $datain, $datagetr)) {
    $id_order = $datagetr[1];
    $stmt = $pdo->prepare("SELECT * FROM payment_report WHERE id_order = ? AND bottype = ?");
    $stmt->execute([$id_order, $ApiToken]);
    $Payment_report = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($Payment_report == false) {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => "تراکنش حذف شده است",
            'show_alert' => true,
            'cache_time' => 5,
        ));
        return;
    }
    update("user", "Processing_value", $Payment_report['id_user'], "id", $from_id);
    update("user", "Processing_value_one", $id_order, "id", $from_id);
    if ($Payment_report['payment_Status'] == "reject" || $Payment_report['payment_Status'] == "paid") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['Admin']['Payment']['reviewedPayment'],
            'show_alert' => true,
            'cache_time' => 5,
        ));
        return;
    }
    update("payment_report", "payment_Status", "reject", "id_order", $id_order);

    sendmessage($from_id, $textbotlang['Admin']['Payment']['reasonRejecting'], $backadmin, 'HTML');
    step('reject-dec', $from_id);
    Editmessagetext($from_id, $message_id, $text_inline, null);
} elseif ($user['step'] == "reject-dec") {
    $Payment_report = select("payment_report", "*", "id_order", $user['Processing_value_one'], "select");
    update("payment_report", "dec_not_confirmed", $text, "id_order", $user['Processing_value_one']);
    $text_reject = "❌ کاربر گرامی پرداخت شما به دلیل زیر رد گردید.
✍️ $text
🛒 کد پیگیری پرداخت: {$user['Processing_value_one']}
                ";
    sendmessage($from_id, $textbotlang['Admin']['Payment']['rejected'], $keyboardadmin, 'HTML');
    sendmessage($user['Processing_value'], $text_reject, null, 'HTML');
    step('home', $from_id);
    $text_report = "❌ یک ادمین رسید پرداخت کارت به کارت را رد کرد.
        
اطلاعات :
👤آیدی عددی  ادمین تایید کننده : $from_id
نام کاربری ادمین تایید کننده : @$username
💰 مبلغ پرداخت : {$Payment_report['price']}
دلیل رد کردن : $text
👤 ایدی عددی کاربر: {$Payment_report['id_user']}";
    yazidSendAgentReport('payments', $text_report);
    if (strlen($settingmain['Channel_Report']) > 0) {
        telegram('sendmessage', [
            'chat_id' => $settingmain['Channel_Report'],
            'message_thread_id' => $paymentreports,
            'text' => $text_report,
            'parse_mode' => "HTML"
        ]);
    }
} elseif ($text == "👨‍🔧  مدیریت ادمین ها") {
    // Keep the persistent admin reply keyboard intact. The admin-list
    // callbacks must use a separate inline markup variable.
    $adminListKeyboard = ['inline_keyboard' => []];
    foreach ($admin_ids as $admin) {
        $adminListKeyboard['inline_keyboard'][] = [
            ['text' => "❌", 'callback_data' => "removeadmin_" . $admin],
            ['text' => $admin, 'callback_data' => "adminlist"],
        ];
    }
    $adminListKeyboard['inline_keyboard'][] = [
        ['text' => "👨‍💻 اضافه کردن ادمین", 'callback_data' => "addnewadmin"],
    ];
    $adminListKeyboard = json_encode($adminListKeyboard, JSON_UNESCAPED_UNICODE);
    sendmessage($from_id, "📌 در بخش زیر می توانید لیست ادمین ها را مشاهده کنید همچنین با زدن دکمه ضربدر می توانید یک ادمین را حذف کنید", $adminListKeyboard, 'HTML');
} elseif ($datain == "addnewadmin") {
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['getId'], $backadmin, 'HTML');
    step('addadmin', $from_id);
} elseif ($user['step'] == "addadmin") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['common']['invalidInput'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['addAdminSet'], $keyboardadmin, 'HTML');
    sendmessage($user['Processing_value'], $textbotlang['Admin']['manageadmin']['adminAddedSendUser'], null, 'HTML');
    step('home', $from_id);
    $admin_ids[] = $text;
    update("botsaz", "admin_ids", json_encode($admin_ids), "bot_token", $ApiToken);
} elseif (preg_match('/removeadmin_(\w+)/', $datain, $dataget)) {
    $idadmin = $dataget[1];
    $count = 0;
    foreach ($admin_ids as $admin) {
        if ($admin == $idadmin) {
            unset($admin_ids[$count]);
            break;
        }
        $count += 1;
    }
    unset($admin_ids[$idadmin]);
    $admin_ids = array_values($admin_ids);
    update("botsaz", "admin_ids", json_encode($admin_ids), "bot_token", $ApiToken);
    sendmessage($from_id, "✅ ادمین با موفقیت حذف گردید", null, 'HTML');
} elseif ($text == "🔍 جستجو کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['manageUser']['getIdUserUnblock'], $backadmin, 'HTML');
    step('show_info', $from_id);
} elseif ($user['step'] == "show_info" || strpos($text, "/user ") !== false) {
    if (explode(" ", $text)[0] == "/user") {
        $id_user = explode(" ", $text)[1];
    } else {
        $id_user = $text;
    }
    if (!in_array($id_user, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['notUser'], null, 'HTML');
        return;
    }
    $date = date("Y-m-d");
    $__q20 = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND id_user = ? AND bottype = ?");
    $__q20->bindValue(1, $id_user, PDO::PARAM_STR);
    $__q20->bindValue(2, $ApiToken, PDO::PARAM_STR);
    $__q20->execute();
    $dayListSell = $__q20->fetch(PDO::FETCH_ASSOC);
    $__q21 = $pdo->prepare("SELECT SUM(price) FROM payment_report WHERE payment_Status = 'paid' AND id_user = ? AND Payment_Method != 'low balance by admin' AND bottype = ?");
    $__q21->bindValue(1, $id_user, PDO::PARAM_STR);
    $__q21->bindValue(2, $ApiToken, PDO::PARAM_STR);
    $__q21->execute();
    $balanceall = $__q21->fetch(PDO::FETCH_ASSOC);
    $__q22 = $pdo->prepare("SELECT SUM(price_product) FROM invoice WHERE (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND id_user = ? AND bottype = ?");
    $__q22->bindValue(1, $id_user, PDO::PARAM_STR);
    $__q22->bindValue(2, $ApiToken, PDO::PARAM_STR);
    $__q22->execute();
    $subbuyuser = $__q22->fetch(PDO::FETCH_ASSOC);
    $__q23 = $pdo->prepare("SELECT count(*) FROM invoice WHERE (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND id_user = ? AND bottype = ?");
    $__q23->bindValue(1, $id_user, PDO::PARAM_STR);
    $__q23->bindValue(2, $ApiToken, PDO::PARAM_STR);
    $__q23->execute();
    $invoicecount = $__q23->fetch(PDO::FETCH_ASSOC)['count(*)'];
    if ($invoicecount == 0) {
        $sumvolume['SUM(Volume)'] = 0;
    } else {
        $__q24 = $pdo->prepare("SELECT SUM(Volume) FROM invoice WHERE (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND id_user = ? AND name_product != 'سرویس تست'");
        $__q24->bindValue(1, $id_user, PDO::PARAM_STR);
        $__q24->execute();
        $sumvolume = $__q24->fetch(PDO::FETCH_ASSOC);
    }
    $user = select("user", "*", "id", $id_user, "select");
    $roll_Status = [
        '1' => $textbotlang['Admin']['manageUser']['acceptedPhone'],
        '0' => $textbotlang['Admin']['manageUser']['failedPhone'],
    ][$user['roll_Status']];
    if ($subbuyuser['SUM(price_product)'] == null)
        $subbuyuser['SUM(price_product)'] = 0;
    $user['Balance'] = number_format($user['Balance']);
    if ($user['register'] != "none") {
        if ($user['register'] == null)
            return;
        $userjoin = jdate('Y/m/d H:i:s', $user['register']);
    } else {
        $userjoin = "نامشخص";
    }
    if ($user['last_message_time'] == null) {
        $lastmessage = "";
    } else {
        $lastmessage = jdate('Y/m/d H:i:s', $user['last_message_time']);
    }
    $datefirst = time() - 86400;
    $desired_date_time_start = time() - 3600;
    $month_date_time_start = time() - 2592000;
    $sql = "SELECT * FROM invoice WHERE time_sell > :requestedDate AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND name_product != 'سرویس تست' AND id_user = :id_user AND bottype = '$ApiToken'";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_user', $id_user);
    $stmt->bindParam(':requestedDate', $desired_date_time_start);
    $stmt->execute();
    $listhours = $stmt->rowCount();
    $sql = "SELECT SUM(price_product) FROM invoice WHERE time_sell > :requestedDate AND (Status = 'active' OR Status = 'end_of_time'  OR Status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND name_product != 'سرویس تست' AND id_user = :id_user AND bottype = '$ApiToken'";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_user', $id_user);
    $stmt->bindParam(':requestedDate', $desired_date_time_start);
    $stmt->execute();
    $suminvoicehours = $stmt->fetchColumn();
    if ($suminvoicehours == null) {
        $suminvoicehours = "0";
    }
    $sql = "SELECT * FROM invoice WHERE time_sell > :requestedDate AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND name_product != 'سرویس تست' AND id_user = :id_user AND bottype = '$ApiToken'";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_user', $id_user);
    $stmt->bindParam(':requestedDate', $month_date_time_start);
    $stmt->execute();
    $listmonth = $stmt->rowCount();
    $sql = "SELECT SUM(price_product) FROM invoice WHERE time_sell > :requestedDate AND (Status = 'active' OR Status = 'end_of_time'  OR Status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'send_on_hold') AND name_product != 'سرویس تست' AND id_user = :id_user AND bottype = '$ApiToken'";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id_user', $id_user);
    $stmt->bindParam(':requestedDate', $month_date_time_start);
    $stmt->execute();
    $suminvoicemonth = $stmt->fetchColumn();
    $keyboardmanage = json_encode([
        'inline_keyboard' => [
            [
                ['text' => "افزایش موجودی", 'callback_data' => 'addbalanceuser_' . $text],
                ['text' => "کم کردن موجودی", 'callback_data' => 'lowbalanceuser_' . $text],
            ],
        ]
    ]);
    $userbalance = number_format(json_decode(file_get_contents("data/$id_user/$id_user.json"), true)['Balance']);
    if ($suminvoicemonth == null) {
        $suminvoicemonth = "0";
    }
    $textinfouser = "👀 اطلاعات کاربر:

🔗 اطلاعات کاربری کاربر

⭕️ وضعیت کاربر : {$user['User_Status']}
⭕️ نام کاربری کاربر : @{$user['username']}
⭕️ آیدی عددی کاربر :  <a href = \"tg://user?id=$id_user\">$id_user</a>
⭕️ زمان عضویت کاربر : $userjoin
⭕️ آخرین زمان  استفاده کاربر از ربات : $lastmessage
⭕️ محدودیت اکانت تست :  {$user['limit_usertest']} 
⭕️  مجموع حجم خریداری شده فعال ( برای آمار دقیق حجم باید کرون روشن باشد): {$sumvolume['SUM(Volume)']}

💎 گزارشات مالی

🔰 موجودی کاربر : $userbalance
🔰 تعداد خرید کل کاربر : {$dayListSell['COUNT(*)']}
🔰️ مبلغ کل پرداختی  :  {$balanceall['SUM(price)']}
🔰 جمع کل خرید : {$subbuyuser['SUM(price_product)']}
🔰 تعداد فروش یک ساعت گذشته : $listhours عدد
🔰 مجموع فروش یک ساعت گذشته : $suminvoicehours تومان
🔰 تعداد فروش یک ماه گذشته : $listmonth عدد
🔰 مجموع فروش یک ماه گذشته : $suminvoicemonth تومان
";
    sendmessage($from_id, $textinfouser, $keyboardmanage, 'HTML');
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboardadmin, 'HTML');
    step('home', $from_id);
} elseif (preg_match('/addbalanceuser_(\w+)/', $datain, $dataget)) {
    $iduser = $dataget[1];
    update("user", "Processing_value", $iduser, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['manageUser']['addBalanceUserDesc'], $backadmin, 'html');
    step('addbalanceusercurrent', $from_id);
} elseif ($user['step'] == "addbalanceusercurrent") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['invalidPrice'], $backadmin, 'HTML');
        return;
    }
    if ($text > 100000000) {
        sendmessage($from_id, "❌ حداکثر مبلغ 100 میلیون تومان می باشد", $backadmin, 'HTML');
        return;
    }
    $dateacc = date('Y/m/d H:i:s');
    $randomString = bin2hex(random_bytes(5));
    $stmt = $pdo->prepare("INSERT INTO payment_report (id_user,id_order,time,price,payment_Status,Payment_Method,id_invoice,bottype) VALUES (?,?,?,?,?,?,?,?)");
    $payment_Status = "paid";
    $Payment_Method = "add balance by admin";
    $invoice = null;
    $stmt->execute([$user['Processing_value'], $randomString, $dateacc, $text, $payment_Status, $Payment_Method, $invoice, $ApiToken]);
    sendmessage($from_id, $textbotlang['Admin']['manageUser']['addBalanced'], $keyboardadmin, 'html');
    $userbalance = json_decode(file_get_contents("data/{$user['Processing_value']}/{$user['Processing_value']}.json"), true);
    $Balance_add_user = $userbalance['Balance'] + $text;
    $userbalance['Balance'] = $Balance_add_user;
    file_put_contents("data/{$user['Processing_value']}/{$user['Processing_value']}.json", json_encode($userbalance));
    $heibalanceuser = number_format($text, 0);
    $textadd = "💎 کاربر عزیز مبلغ $heibalanceuser تومان به موجودی کیف پول تان اضافه گردید.";
    sendmessage($user['Processing_value'], $textadd, null, 'HTML');
    step('home', $from_id);
} elseif (preg_match('/lowbalanceuser_(\w+)/', $datain, $dataget)) {
    $iduser = $dataget[1];
    update("user", "Processing_value", $iduser, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['manageUser']['lowBalanceUserDesc'], $backadmin, 'html');
    step('addbalanceuser', $from_id);
} elseif ($user['step'] == "addbalanceuser") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['invalidPrice'], $backadmin, 'HTML');
        return;
    }
    if ($text > 100000000) {
        sendmessage($from_id, "❌ حداکثر مبلغ 100 میلیون تومان می باشد", $backadmin, 'HTML');
        return;
    }
    $dateacc = date('Y/m/d H:i:s');
    $randomString = bin2hex(random_bytes(5));
    $stmt = $pdo->prepare("INSERT INTO payment_report (id_user,id_order,time,price,payment_Status,Payment_Method,id_invoice,bottype) VALUES (?,?,?,?,?,?,?,?)");
    $payment_Status = "paid";
    $Payment_Method = "low balance by admin";
    $invoice = null;
    $stmt->execute([$user['Processing_value'], $randomString, $dateacc, $text, $payment_Status, $Payment_Method, $invoice, $ApiToken]);
    sendmessage($from_id, $textbotlang['Admin']['manageUser']['lowBalanced'], $keyboardadmin, 'html');
    $userbalance = json_decode(file_get_contents("data/{$user['Processing_value']}/{$user['Processing_value']}.json"), true);
    $Balance_add_user = intval($userbalance['Balance']) - intval($text);
    $userbalance['Balance'] = $Balance_add_user;
    file_put_contents("data/{$user['Processing_value']}/{$user['Processing_value']}.json", json_encode($userbalance));
    $lowbalanceuser = number_format($text, 0);
    $textkam = "❌ کاربر عزیز مبلغ $lowbalanceuser تومان از  موجودی کیف پول تان کسر گردید.";
    sendmessage($user['Processing_value'], $textkam, null, 'HTML');
    step('home', $from_id);
    $statistics = select("user", "*", "bottype", $ApiToken, "count");
    $Balance_user_afters = number_format(select("user", "*", "id", $user['Processing_value'], "select")['Balance']);
} elseif ($text == "📊 آمار ربات") {
    $salesStatuses = "('active','end_of_time','end_of_volume','sendedwarn','send_on_hold')";
    $countBy = static function (PDO $pdo, string $sql, array $params = []) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    };
    $userCount = (int) $countBy($pdo, "SELECT COUNT(*) FROM user WHERE bottype = ?", [$ApiToken]);
    $testServiceName = $textbotlang['common']['labels']['testServiceName'];
    $testUsers = (int) $countBy($pdo, "SELECT COUNT(DISTINCT id_user) FROM invoice WHERE name_product = ? AND bottype = ?", [$testServiceName, $ApiToken]);
    $testCount = (int) $countBy($pdo, "SELECT COUNT(*) FROM invoice WHERE name_product = ? AND bottype = ?", [$testServiceName, $ApiToken]);
    $activeServices = (int) $countBy($pdo, "SELECT COUNT(*) FROM invoice WHERE status IN $salesStatuses AND name_product != ? AND bottype = ?", [$testServiceName, $ApiToken]);
    $totalSales = (float) $countBy($pdo, "SELECT COALESCE(SUM(price_product),0) FROM invoice WHERE status IN $salesStatuses AND name_product != ? AND bottype = ?", [$testServiceName, $ApiToken]);
    // invoice.time_sell is stored as a Unix timestamp string by the sales flow.
    $todayStart = strtotime('today');
    $weekStart = strtotime('-7 days');
    $monthStart = strtotime('-30 days');
    $periodStats = [];
    foreach (['امروز' => $todayStart, '۷ روز اخیر' => $weekStart, '۳۰ روز اخیر' => $monthStart] as $label => $fromDate) {
        $periodStats[$label] = [
            'count' => (int) $countBy($pdo, "SELECT COUNT(*) FROM invoice WHERE status IN $salesStatuses AND name_product != ? AND bottype = ? AND CAST(time_sell AS UNSIGNED) >= ?", [$testServiceName, $ApiToken, $fromDate]),
            'sum' => (float) $countBy($pdo, "SELECT COALESCE(SUM(price_product),0) FROM invoice WHERE status IN $salesStatuses AND name_product != ? AND bottype = ? AND CAST(time_sell AS UNSIGNED) >= ?", [$testServiceName, $ApiToken, $fromDate]),
        ];
    }
    $paidCount = (int) $countBy($pdo, "SELECT COUNT(*) FROM payment_report WHERE payment_Status = 'paid' AND bottype = ?", [$ApiToken]);
    $paidSum = (float) $countBy($pdo, "SELECT COALESCE(SUM(price),0) FROM payment_report WHERE payment_Status = 'paid' AND bottype = ?", [$ApiToken]);
    $newUsersToday = (int) $countBy($pdo, "SELECT COUNT(*) FROM user WHERE bottype = ? AND register >= ?", [$ApiToken, strtotime('today')]);

    $statisticsall = "📊 <b>داشبورد مدیریتی ربات نمایندگی</b>

👥 کل کاربران: <code>" . number_format($userCount) . "</code>
🆕 کاربران جدید امروز: <code>" . number_format($newUsersToday) . "</code>
🧪 کاربران دریافت‌کننده تست: <code>" . number_format($testUsers) . "</code>
🧪 تعداد تست‌های صادرشده: <code>" . number_format($testCount) . "</code>
🟢 سرویس‌های فعال/قابل‌نمایش: <code>" . number_format($activeServices) . "</code>

💰 <b>گزارش فروش</b>
📅 امروز: <code>" . number_format($periodStats['امروز']['count']) . "</code> فروش | <code>" . number_format($periodStats['امروز']['sum']) . "</code> تومان
📆 ۷ روز اخیر: <code>" . number_format($periodStats['۷ روز اخیر']['count']) . "</code> فروش | <code>" . number_format($periodStats['۷ روز اخیر']['sum']) . "</code> تومان
🗓 ۳۰ روز اخیر: <code>" . number_format($periodStats['۳۰ روز اخیر']['count']) . "</code> فروش | <code>" . number_format($periodStats['۳۰ روز اخیر']['sum']) . "</code> تومان

📈 کل فروش ثبت‌شده: <code>" . number_format($totalSales) . "</code> تومان
💳 پرداخت‌های موفق: <code>" . number_format($paidCount) . "</code> مورد | <code>" . number_format($paidSum) . "</code> تومان";
    sendmessage($from_id, $statisticsall, null, 'HTML');
} elseif ($text == "💰 تنظیم قیمت محصول") {
    if (!is_file('product.json')) {
        file_put_contents('product.json', "{}");
    }
    $product = [];
    $getdataproduct = $pdo->prepare("SELECT * FROM product WHERE agent = ? ORDER BY display_order, id");
    $getdataproduct->bindValue(1, $userbot['agent'], PDO::PARAM_STR);
    $getdataproduct->execute();
    while ($row = ($getdataproduct)->fetch(PDO::FETCH_ASSOC)) {
        $panel = select("marzban_panel", "*", "name_panel", $row['Location'], "select");
        if (in_array($panel['name_panel'], $hide_panel))
            continue;
        $product[] = [$row['name_product']];
    }
    $list_product = [
        'keyboard' => [],
        'resize_keyboard' => true,
    ];
    $list_product['keyboard'][] = [
        ['text' => "بازگشت به منوی ادمین"],
    ];
    foreach ($product as $button) {
        $list_product['keyboard'][] = [
            ['text' => $button[0]]
        ];
    }
    $json_list_product_list_admin = json_encode($list_product);
    sendmessage($from_id, "از لیست زیر محصولی که می خواهید قیمت تنظیم نمایید را انتخاب کنید", $json_list_product_list_admin, 'HTML');
    step("selectproductprice", $from_id);
} elseif ($user['step'] == "selectproductprice") {
    $product = select("product", "*", "name_product", $text, "select");
    if ($product == false) {
        sendmessage($from_id, "❌ محصول انتخابی وجود ندارد.", null, 'HTML');
        return;
    }
    savedata("clear", "code_product", $product['code_product']);
    step("getpriceproduct", $from_id);
    if (intval($userbot['pricediscount']) != 0) {
        $resultper = ($product['price_product'] * $userbot['pricediscount']) / 100;
        $product['price_product'] = $product['price_product'] - $resultper;
    }
    sendmessage($from_id, "📌  قیمت خود را ارسال کنید
قیمت پایه :{$product['price_product']}", $backadmin, 'HTML');
} elseif ($user['step'] == "getpriceproduct") {
    $userdata = json_decode($user['Processing_value'], true);
    $product = select("product", "*", "code_product", $userdata['code_product'], "select");
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['common']['invalidInput'], null, 'HTML');
        return;
    }
    if (intval($text) < intval($product['price_product'])) {
        sendmessage($from_id, "❌ قیمت شما کوچیک تر از قیمت پایه است.", null, 'HTML');
        return;
    }
    $productlist = json_decode(file_get_contents('product.json'), true);
    $productlist[$product['code_product']] = intval($text);
    file_put_contents('product.json', json_encode($productlist));
    step("home", $from_id);
    sendmessage($from_id, "✅ قیمت با موفقیت تنظیم گردید.", $keyboardprice, 'HTML');
} elseif ($text == "📤 خروجی فروش CSV") {
    $stmt = $pdo->prepare("SELECT id_user, username, name_product, price_product, Volume, Service_time, Service_location, time_sell, Status FROM invoice WHERE bottype = ? AND Status != 'Unpaid' AND name_product != ? ORDER BY time_sell DESC LIMIT 10000");
    $stmt->execute([$ApiToken, $textbotlang['common']['labels']['testServiceName']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        sendmessage($from_id, "هنوز فروشی برای خروجی گرفتن ثبت نشده است.", $keyboardadmin, 'HTML');
        return;
    }
    $csvPath = tempnam(sys_get_temp_dir(), 'yazid_sales_');
    if ($csvPath === false) {
        sendmessage($from_id, "❌ ساخت فایل گزارش ناموفق بود.", $keyboardadmin, 'HTML');
        return;
    }
    $csv = fopen($csvPath, 'wb');
    if ($csv === false) {
        @unlink($csvPath);
        sendmessage($from_id, "❌ ساخت فایل گزارش ناموفق بود.", $keyboardadmin, 'HTML');
        return;
    }
    fwrite($csv, "\xEF\xBB\xBF");
    fputcsv($csv, ['User ID', 'Username', 'Product', 'Price', 'Volume GB', 'Days', 'Panel', 'Created At', 'Status']);
    foreach ($rows as $row) {
        $createdAt = is_numeric($row['time_sell']) ? date('Y-m-d H:i:s', (int) $row['time_sell']) : (string) $row['time_sell'];
        fputcsv($csv, [$row['id_user'], $row['username'], $row['name_product'], $row['price_product'], $row['Volume'], $row['Service_time'], $row['Service_location'], $createdAt, $row['Status']]);
    }
    fclose($csv);
    sendDocument($from_id, $csvPath, "📊 گزارش فروش YAZID VPN · " . number_format(count($rows)) . " رکورد");
    @unlink($csvPath);
    sendmessage($from_id, "✅ فایل گزارش فروش ارسال شد.", $keyboardadmin, 'HTML');
} elseif ($text == "💰 تنظیمات فروشگاه") {
    sendmessage($from_id, "📌 یک گزینه را انتخاب کنید.", $keyboardprice, 'HTML');
} elseif ($text == "⚙️ وضعیت قابلیت ها") {
    $status_custom = [
        '1' => $textbotlang['Admin']['Status']['statuson'],
        '0' => $textbotlang['Admin']['Status']['statusoff']
    ][$setting['show_product']];
    $status_note = [
        '1' => $textbotlang['Admin']['Status']['statuson'],
        '0' => $textbotlang['Admin']['Status']['statusoff']
    ][$setting['active_step_note']];
    $activePanels = (int) $pdo->query("SELECT COUNT(*) FROM marzban_panel WHERE status = 'active'")->fetchColumn();
    $activeProducts = (int) $pdo->query("SELECT COUNT(*) FROM product WHERE status_product != 'disable'")->fetchColumn();
    $testPanels = (int) $pdo->query("SELECT COUNT(*) FROM marzban_panel WHERE TestAccount = 'ONTestAccount' AND status = 'active'")->fetchColumn();
    $supportReady = trim((string) ($setting['support_username'] ?? '')) !== '';
    $cardReady = trim((string) ($setting['cart_info'] ?? '')) !== '';
    $channelReady = trim((string) ($setting['channel'] ?? '')) !== '';
    $featureText = "وضعیت زنده قابلیت‌های این ربات\n\n"
        . "پنل‌های فعال: {$activePanels}\n"
        . "محصولات قابل فروش: {$activeProducts}\n"
        . "پنل‌های سرویس تست: {$testPanels}\n"
        . "پشتیبانی: " . ($supportReady ? "تنظیم شده" : "تنظیم نشده") . "\n"
        . "کارت دریافت وجه اختصاصی: " . ($cardReady ? "تنظیم شده" : "تنظیم نشده") . "\n"
        . "عضویت اجباری: " . ($channelReady ? "فعال" : "غیرفعال") . "\n"
        . "نمایش محصولات: " . ($setting['show_product'] ? "فعال" : "غیرفعال") . "\n"
        . "یادداشت قبل از خرید: " . ($setting['active_step_note'] ? "فعال" : "غیرفعال");
    $Bot_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['Admin']['Status']['statusSubject'], 'callback_data' => "subjectde", 'style' => 'primary'],
                ['text' => $textbotlang['Admin']['Status']['subject'], 'callback_data' => "subject", 'style' => 'primary'],
            ],
            [
                ['text' => $status_custom, 'callback_data' => "editstsuts-statusvolume-{$setting['show_product']}", 'style' => 'primary'],
                ['text' => "فروش حجم دلخواه", 'callback_data' => "statuscustomvolume", 'style' => 'primary'],
            ],
            [
                ['text' => $status_note, 'callback_data' => "editstsuts-statusnote-{$setting['active_step_note']}", 'style' => 'primary'],
                ['text' => "تنظیم یادداشت", 'callback_data' => "statusnote", 'style' => 'primary'],
            ]
        ]
    ]);
    sendmessage($from_id, $featureText, $Bot_Status, 'HTML');
} elseif (preg_match('/^editstsuts-(.*)-(.*)/', $datain, $dataget)) {
    $type = $dataget[1];
    $value = $dataget[2];
    if ($type == "statusvolume") {
        if ($value == false) {
            $valuenew = true;
        } else {
            $valuenew = false;
        }
        $setting['show_product'] = $valuenew;
        update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
    } elseif ($type == "statusnote") {
        if ($value == false) {
            $valuenew = true;
        } else {
            $valuenew = false;
        }
        $setting['active_step_note'] = $valuenew;
        update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
    }
    $dataBase = select("botsaz", "*", "bot_token", $ApiToken, "select");
    $setting = json_decode($dataBase['setting'], true);
    $status_custom = [
        '1' => $textbotlang['Admin']['Status']['statuson'],
        '0' => $textbotlang['Admin']['Status']['statusoff']
    ][$setting['show_product']];
    $status_note = [
        '1' => $textbotlang['Admin']['Status']['statuson'],
        '0' => $textbotlang['Admin']['Status']['statusoff']
    ][$setting['active_step_note']];
    $Bot_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['Admin']['Status']['statusSubject'], 'callback_data' => "subjectde"],
                ['text' => $textbotlang['Admin']['Status']['subject'], 'callback_data' => "subject"],
            ],
            [
                ['text' => $status_custom, 'callback_data' => "editstsuts-statusvolume-{$setting['show_product']}"],
                ['text' => "🛍 فروش  حجم دلخواه", 'callback_data' => "statuscustomvolume"],
            ],
            [
                ['text' => $status_note, 'callback_data' => "editstsuts-statusnote-{$setting['active_step_note']}"],
                ['text' => "✏️ یادداشت ", 'callback_data' => "statusnote"],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "در این بخش می توانید قابلیت های زیر را خاموش یا روشن کنید", $Bot_Status);
} elseif ($text == "📝 تنظیم متون") {
    sendmessage($from_id, "📌 برای تغییر متن یکی از گزینه های زیر را انتخاب نمایید", $keyboard_change_price, 'HTML');
} elseif ($text == "دکمه خرید") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['btn_keyboard']['buy'], $backadmin, 'HTML');
    step("gettext_buy", $from_id);
} elseif ($user['step'] == "gettext_buy") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['btn_keyboard']['buy'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "دکمه تست") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['btn_keyboard']['test'], $backadmin, 'HTML');
    step("gettext_test", $from_id);
} elseif ($user['step'] == "gettext_test") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['btn_keyboard']['test'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "دکمه سرویس های من") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['btn_keyboard']['my_service'], $backadmin, 'HTML');
    step("gettext_my_service", $from_id);
} elseif ($user['step'] == "gettext_my_service") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['btn_keyboard']['my_service'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "دکمه حساب کاربری") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['btn_keyboard']['wallet'], $backadmin, 'HTML');
    step("gettext_wallet", $from_id);
} elseif ($user['step'] == "gettext_wallet") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['btn_keyboard']['wallet'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "متن دکمه پشتیبانی") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['btn_keyboard']['support'], $backadmin, 'HTML');
    step("gettext_support", $from_id);
} elseif ($user['step'] == "gettext_support") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['btn_keyboard']['support'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "متن مرحله افزایش موجودی") {
    sendmessage($from_id, "📌 جهت تنظیم متن جدید را ارسال نمایید. توضیحات فعلی :", $backadmin, 'HTML');
    sendmessage($from_id, $text_bot_var['text_account']['add_balance'], $backadmin, 'HTML');
    step("gettext_add_balance", $from_id);
} elseif ($user['step'] == "gettext_add_balance") {
    sendmessage($from_id, "✅ متن با موفقیت ذخیره گردید.", $keyboard_change_price, 'HTML');
    $text_bot_var['text_account']['add_balance'] = $text;
    file_put_contents(__DIR__ . '/text.json', json_encode($text_bot_var, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    step("home", $from_id);
} elseif ($text == "📣 جوین اجباری") {
    sendmessage($from_id, "📌 کانال خود را جهت تنظیم جوین اجباری ارسال کنید
⚠️ ربات باید ادمین کانال باشد در غیراینصورت این قابلیت فعال نخواهد شد
⚠️ نام کاربری کانال باید بدون @ ارسال شود", $backadmin, 'HTML');
    step("get_channel_id", $from_id);
} elseif ($user['step'] == "get_channel_id") {
    sendmessage($from_id, "✅ کانال با موفقیت ذخیره گردید.", $keyboardadmin, 'HTML');
    $setting['channel'] = $text;
    update("botsaz", "setting", json_encode($setting), "bot_token", $ApiToken);
    step("home", $from_id);
} elseif ($text == "✏️ تنظیم نام محصول") {
    if (!is_file('product_name.json')) {
        file_put_contents('product_name.json', "{}");
    }
    $product = [];
    $getdataproduct = $pdo->prepare("SELECT * FROM product WHERE agent = ? ORDER BY display_order, id");
    $getdataproduct->bindValue(1, $userbot['agent'], PDO::PARAM_STR);
    $getdataproduct->execute();
    while ($row = ($getdataproduct)->fetch(PDO::FETCH_ASSOC)) {
        $panel = select("marzban_panel", "*", "name_panel", $row['Location'], "select");
        if (in_array($panel['name_panel'], $hide_panel))
            continue;
        $product[] = [$row['name_product']];
    }
    $list_product = [
        'keyboard' => [],
        'resize_keyboard' => true,
    ];
    foreach ($product as $button) {
        $list_product['keyboard'][] = [
            ['text' => $button[0]]
        ];
    }
    $list_product['keyboard'][] = [
        ['text' => "بازگشت به منوی ادمین"],
    ];
    $json_list_product_list_admin = json_encode($list_product);
    sendmessage($from_id, "از لیست زیر محصولی که می خواهید نام تنظیم نمایید را انتخاب کنید", $json_list_product_list_admin, 'HTML');
    step("get_product_for_edit_name", $from_id);
} elseif ($user['step'] == "get_product_for_edit_name") {
    $product = select("product", "*", "name_product", $text, "select");
    if ($product == false) {
        sendmessage($from_id, "❌ محصول انتخابی وجود ندارد.", null, 'HTML');
        return;
    }
    savedata("clear", "code_product", $product['code_product']);
    step("get_new_name", $from_id);
    sendmessage($from_id, "📌  نام خود را ارسال کنید", $backadmin, 'HTML');
} elseif ($user['step'] == "get_new_name") {
    $userdata = json_decode($user['Processing_value'], true);
    $product = select("product", "*", "code_product", $userdata['code_product'], "select");
    $productlist = json_decode(file_get_contents('product_name.json'), true);
    $productlist[$product['code_product']] = $text;
    file_put_contents('product_name.json', json_encode($productlist));
    step("home", $from_id);
    sendmessage($from_id, "✅ نام با موفقیت تنظیم گردید.", $keyboardprice, 'HTML');
} elseif ($text == "🆕 آپدیت ربات") {
    $Response = json_encode([
        'inline_keyboard' => [
            [
                ['text' => "نسخه پایدار", 'callback_data' => 'update'],
            ],
        ]
    ]);
    $textupdate = "📍 مدیر عزیز  برای آپدیت گزینه زیر را انتخاب نمایید";
    sendmessage($from_id, $textupdate, $Response, 'HTML');
} elseif ($datain == "update") {
    $source = dirname(__DIR__) . "/update";
    $getversionnow = is_file($source . '/version') ? trim((string) file_get_contents($source . '/version')) : '';
    $currentVersion = trim((string) $version);

    if ($getversionnow === '' || !version_compare($getversionnow, $currentVersion, '>')) {
        sendmessage($from_id, "✅ ربات روی آخرین نسخه موجود است.", null, 'HTML');
        return;
    }
    if (!is_dir($source) || !is_writable(__DIR__)) {
        sendmessage($from_id, "❌ پوشه نسخه جدید یا مسیر نصب قابل دسترسی/نوشتن نیست.", null, 'HTML');
        return;
    }

    $oldText = [];
    if (is_file(__DIR__ . '/text.json')) {
        $decodedOldText = json_decode((string) file_get_contents(__DIR__ . '/text.json'), true);
        if (is_array($decodedOldText)) {
            $oldText = $decodedOldText;
        }
    }

    $destination = __DIR__;
    $copyOk = true;
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relativePath = $iterator->getSubPathName();
            if (in_array($relativePath, ['config.php', 'data', 'storage'], true) || str_starts_with($relativePath, 'data/') || str_starts_with($relativePath, 'storage/')) {
                continue;
            }
            $targetPath = $destination . DIRECTORY_SEPARATOR . $relativePath;
            if ($item->isLink()) {
                continue;
            }
            if ($item->isDir()) {
                if (!is_dir($targetPath) && !@mkdir($targetPath, 0775, true) && !is_dir($targetPath)) {
                    $copyOk = false;
                    break;
                }
                continue;
            }
            $targetDirectory = dirname($targetPath);
            if (!is_dir($targetDirectory) && !@mkdir($targetDirectory, 0775, true) && !is_dir($targetDirectory)) {
                $copyOk = false;
                break;
            }
            $temporaryPath = @tempnam($targetDirectory, '.yazid-update-');
            if ($temporaryPath === false || !@copy($item->getPathname(), $temporaryPath)) {
                if (is_string($temporaryPath) && is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
                $copyOk = false;
                break;
            }
            if (!@rename($temporaryPath, $targetPath)) {
                @unlink($temporaryPath);
                $copyOk = false;
                break;
            }
            $permissions = @fileperms($item->getPathname());
            if ($permissions !== false) {
                @chmod($targetPath, $permissions & 0777);
            }
        }
    } catch (Throwable $updateError) {
        error_log('YAZID reseller update failed: ' . $updateError->getMessage());
        $copyOk = false;
    }

    if (!$copyOk) {
        sendmessage($from_id, "❌ کپی نسخه جدید کامل نشد. فایل‌ها را بررسی کن و دوباره تلاش کن؛ نسخه قبلی را حذف نکردیم.", null, 'HTML');
        return;
    }

    $newTextPath = $destination . '/text.json';
    if ($oldText && is_file($newTextPath)) {
        $newText = json_decode((string) file_get_contents($newTextPath), true);
        if (is_array($newText)) {
            $mergedText = array_replace_recursive($newText, $oldText);
            $encodedText = json_encode($mergedText, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($encodedText !== false) {
                file_put_contents($newTextPath, $encodedText, LOCK_EX);
            }
        }
    }
    sendmessage($from_id, "✅ آپدیت ربات با موفقیت انجام شد: <b>{$currentVersion}</b> ← <b>{$getversionnow}</b>", null, 'HTML');
}