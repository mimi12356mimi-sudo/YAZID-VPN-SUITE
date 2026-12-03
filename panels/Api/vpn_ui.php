<?php
require_once __DIR__ . '/../../config.php';

function yazidVpnUiBaseUrl(array $panel): string
{
    return rtrim(trim((string) ($panel['url_panel'] ?? '')), '/');
}

function yazidVpnUiLogin(array $panel): array
{
    $base = yazidVpnUiBaseUrl($panel);
    $username = trim((string) ($panel['username_panel'] ?? ''));
    $password = (string) ($panel['password_panel'] ?? '');
    if ($base === '' || $username === '' || $password === '') {
        return ['ok' => false, 'msg' => 'VPN-UI panel URL or login credentials are missing'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'msg' => 'PHP cURL extension is required for VPN-UI'];
    }

    $cookieFile = tempnam(sys_get_temp_dir(), 'yazid-vpnui-');
    if ($cookieFile === false) {
        return ['ok' => false, 'msg' => 'Could not create VPN-UI session storage'];
    }

    $ch = curl_init($base . '/login');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'username' => $username,
            'password' => $password,
        ]),
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_HTTPHEADER => [
            'X-Requested-With: XMLHttpRequest',
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = is_string($body) ? json_decode($body, true) : null;
    if ($body === false || $httpCode < 200 || $httpCode >= 300 || !is_array($decoded) || empty($decoded['success'])) {
        @unlink($cookieFile);
        $twoFactor = !empty($decoded['obj']['twoFactorRequired']);
        $message = $twoFactor
            ? 'VPN-UI account requires 2FA. Use a dedicated panel account without 2FA for API access.'
            : (string) ($decoded['msg'] ?? ($error !== '' ? $error : 'VPN-UI login failed'));
        return ['ok' => false, 'msg' => $message];
    }

    return ['ok' => true, 'base' => $base, 'cookie' => $cookieFile];
}

function yazidVpnUiLogout(array $session): void
{
    if (!empty($session['cookie']) && is_file($session['cookie'])) {
        @unlink($session['cookie']);
    }
}

function yazidVpnUiRequest(array $session, string $method, string $path, array $data = [], bool $raw = false): array
{
    $url = rtrim((string) ($session['base'] ?? ''), '/') . '/' . ltrim($path, '/');
    if ($method === 'GET' && $data) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($data);
    }

    $headers = ['X-Requested-With: XMLHttpRequest'];
    $headers[] = $raw ? 'Accept: application/x-openvpn-profile, application/octet-stream, text/plain' : 'Accept: application/json';
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => (string) ($session['cookie'] ?? ''),
        CURLOPT_COOKIEFILE => (string) ($session['cookie'] ?? ''),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 35,
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($data);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $options[CURLOPT_HTTPHEADER] = $headers;
    } elseif ($method !== 'GET') {
        $options[CURLOPT_CUSTOMREQUEST] = $method;
        if ($data) {
            $options[CURLOPT_POSTFIELDS] = http_build_query($data);
        }
    }
    curl_setopt_array($ch, $options);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($body === false || $httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'msg' => $error !== '' ? $error : ('VPN-UI HTTP ' . $httpCode)];
    }
    if ($raw) {
        if (!is_string($body) || trim($body) === '' || stripos($contentType, 'text/html') !== false) {
            return ['ok' => false, 'msg' => 'VPN-UI returned an empty or invalid OpenVPN profile'];
        }
        $json = json_decode($body, true);
        if (is_array($json) && array_key_exists('success', $json)) {
            return ['ok' => false, 'msg' => (string) ($json['msg'] ?? 'VPN-UI did not return an OpenVPN profile')];
        }
        return ['ok' => true, 'raw' => $body];
    }

    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded) || empty($decoded['success'])) {
        return ['ok' => false, 'msg' => (string) ($decoded['msg'] ?? 'Invalid VPN-UI API response')];
    }
    return ['ok' => true, 'data' => $decoded['obj'] ?? null, 'response' => $decoded];
}

function yazidVpnUiInbound(array $session, int $inboundId): array
{
    $result = yazidVpnUiRequest($session, 'GET', '/panel/api/inbounds/list');
    if (empty($result['ok']) || !is_array($result['data'])) {
        return ['ok' => false, 'msg' => $result['msg'] ?? 'Could not list VPN-UI inbounds'];
    }
    foreach ($result['data'] as $inbound) {
        if ((int) ($inbound['id'] ?? 0) !== $inboundId) {
            continue;
        }
        $settings = $inbound['settings'] ?? [];
        if (is_string($settings)) {
            $settings = json_decode($settings, true) ?: [];
        }
        $inbound['settings'] = is_array($settings) ? $settings : [];
        return ['ok' => true, 'inbound' => $inbound];
    }
    return ['ok' => false, 'msg' => 'VPN-UI inbound ID ' . $inboundId . ' was not found or is not accessible'];
}

function yazidVpnUiFindClient(array $inbound, string $username): array
{
    foreach (($inbound['settings']['clients'] ?? []) as $client) {
        if (!is_array($client)) {
            continue;
        }
        if ((string) ($client['id'] ?? '') === $username || (string) ($client['email'] ?? '') === $username) {
            return $client;
        }
    }
    return [];
}

function yazidVpnUiOpenVpnProfile(array $session, array $inbound, ?string $preferredProtocol = null): array
{
    $inboundId = (int) ($inbound['id'] ?? 0);
    $settings = $inbound['settings'] ?? [];
    $enabled = [];
    if (!array_key_exists('udpEnable', $settings) || !empty($settings['udpEnable'])) $enabled[] = 'udp';
    if (!array_key_exists('tcpEnable', $settings) || !empty($settings['tcpEnable'])) $enabled[] = 'tcp';
    if ($preferredProtocol !== null) {
        $preferredProtocol = strtolower($preferredProtocol);
        if (!in_array($preferredProtocol, ['udp', 'tcp'], true) || !in_array($preferredProtocol, $enabled, true)) {
            return ['ok' => false, 'msg' => 'در این Inbound پروتکل انتخاب‌شده فعال نیست.'];
        }
        $protocols = [$preferredProtocol];
    } else {
        $protocols = $enabled;
    }
    foreach ($protocols as $protocol) {
        $result = yazidVpnUiRequest($session, 'GET', '/panel/api/inbounds/' . $inboundId . '/ovpn/' . $protocol, [], true);
        if (!empty($result['ok'])) {
            $result['protocol'] = $protocol;
            return $result;
        }
    }
    return ['ok' => false, 'msg' => 'Could not download the requested OpenVPN profile from VPN-UI'];
}
