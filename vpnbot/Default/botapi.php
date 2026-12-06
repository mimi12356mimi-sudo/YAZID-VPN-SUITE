<?php
require_once 'config.php';
function isTelegramChatIdEmpty($chat_id): bool
{
    if ($chat_id === null || $chat_id === false) {
        return true;
    }
    if (is_array($chat_id) || is_object($chat_id)) {
        return true;
    }
    $chat_id = trim((string) $chat_id);
    if ($chat_id === '') {
        return true;
    }
    return is_numeric($chat_id) && (int) $chat_id === 0;
}
function yazidStripPremiumEmojiTags($value)
{
    if (!is_string($value) || stripos($value, '<tg-emoji') === false) {
        return $value;
    }
    $result = preg_replace('#<tg-emoji\\b[^>]*>(.*?)</tg-emoji>#isu', '$1', $value);
    return is_string($result) ? $result : $value;
}

function yazidPrepareAgentEmojiPayload(array $datas, bool $fallback = false): array
{
    foreach (['text', 'caption'] as $key) {
        if (!isset($datas[$key]) || !is_string($datas[$key])) {
            continue;
        }
        if ($fallback || strtolower((string) ($datas['parse_mode'] ?? '')) !== 'html') {
            $datas[$key] = yazidStripPremiumEmojiTags($datas[$key]);
        }
    }

    if (!isset($datas['reply_markup']) || !is_string($datas['reply_markup'])) {
        return $datas;
    }
    $markup = json_decode($datas['reply_markup'], true);
    if (!is_array($markup)) {
        return $datas;
    }
    foreach (['keyboard', 'inline_keyboard'] as $key) {
        if (!isset($markup[$key]) || !is_array($markup[$key])) {
            continue;
        }
        foreach ($markup[$key] as $rowIndex => $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $buttonIndex => $button) {
                $wasString = is_string($button);
                if ($wasString) {
                    $button = ['text' => $button];
                }
                if (!is_array($button) || !isset($button['text']) || !is_string($button['text'])) {
                    continue;
                }
                if ($fallback) {
                    // Telegram Bot API 9.4 supports custom emoji icons on both
                    // ReplyKeyboardButton and InlineKeyboardButton.
                    $button['text'] = yazidStripPremiumEmojiTags($button['text']);
                    unset($button['icon_custom_emoji_id']);
                } elseif (preg_match('#<tg-emoji\\b[^>]*\\bemoji-id="([0-9]{5,30})"[^>]*>.*?</tg-emoji>#isu', $button['text'], $match)) {
                    // Render the premium emoji as the native button icon for
                    // both keyboard types; do not duplicate its Unicode fallback.
                    $button['text'] = preg_replace('#<tg-emoji\\b[^>]*>.*?</tg-emoji>#isu', '', $button['text']);
                    $button['text'] = trim($button['text']);
                    $button['icon_custom_emoji_id'] = $match[1];
                }
                $markup[$key][$rowIndex][$buttonIndex] = $button;
            }
        }
    }
    $datas['reply_markup'] = json_encode($markup, JSON_UNESCAPED_UNICODE);
    return $datas;
}

