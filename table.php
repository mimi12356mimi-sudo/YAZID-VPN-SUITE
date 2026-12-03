<?php

require_once __DIR__ . '/db/bootstrap.php';

foreach (['Marzban.php', 'marzneshin.php', 'hiddify.php', 'ibsng.php', 'mikrotik.php', 'mirza_agent.php', 'nexora.php', 'Rebecca.php', 'WGDashboard.php', 'wg_mate.php', 'x-ui_single.php', 'alireza_single.php', 's_ui.php'] as $oldPanelFile) {
    if (is_file(__DIR__ . '/' . $oldPanelFile)) {
        @unlink(__DIR__ . '/' . $oldPanelFile);
    }
}

global $domainhosts;

$setting = config_all('setting');
if (intval($setting['Channel_Report'] ?? 0) != 0) {
    syncReportTopics($setting['Channel_Report'], languagechange());
}

$webhookSecret = ensureWebhookSecret();

// Resolve the current public IPv4 address locally and pass it explicitly.
// This avoids Telegram continuing to use a stale DNS-resolved webhook IP
// after a domain's A record has changed. Re-run table.php after IP changes.
$webhookParams = [
    'url' => "https://$domainhosts/index.php?secret={$webhookSecret['secret']}",
];
$webhookIp = gethostbyname($domainhosts);
if (filter_var($webhookIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    $webhookParams['ip_address'] = $webhookIp;
}
telegram('setWebhook', $webhookParams);
