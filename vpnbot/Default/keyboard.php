<?php

$botinfo = select("botsaz", "*", "bot_token", $ApiToken, "select");
$userbot = select("user", "*", "id", $botinfo['id_user'], "select");
$hide_panel = json_decode($botinfo['hide_panel'], true);
$text_bot_var =  json_decode(file_get_contents(__DIR__ . '/text.json'), true);
// keyboard bot 
$buttonTexts = is_array($text_bot_var['btn_keyboard'] ?? null) ? $text_bot_var['btn_keyboard'] : [];
$buttonLabel = static function (string $key, string $fallback) use ($buttonTexts): string {
    $value = trim((string) ($buttonTexts[$key] ?? $fallback));
    // Preserve Telegram custom-emoji markup. botapi.php converts it to
    // KeyboardButton.icon_custom_emoji_id (Bot API 9.4+) without duplicating
    // the fallback glyph in the visible button label.
    return $value;
};
$keyboarddate = [
    'text_sell' => ['text' => $buttonLabel('buy', '🛍 خرید اشتراک'), 'callback_data' => 'buy', 'style' => 'success'],
    'text_usertest' => ['text' => $buttonLabel('test', '🔑 سرویس تست'), 'callback_data' => 'test', 'style' => 'primary'],
    'text_Purchased_services' => ['text' => $buttonLabel('my_service', '🛒 سرویس‌های من'), 'callback_data' => 'backorder', 'style' => 'primary'],
    'accountwallet' => ['text' => $buttonLabel('wallet', '👤 حساب کاربری و کیف پول'), 'callback_data' => 'account', 'style' => 'primary'],
    'text_support' => ['text' => $buttonLabel('support', '☎️ پشتیبانی'), 'callback_data' => 'support', 'style' => 'danger'],
    'text_Admin' => ['text' => '🛠 پنل مدیریت', 'callback_data' => 'admin', 'style' => 'primary'],
];
$list_admin = select("botsaz", "*", "bot_token", $ApiToken, "select");
$admin_idsmain = select("admin", "id_admin", "rule", "administrator", "FETCH_COLUMN");
$admin_ids_decoded = json_decode($list_admin['admin_ids'] ?? '[]', true);
if (!is_array($admin_ids_decoded)) {
    $admin_ids_decoded = [];
}

if (!is_array($admin_idsmain)) {
    $admin_idsmain = [];
}

if (!in_array($from_id, $admin_ids_decoded) && !in_array($from_id, $admin_idsmain)) {
    unset($keyboarddate['text_Admin']);
}
// The reseller storefront uses a persistent ReplyKeyboard so its main
// buttons stay at the bottom of Telegram instead of being attached inline.
$keyboard = ['keyboard' => [], 'resize_keyboard' => true, 'one_time_keyboard' => false, 'is_persistent' => true];
$tempArray = [];
foreach ($keyboarddate as $button) {
    // Preserve Bot API 9.4 button styling and custom emoji icon metadata.
    // Previously only "text" was copied, silently discarding every style.
    $buttonPayload = ['text' => (string) ($button['text'] ?? '')];
    foreach (['style', 'icon_custom_emoji_id'] as $optionalButtonField) {
        if (isset($button[$optionalButtonField]) && $button[$optionalButtonField] !== '') {
            $buttonPayload[$optionalButtonField] = $button[$optionalButtonField];
        }
    }
    $tempArray[] = $buttonPayload;
    if (count($tempArray) === 2) {
        $keyboard['keyboard'][] = $tempArray;
        $tempArray = [];
    }
}
if ($tempArray) {
    $keyboard['keyboard'][] = $tempArray;
}
$keyboard = json_encode($keyboard, JSON_UNESCAPED_UNICODE);

$backuser = json_encode([
    'keyboard' => [
        [['text' => "🏠 بازگشت به منوی اصلی"]]
    ],
    'resize_keyboard' => true,
    'input_field_placeholder' => "برای بازگشت روی دکمه زیر کلیک کنید"
]);

// keyboard list panel for test 