function yazidApplyPremiumEmojiMap(array $datas): array
{
    if (!function_exists('config_get')) {
        return $datas;
    }

    $rawRules = config_get('setting', 'premium_emoji_map', '[]');
    $rules = is_array($rawRules) ? $rawRules : json_decode((string)$rawRules, true);
    if (!is_array($rules) || !$rules) {
        return $datas;
    }

    $validRules = [];
    foreach ($rules as $rule) {
        if (!is_array($rule)) continue;
        $emoji = (string)($rule['emoji'] ?? '');
        $id = (string)($rule['id'] ?? '');
        if ($emoji === '' || !preg_match('/^[0-9]{5,30}$/', $id)) continue;
        $validRules[] = ['emoji' => $emoji, 'id' => $id];
    }
    if (!$validRules) return $datas;

    // Match longer emoji sequences first (for example family/ZWJ emoji).
    usort($validRules, static fn($a, $b) => mb_strlen($b['emoji'], 'UTF-8') <=> mb_strlen($a['emoji'], 'UTF-8'));

    $replaceText = static function (string $value, bool &$changed) use ($validRules): string {
        // Keep explicitly-authored Telegram custom emoji tags intact and only
        // map ordinary text outside those tags.
        $parts = preg_split('~(<tg-emoji\\b[^>]*>.*?</tg-emoji>)~isu', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) return $value;
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) continue;
            foreach ($validRules as $rule) {
                if (strpos($part, $rule['emoji']) === false) continue;
                $tag = '<tg-emoji emoji-id="' . $rule['id'] . '">' . htmlspecialchars($rule['emoji'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</tg-emoji>';
                $part = str_replace($rule['emoji'], $tag, $part);
                $changed = true;
            }
            $parts[$index] = $part;
        }
        return implode('', $parts);
    };

    $changedText = false;
    $parseMode = strtolower((string)($datas['parse_mode'] ?? ''));
    foreach (['text', 'caption'] as $field) {
        if (!isset($datas[$field]) || !is_string($datas[$field])) continue;
        if ($parseMode !== '' && $parseMode !== 'html') continue;
        $datas[$field] = $replaceText($datas[$field], $changedText);
    }
    if ($changedText && $parseMode === '') {
        $datas['parse_mode'] = 'HTML';
    }

    if (isset($datas['reply_markup']) && is_string($datas['reply_markup'])) {
        $markup = json_decode($datas['reply_markup'], true);
        if (is_array($markup)) {
            $changedMarkup = false;
            foreach (['keyboard', 'inline_keyboard'] as $keyboardType) {
                if (!isset($markup[$keyboardType]) || !is_array($markup[$keyboardType])) continue;
                foreach ($markup[$keyboardType] as $rowIndex => $row) {
                    if (!is_array($row)) continue;
                    foreach ($row as $buttonIndex => $button) {
                        $wasString = is_string($button);
                        if ($wasString) $button = ['text' => $button];
                        if (!is_array($button) || !is_string($button['text'] ?? null)) continue;
                        $buttonChanged = false;
                        $button['text'] = $replaceText($button['text'], $buttonChanged);
                        if ($buttonChanged) {
                            $changedMarkup = true;
                            $markup[$keyboardType][$rowIndex][$buttonIndex] = $button;
                        } elseif ($wasString) {
                            $markup[$keyboardType][$rowIndex][$buttonIndex] = $button;
                        }
                    }
                }
            }
            if ($changedMarkup) {
                $encoded = json_encode($markup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($encoded !== false) $datas['reply_markup'] = $encoded;
            }
        }
    }

    return $datas;
}

function yazidConvertPremiumEmojiEntities(string $value, $entities): string
{
    if ($value === '' || !is_array($entities)) {
        return $value;
    }
    $custom = [];
    foreach ($entities as $entity) {
        if (($entity['type'] ?? '') === 'custom_emoji' && isset($entity['custom_emoji_id'], $entity['offset'], $entity['length'])) {
            $custom[] = $entity;
        }
    }
    if (!$custom) {
        return $value;
    }
    usort($custom, static fn($a, $b) => (int) $a['offset'] <=> (int) $b['offset']);
    $utf16 = mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');
    $utf16Length = strlen($utf16);
    $open = mb_convert_encoding('<tg-emoji emoji-id="', 'UTF-16LE', 'UTF-8');
    $openEnd = mb_convert_encoding('">', 'UTF-16LE', 'UTF-8');
    $close = mb_convert_encoding('</tg-emoji>', 'UTF-16LE', 'UTF-8');
    $result = '';
    $cursor = 0;
    foreach ($custom as $entity) {
        $start = (int) $entity['offset'] * 2;
        $length = (int) $entity['length'] * 2;
        if ($start < $cursor || $length <= 0 || $start + $length > $utf16Length) {
            continue;
        }
        $emojiId = mb_convert_encoding(htmlspecialchars((string) $entity['custom_emoji_id'], ENT_QUOTES, 'UTF-8'), 'UTF-16LE', 'UTF-8');
        $result .= substr($utf16, $cursor, $start - $cursor) . $open . $emojiId . $openEnd
            . substr($utf16, $start, $length) . $close;
        $cursor = $start + $length;
    }
    if ($cursor === 0) {
        return $value;
    }
    return mb_convert_encoding($result . substr($utf16, $cursor), 'UTF-8', 'UTF-16LE');
}

function yazidLoadAgentTextOverrides(): array
{
    static $cache = null;
    static $mtime = -1;
    $path = __DIR__ . '/text.json';
    $currentMtime = is_file($path) ? (int) @filemtime($path) : 0;
    if ($cache === null || $currentMtime !== $mtime) {
        $decoded = is_file($path) ? json_decode((string) @file_get_contents($path), true) : [];
        $cache = is_array($decoded) && is_array($decoded['message_overrides'] ?? null) ? $decoded['message_overrides'] : [];
        $mtime = $currentMtime;
    }
    return $cache;
}

function yazidApplyAgentTextOverrides(array $datas): array
{
    $overrides = yazidLoadAgentTextOverrides();
    foreach (['text', 'caption'] as $field) {
        if (!isset($datas[$field]) || !is_string($datas[$field])) {
            continue;
        }
        foreach ($overrides as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $find = (string) ($entry['find'] ?? '');
            $replace = (string) ($entry['replace'] ?? '');
            if ($find !== '' && strpos($datas[$field], $find) !== false) {
                $datas[$field] = str_replace($find, $replace, $datas[$field]);
            }
        }
        if (stripos($datas[$field], '<tg-emoji') !== false && empty($datas['parse_mode'])) {
            $datas['parse_mode'] = 'HTML';
        }
    }
    if (isset($datas['reply_markup']) && is_string($datas['reply_markup']) && $overrides) {
        $markup = json_decode($datas['reply_markup'], true);
        if (is_array($markup)) {
            foreach (['keyboard', 'inline_keyboard'] as $keyboardKey) {
                if (!isset($markup[$keyboardKey]) || !is_array($markup[$keyboardKey])) {
                    continue;
                }
                foreach ($markup[$keyboardKey] as $rowIndex => $row) {
                    if (!is_array($row)) continue;
                    foreach ($row as $buttonIndex => $button) {
                        if (is_string($button)) {
                            $button = ['text' => $button];
                        }
                        if (!is_array($button) || !is_string($button['text'] ?? null)) continue;
                        foreach ($overrides as $entry) {
                            if (!is_array($entry)) continue;
                            $find = (string) ($entry['find'] ?? '');
                            if ($find !== '') {
                                $button['text'] = str_replace($find, (string) ($entry['replace'] ?? ''), $button['text']);
                            }
                        }
                        $markup[$keyboardKey][$rowIndex][$buttonIndex] = $button;
                    }
                }
            }
            $encodedMarkup = json_encode($markup, JSON_UNESCAPED_UNICODE);
            if ($encodedMarkup !== false) {
                $datas['reply_markup'] = $encodedMarkup;
            }
        }
    }
    return $datas;
}

function yazidAgentButtonIdentity(array $button, string $keyboardType): string
{
    if (isset($button['callback_data']) && is_scalar($button['callback_data'])) {
        return 'callback:' . (string) $button['callback_data'];
    }
    if (isset($button['url']) && is_string($button['url'])) {
        return 'url:' . $button['url'];
    }
    if (isset($button['web_app']['url']) && is_string($button['web_app']['url'])) {
        return 'webapp:' . $button['web_app']['url'];
    }
    $label = yazidStripPremiumEmojiTags((string) ($button['text'] ?? ''));
    return $keyboardType . ':text:' . $label;
}

function yazidApplyAgentButtonStyles($replyMarkup)
{
    global $setting, $ApiToken;
    if (!is_string($replyMarkup) || trim($replyMarkup) === '') {
        return $replyMarkup;
    }
    $markup = json_decode($replyMarkup, true);
    if (!is_array($markup)) {
        return $replyMarkup;
    }
    if (!is_array($setting ?? null)) {
        $setting = [];
    }
    $styles = is_array($setting['agent_button_styles'] ?? null) ? $setting['agent_button_styles'] : [];
    $catalog = is_array($setting['agent_button_catalog'] ?? null) ? $setting['agent_button_catalog'] : [];
    $catalogChanged = false;
    $changed = false;
    foreach (['keyboard' => 'reply', 'inline_keyboard' => 'inline'] as $key => $type) {
        if (!isset($markup[$key]) || !is_array($markup[$key])) {
            continue;
        }
        foreach ($markup[$key] as $rowIndex => $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $buttonIndex => $button) {
                $wasString = is_string($button);
                if ($wasString) {
                    $button = ['text' => $button];
                }
                if (!is_array($button) || !is_string($button['text'] ?? null)) {
                    continue;
                }
                $callbackData = (string) ($button['callback_data'] ?? '');

                // Only style the reseller bot's own storefront entry points.
                // Inline buttons inside purchases, service details, payments,
                // confirmations, pagination and admin workflows must retain
                // their original appearance and must never enter the catalog.
                $storefrontCallbacks = ['buy', 'test', 'backorder', 'account', 'support', 'admin'];
                $isStorefrontButton = $type === 'inline'
                    ? in_array($callbackData, $storefrontCallbacks, true)
                    : false;

                // ReplyKeyboard buttons have no callback_data. Match only the
                // five configured customer-facing main-menu labels; never
                // collect admin keyboards or text-input navigation buttons.
                if ($type === 'reply') {
                    $buttonLabel = yazidStripPremiumEmojiTags($button['text']);
                    $mainMenuLabels = [];
                    $buttonTextConfig = is_array($GLOBALS['text_bot_var']['btn_keyboard'] ?? null)
                        ? $GLOBALS['text_bot_var']['btn_keyboard'] : [];
                    foreach (['buy', 'test', 'my_service', 'wallet', 'support'] as $mainMenuKey) {
                        $configuredLabel = (string) ($buttonTextConfig[$mainMenuKey] ?? '');
                        if ($configuredLabel !== '') {
                            $mainMenuLabels[] = yazidStripPremiumEmojiTags($configuredLabel);
                        }
                    }
                    $isStorefrontButton = in_array($buttonLabel, $mainMenuLabels, true);
                }

                if (!$isStorefrontButton) {
                    continue;
                }

                $identity = yazidAgentButtonIdentity($button, $type);
                $id = md5($identity);
                $label = yazidStripPremiumEmojiTags($button['text']);
                if (!isset($catalog[$id]) || ($catalog[$id]['text'] ?? '') !== $label || ($catalog[$id]['keyboard'] ?? '') !== $type || (int) ($catalog[$id]['seen_at'] ?? 0) < time() - 86400) {
                    $catalog[$id] = ['identity' => $identity, 'text' => $label, 'keyboard' => $type, 'seen_at' => time()];
                    $catalogChanged = true;
                }
                // Bot API 9.4 supports independent style and custom-emoji
                // icons on both reply and inline keyboard buttons.
                $style = $styles[$id] ?? 'primary';
                if (in_array($style, ['primary', 'success', 'danger'], true)) {
                    $button['style'] = $style;
                } else {
                    unset($button['style']);
                }
                $markup[$key][$rowIndex][$buttonIndex] = $button;
                $changed = true;
            }
        }
    }
    if ($catalogChanged) {
        uasort($catalog, static fn($a, $b) => (int) ($b['seen_at'] ?? 0) <=> (int) ($a['seen_at'] ?? 0));
        $setting['agent_button_catalog'] = array_slice($catalog, 0, 300, true);
        update('botsaz', 'setting', json_encode($setting, JSON_UNESCAPED_UNICODE), 'bot_token', $ApiToken);
    }
    if (!$changed) {
        return $replyMarkup;
    }
    $encoded = json_encode($markup, JSON_UNESCAPED_UNICODE);
    return $encoded === false ? $replyMarkup : $encoded;
}