$stmt = $pdo->prepare("SELECT * FROM marzban_panel WHERE TestAccount = 'ONTestAccount' AND (agent = :mp1 OR agent = 'all') ORDER BY display_order, id");
$stmt->execute([':mp1' => $userbot['agent']]);
$list_marzban_panel_usertest = ['inline_keyboard' => []];
while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if ($result['hide_user'] != null and in_array($from_id, json_decode($result['hide_user'], true))) continue;
    if (in_array($result['name_panel'], $hide_panel)) continue;
    $list_marzban_panel_usertest['inline_keyboard'][] = [
        ['text' => $result['name_panel'], 'callback_data' => "locationtest_{$result['code_panel']}"]
    ];
}
$list_marzban_panel_usertest['inline_keyboard'][] = [
    ['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"],
];
$list_marzban_usertest = json_encode($list_marzban_panel_usertest);


$keyboardadmin = json_encode([
    'keyboard' => [
        [
            ['text' => "📊 آمار ربات"]
        ],
        [
            ['text' => "💰 تنظیمات فروشگاه"],
            ['text' => "⚙️ وضعیت قابلیت ها"],
        ],
        [
            ['text' => "🔍 جستجو کاربر"],
            ['text' => "👨‍🔧  مدیریت ادمین ها"]
        ],
        [
            ['text' => "📝 تنظیم متون"],
            ['text' => "🆕 آپدیت ربات"]
        ],
        [
            ['text' => "📞 تنظیم نام کاربری پشتیبانی"],
            ['text' => "📬 گزارش ربات"],
        ],
        [
            ['text' => "📤 خروجی فروش CSV"],
            ['text' => "🎨 رنگ‌بندی دکمه‌ها"]
        ],
        [
            ['text' => "📣 گروه گزارشات"],
            ['text' => "📣 جوین اجباری"]
        ],
        [
            ['text' => "💳 تنظیم شماره کارت"]
        ],
        [
            ['text' => "🏠 بازگشت به منوی اصلی"]
        ],
    ],
    'resize_keyboard' => true,
    'one_time_keyboard' => true
]);

$keyboardprice = json_encode([
    'keyboard' => [
        [
            ['text' => "🔋 قیمت حجم"],
            ['text' => "⌛️ قیمت زمان"],
        ],
        [
            ['text' => "💰 تنظیم قیمت محصول"],
            ['text' => "✏️ تنظیم نام محصول"],
        ],
        [
            ['text' => "بازگشت به منوی ادمین"]
        ],
    ],
    'resize_keyboard' => true,
    'one_time_keyboard' => true,
    'is_persistent' => false
]);

$keyboard_change_price = json_encode([
    'keyboard' => [
        [
            ['text' => "متن کارت"],
            ['text' => "دکمه خرید"]
        ],
        [
            ['text' => "دکمه تست"],
            ['text' => "دکمه سرویس های من"]
        ],
        [
            ['text' => "دکمه حساب کاربری"],
            ['text' => "متن دکمه پشتیبانی"]
        ],
        [
            ['text' => "متن مرحله افزایش موجودی"]
        ],
        [
            ['text' => "متن خوش‌آمدگویی"],
            ['text' => "متن بازگشت به خانه"]
        ],
        [
            ['text' => "متن سرویس‌های من"],
            ['text' => "متن راهنمای پشتیبانی"]
        ],
        [
            ['text' => "متن تست غیرفعال"],
            ['text' => "متن پایان سهمیه تست"]
        ],
        [
            ['text' => "ویرایش هر متن"],
            ['text' => "متن‌های سفارشی"]
        ],
        [
            ['text' => "بازگشت به منوی ادمین"]
        ]
    ],
    'resize_keyboard' => true,
    'one_time_keyboard' => true
]);

$backadmin = json_encode([
    'keyboard' => [
        [
            ['text' => "بازگشت به منوی ادمین"]
        ],
    ],
    'resize_keyboard' => true,
    'one_time_keyboard' => true
]);

//------------------  [ listpanelusers ]----------------//
$stmt = $pdo->prepare("SELECT * FROM marzban_panel WHERE status = 'active' AND (agent = :mp2 OR agent = 'all') ORDER BY display_order, id");
$stmt->execute([':mp2' => $userbot['agent']]);
$list_marzban_panel_users = ['inline_keyboard' => []];
while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if ($result['hide_user'] != null and in_array($from_id, json_decode($result['hide_user'], true))) continue;
    if (in_array($result['name_panel'], $hide_panel)) continue;
    $list_marzban_panel_users['inline_keyboard'][] = [
        ['text' => $result['name_panel'], 'callback_data' => "location_{$result['code_panel']}"]
    ];
}
$list_marzban_panel_users['inline_keyboard'][] = [
    ['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"],
];
$list_marzban_panel_user = json_encode($list_marzban_panel_users);

$payment = json_encode([
    'inline_keyboard' => [
        [['text' => "💰 پرداخت و دریافت سرویس", 'callback_data' => "confirmandgetservice"]],
        [['text' => "🏠 بازگشت به منوی اصلی",  'callback_data' => "backuser"]]
    ]
]);
$KeyboardBalance = json_encode([
    'inline_keyboard' => [
        [['text' => "💸 افزایش موجودی", 'callback_data' => "AddBalance"]],
        [['text' => "🏠 بازگشت به منوی اصلی",  'callback_data' => "backuser"]]
    ]
]);

function KeyboardProduct($location, $query, $pricediscount, $datakeyboard, $statuscustom = false, $backuser = "backuser", $valuetow = null, $customvolume = "customsellvolume")
{
    global $pdo, $textbotlang;
    $product = ['inline_keyboard' => []];
    $statusshowprice = config_get('shop', "statusshowprice");
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    $valuetow = $valuetow != null ? "-$valuetow" : "";
    while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $productlist = readJsonFileIfExists('product.json');
        $productlist_name = readJsonFileIfExists('product_name.json');
        if (isset($productlist[$result['code_product']])) $result['price_product'] = $productlist[$result['code_product']];
        $result['name_product'] = empty($productlist_name[$result['code_product']]) ? $result['name_product'] : $productlist_name[$result['code_product']];
        $hide_panel = json_decode($result['hide_panel'], true);
        if (in_array($location, $hide_panel)) continue;
        if (intval($pricediscount) != 0) {
            $resultper = ($result['price_product'] * $pricediscount) / 100;
            $result['price_product'] = $result['price_product'] - $resultper;
        }
        $namekeyboard = $result['name_product'] . " - " . number_format($result['price_product']) . "تومان";
        if ($statusshowprice == "onshowprice")$result['name_product'] = $namekeyboard;
        $product['inline_keyboard'][] = [
            ['text' =>  $result['name_product'], 'callback_data' => "{$datakeyboard}{$result['code_product']}{$valuetow}"]
        ];
    }
    if ($statuscustom) $product['inline_keyboard'][] = [['text' => $textbotlang['users']['customSellVolume']['title'], 'callback_data' => $customvolume]];
    $product['inline_keyboard'][] = [
        ['text' => $textbotlang['users']['status']['backinfo'], 'callback_data' => $backuser],
    ];
    return json_encode($product);
}
function KeyboardCategory($location, $agent, $backuser = "backuser")
{
    global $pdo, $textbotlang;
    $stmt = $pdo->prepare("SELECT * FROM category ORDER BY display_order, id");
    $stmt->execute();
    $list_category = ['inline_keyboard' => [],];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stmts = $pdo->prepare("SELECT * FROM product WHERE (Location = :location OR Location = '/all') AND category = :category AND agent = :agent AND status_product != 'disable'");
        $stmts->bindParam(':location', $location, PDO::PARAM_STR);
        $stmts->bindParam(':category', $row['remark'], PDO::PARAM_STR);
        $stmts->bindParam(':agent', $agent);
        $stmts->execute();
        if ($stmts->rowCount() == 0) continue;
        $list_category['inline_keyboard'][] = [['text' => $row['remark'], 'callback_data' => "categorynames_" . $row['id']]];
    }
    $list_category['inline_keyboard'][] = [
        ['text' => "▶️ بازگشت به منوی قبل", "callback_data" => $backuser],
    ];
    return json_encode($list_category);
}