function yazidPayloadHasPremiumEmoji(array $datas): bool
{
    foreach (['text', 'caption', 'reply_markup'] as $key) {
        if (!isset($datas[$key]) || !is_string($datas[$key])) continue;
        if (stripos($datas[$key], '<tg-emoji') !== false) return true;
        if ($key === 'reply_markup') {
            $markup = json_decode($datas[$key], true);
            if (is_array($markup)) {
                foreach (['keyboard', 'inline_keyboard'] as $type) {
                    foreach (($markup[$type] ?? []) as $row) {
                        foreach ((array)$row as $button) {
                            if (is_array($button) && !empty($button['icon_custom_emoji_id'])) return true;
                        }
                    }
                }
            }
        }
    }
    return false;
}

function telegram($method, $datas = [], $botToken = null)
{
    global $ApiToken, $setting;
    $requestToken = ($botToken !== null && $botToken !== '') ? $botToken : $ApiToken;
    foreach (['chat_id', 'from_chat_id'] as $chatIdKey) {
        if (array_key_exists($chatIdKey, $datas) && isTelegramChatIdEmpty($datas[$chatIdKey])) {
            return [
                'ok' => false,
                'error_code' => 400,
                'description' => 'Bad Request: chat_id is empty'
            ];
        }
    }
    $url = "https://api.telegram.org/bot" . $requestToken . "/" . $method;
    if (is_array($datas)) {
        $datas = yazidApplyAgentTextOverrides($datas);
        $datas = yazidApplyPremiumEmojiMap($datas);
        if (isset($datas['reply_markup'])) {
            $datas['reply_markup'] = yazidApplyAgentButtonStyles($datas['reply_markup']);
        }
    }
    $hasPremiumEmoji = is_array($datas) && yazidPayloadHasPremiumEmoji($datas);
    if (is_array($datas)) {
        $datas = yazidPrepareAgentEmojiPayload($datas, false);
    }
    $send = static function ($payload) use ($url) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $res = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($res === false) {
            return ['ok' => false, 'description' => $error ?: 'Telegram request failed'];
        }
        $decoded = json_decode($res, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Invalid Telegram response'];
    };
    $result = $send($datas);
    // If Telegram rejects premium custom emoji (for example because a bot
    // cannot use custom icons in a particular keyboard context), retry once
    // with the Unicode fallback. This keeps the bot responsive for every user.
    if (empty($result['ok']) && $hasPremiumEmoji && is_array($datas)) {
        // Retry with plain Unicode labels and without custom icon IDs. This is
        // required when the bot owner lacks Premium/Fragment eligibility or
        // the receiving chat/client context does not allow custom emoji.
        $fallbackPayload = yazidPrepareAgentEmojiPayload($datas, true);
        $result = $send($fallbackPayload);
        if (empty($result['ok'])) {
            error_log('YAZID premium emoji fallback request failed: ' . (string) ($result['description'] ?? 'unknown Telegram API error'));
        }
    }
    return $result;
}
function sendmessage($chat_id,$text,$keyboard,$parse_mode){
    if (isTelegramChatIdEmpty($chat_id)) {
        return ['ok' => false];
    }
    return telegram('sendmessage',[
        'chat_id' => $chat_id,
        'text' => $text,
        'reply_markup' => $keyboard,
        'parse_mode' => $parse_mode,
        
        ]);
}
function sendDocument($chat_id, $documentPath, $caption) {
        telegram('sendDocument',[
        'chat_id' => $chat_id,
        'document' => new CURLFile($documentPath),
        'caption' => $caption,
        ]);
}

function forwardMessage($chat_id,$message_id,$chat_id_user){
    telegram('forwardMessage',[
        'from_chat_id'=> $chat_id,
        'message_id'=> $message_id,
        'chat_id'=> $chat_id_user,
    ]);
}
function sendphoto($chat_id,$photoid,$caption){
    telegram('sendphoto',[
        'chat_id' => $chat_id,
        'photo'=> $photoid,
        'caption'=> $caption,
    ]);
}
function sendvideo($chat_id,$videoid,$caption){
    telegram('sendvideo',[
        'chat_id' => $chat_id,
        'video'=> $videoid,
        'caption'=> $caption,
    ]);
}
function Editmessagetext($chat_id, $message_id, $text, $keyboard,$parse_mode = 'HTML'){
    return telegram('editmessagetext', [
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'text' => $text,
        'reply_markup' => $keyboard,
        'parse_mode' => $parse_mode,

    ]);
}
 function deletemessage($chat_id, $message_id){
  telegram('deletemessage', [
'chat_id' => $chat_id, 
'message_id' => $message_id,
]);
 }
function getFileddire($photoid){
  return telegram('getFile', [
'file_id' => $photoid, 
]);
 }
function pinmessage($from_id,$message_id){
  return telegram('pinChatMessage', [
'chat_id' => $from_id, 
'message_id' => $message_id, 
]);
 }
 function unpinmessage($from_id){
  return telegram('unpinAllChatMessages', [
'chat_id' => $from_id, 
]);
 }
  function answerInlineQuery($inline_query_id,$results){
  return telegram('answerInlineQuery', [
      "inline_query_id" => $inline_query_id,
        "results" => json_encode($results)
]);
 }
 function convertPersianNumbersToEnglish($string) {
    $persian_numbers = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english_numbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    return str_replace($persian_numbers, $english_numbers, $string);
}
#-----------------------------#
$update = json_decode(file_get_contents("php://input"), true);
$from_id = $update['message']['from']['id'] ?? $update['callback_query']['from']['id'] ?? $update["inline_query"]['from']['id'] ?? 0;
$Chat_type = $update["message"]["chat"]["type"] ?? $update['callback_query']['message']['chat']['type'] ?? '';
$text = $update["message"]["text"] ?? '';
$text = yazidConvertPremiumEmojiEntities((string) $text, $update['message']['entities'] ?? []);
$text = convertPersianNumbersToEnglish($text);
$text_inline = $update["callback_query"]["message"]['text'] ?? '';
$message_id = $update["message"]["message_id"] ?? $update["callback_query"]["message"]["message_id"] ?? 0;
$photo = $update["message"]["photo"] ?? 0;
$document = $update["message"]["document"] ?? 0;
$fileid = $update["message"]["document"]["file_id"] ?? 0;
$photoid = $photo ? end($photo)["file_id"] : '';
$caption = yazidConvertPremiumEmojiEntities((string) ($update["message"]["caption"] ?? ''), $update['message']['caption_entities'] ?? []);
$video = $update["message"]["video"] ?? 0;
$videoid = $video ? $video["file_id"] : 0;
$forward_from_id = $update["message"]["reply_to_message"]["forward_from"]["id"] ?? 0;
$datain = $update["callback_query"]["data"] ?? '';
$first_name = $update['message']['from']['first_name']  ?? $update["callback_query"]["from"]["first_name"] ?? $update["inline_query"]['from']['first_name'] ?? '';
$username = $update['message']['from']['username'] ?? $update['callback_query']['from']['username'] ?? $update["callback_query"]["from"]["username"] ?? 'NOT_USERNAME';
$user_phone =$update["message"]["contact"]["phone_number"] ?? 0;
$contact_id = $update["message"]["contact"]["user_id"] ?? 0;
$callback_query_id = $update["callback_query"]["id"] ?? 0;
$inline_query_id = $update["inline_query"]["id"] ?? 0;
$query = $update["inline_query"]["query"] ?? 0;