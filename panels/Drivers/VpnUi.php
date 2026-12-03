<?php

class VpnUiPanelDriver extends BasePanelDriver
{
    private function session(array $panel): array
    {
        return yazidVpnUiLogin($panel);
    }

    private function inboundId(array $panel): int
    {
        return (int) ($panel['inboundid'] ?? 0);
    }

    private function loadInbound(array $panel, array $session): array
    {
        $id = $this->inboundId($panel);
        if ($id < 1) {
            return ['ok' => false, 'msg' => 'Set the VPN-UI OpenVPN inbound ID in YAZID panel settings first'];
        }
        $result = yazidVpnUiInbound($session, $id);
        if (empty($result['ok'])) {
            return $result;
        }
        if (($result['inbound']['protocol'] ?? '') !== 'openvpn') {
            return ['ok' => false, 'msg' => 'The configured VPN-UI inbound is not OpenVPN'];
        }
        return $result;
    }

    private function profiles(array $session, array $inbound): array
    {
        $settings = $inbound['settings'] ?? [];
        $profiles = [];
        foreach (['udp', 'tcp'] as $protocol) {
            $enabledKey = $protocol . 'Enable';
            if (array_key_exists($enabledKey, $settings) && empty($settings[$enabledKey])) {
                continue;
            }
            $profile = yazidVpnUiOpenVpnProfile($session, $inbound, $protocol);
            if (!empty($profile['ok']) && !empty($profile['raw'])) {
                $profiles[$protocol] = $profile['raw'];
            }
        }
        return $profiles;
    }

    private function subscriptionUrl(array $panel, string $subId): string
    {
        $base = trim((string) ($panel['linksubx'] ?? ''));
        if ($base === '' || $subId === '') {
            return '';
        }
        return rtrim($base, '/') . '/' . rawurlencode($subId);
    }

    private function clientStats(array $inbound, string $email): array
    {
        foreach (($inbound['clientStats'] ?? []) as $stats) {
            if (is_array($stats) && (string) ($stats['email'] ?? '') === $email) {
                return $stats;
            }
        }
        return [];
    }

    public function create(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $username = trim((string) $vars['usernameC']);
        if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
            return ['status' => 'Unsuccessful', 'msg' => 'OpenVPN username must be 3-64 characters and contain only letters, numbers, dot, underscore or dash'];
        }
        $session = $this->session($panel);
        if (empty($session['ok'])) {
            return ['status' => 'Unsuccessful', 'msg' => $session['msg'] ?? 'VPN-UI login failed'];
        }
        try {
            $loaded = $this->loadInbound($panel, $session);
            if (empty($loaded['ok'])) {
                return ['status' => 'Unsuccessful', 'msg' => $loaded['msg']];
            }
            $inbound = $loaded['inbound'];
            if (yazidVpnUiFindClient($inbound, $username)) {
                return ['status' => 'Unsuccessful', 'msg' => 'This OpenVPN username already exists on the selected inbound'];
            }

            $password = bin2hex(random_bytes(12));
            $client = [
                'id' => $username,
                'password' => $password,
                'email' => $username,
                'enable' => true,
                'limitIp' => 0,
                'totalGB' => max(0, (int) $vars['data_limit']),
                'expiryTime' => !empty($vars['expire']) ? ((int) $vars['expire'] * 1000) : 0,
                'tgId' => (string) ($vars['Data_Config']['from_id'] ?? ''),
                'subId' => bin2hex(random_bytes(8)),
                'comment' => (string) ($vars['note'] ?? ''),
                'reset' => 0,
            ];
            $added = yazidVpnUiRequest($session, 'POST', '/panel/api/inbounds/addClient', [
                'id' => $this->inboundId($panel),
                'settings' => json_encode(['clients' => [$client]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            if (empty($added['ok'])) {
                return ['status' => 'Unsuccessful', 'msg' => $added['msg'] ?? 'VPN-UI could not create the OpenVPN account'];
            }

            $profiles = $this->profiles($session, $inbound);
            if (empty($profiles)) {
                yazidVpnUiRequest($session, 'POST', '/panel/api/inbounds/' . $this->inboundId($panel) . '/delClientByEmail/' . rawurlencode($username));
                return ['status' => 'Unsuccessful', 'msg' => 'هیچ‌کدام از پروفایل‌های UDP/TCP از VPN-UI دریافت نشد؛ حساب ساخته‌شده حذف و Rollback شد.'];
            }
            $defaultProtocol = isset($profiles['udp']) ? 'udp' : 'tcp';

            return [
                'status' => 'successful',
                'username' => $username,
                'password' => $password,
                'configs' => ['OpenVPN'],
                'links' => [],
                'wireguard' => [],
                'subscription_url' => $this->subscriptionUrl($panel, (string) $client['subId']),
                'openvpn' => [
                    'content' => $profiles[$defaultProtocol],
                    'protocol' => $defaultProtocol,
                    'profiles' => $profiles,
                    'username' => $username,
                    'password' => $password,
                ],
            ];
        } finally {
            yazidVpnUiLogout($session);
        }
    }

    public function read(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $username = (string) $vars['username'];
        $session = $this->session($panel);
        if (empty($session['ok'])) {
            return ['status' => 'Unsuccessful', 'msg' => $session['msg'] ?? 'VPN-UI login failed'];
        }
        try {
            $loaded = $this->loadInbound($panel, $session);
            if (empty($loaded['ok'])) {
                return ['status' => 'Unsuccessful', 'msg' => $loaded['msg']];
            }
            $inbound = $loaded['inbound'];
            $client = yazidVpnUiFindClient($inbound, $username);
            if (!$client) {
                return ['status' => 'Unsuccessful', 'msg' => 'User not found'];
            }

            $email = (string) ($client['email'] ?? $username);
            $stats = $this->clientStats($inbound, $email);
            $used = max(0, (int) ($stats['up'] ?? 0)) + max(0, (int) ($stats['down'] ?? 0));
            $limit = max(0, (int) ($client['totalGB'] ?? 0));
            $expiryMs = (int) ($client['expiryTime'] ?? 0);
            $expiry = $expiryMs > 0 ? (int) floor($expiryMs / 1000) : 0;
            $enabled = !empty($client['enable']) && (!array_key_exists('enable', $stats) || !empty($stats['enable']));
            $status = $enabled ? 'active' : 'disabled';
            if ($limit > 0 && $used >= $limit) {
                $status = 'limited';
            } elseif ($expiry > 0 && $expiry <= time()) {
                $status = 'expired';
            }

            $profiles = $this->profiles($session, $inbound);
            if (empty($profiles)) {
                return ['status' => 'Unsuccessful', 'msg' => 'Could not download UDP or TCP OpenVPN profile from VPN-UI'];
            }
            $defaultProtocol = isset($profiles['udp']) ? 'udp' : 'tcp';

            $lastOnline = (int) ($stats['lastOnline'] ?? 0);
            if ($lastOnline > 1000000000000) {
                $lastOnline = (int) floor($lastOnline / 1000);
            }
            $onlineAt = $lastOnline > 0 && (time() - $lastOnline) <= 120 ? 'online' : 'offline';

            return [
                'status' => $status,
                'username' => (string) ($client['id'] ?? $username),
                'password' => (string) ($client['password'] ?? ''),
                'data_limit' => $limit,
                'expire' => $expiry,
                'used_traffic' => $used,
                'online_at' => $onlineAt,
                'data_limit_reset' => 'no_reset',
                'links' => [],
                'configs' => ['OpenVPN'],
                'wireguard' => [],
                'subscription_url' => $this->subscriptionUrl($panel, (string) ($client['subId'] ?? '')),
                'openvpn' => [
                    'content' => $profiles[$defaultProtocol],
                    'protocol' => $defaultProtocol,
                    'profiles' => $profiles,
                    'username' => (string) ($client['id'] ?? $username),
                    'password' => (string) ($client['password'] ?? ''),
                ],
            ];
        } finally {
            yazidVpnUiLogout($session);
        }
    }

    public function remove(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $username = (string) $vars['username'];
        $session = $this->session($panel);
        if (empty($session['ok'])) {
            return ['status' => 'Unsuccessful', 'msg' => $session['msg'] ?? 'VPN-UI login failed'];
        }
        try {
            $loaded = $this->loadInbound($panel, $session);
            if (empty($loaded['ok'])) {
                return ['status' => 'Unsuccessful', 'msg' => $loaded['msg']];
            }
            $client = yazidVpnUiFindClient($loaded['inbound'], $username);
            if (!$client) {
                return ['status' => 'Unsuccessful', 'msg' => 'User not found'];
            }
            $email = (string) ($client['email'] ?? $username);
            $removed = yazidVpnUiRequest($session, 'POST', '/panel/api/inbounds/' . $this->inboundId($panel) . '/delClientByEmail/' . rawurlencode($email));
            return !empty($removed['ok'])
                ? ['status' => 'successful', 'username' => $username]
                : ['status' => 'Unsuccessful', 'msg' => $removed['msg'] ?? 'Could not delete OpenVPN account'];
        } finally {
            yazidVpnUiLogout($session);
        }
    }

    public function modify(array $vars)
    {
        $panel = $vars['Get_Data_Panel'];
        $username = (string) $vars['username'];
        $config = is_array($vars['config'] ?? null) ? $vars['config'] : [];
        $session = $this->session($panel);
        if (empty($session['ok'])) {
            return ['status' => false, 'msg' => $session['msg'] ?? 'VPN-UI login failed'];
        }
        try {
            $loaded = $this->loadInbound($panel, $session);
            if (empty($loaded['ok'])) {
                return ['status' => false, 'msg' => $loaded['msg']];
            }
            $client = yazidVpnUiFindClient($loaded['inbound'], $username);
            if (!$client || empty($client['password'])) {
                return ['status' => false, 'msg' => 'OpenVPN account not found or has no password identity'];
            }
            if (array_key_exists('totalGB', $config)) {
                $client['totalGB'] = max(0, (int) $config['totalGB']);
            }
            if (array_key_exists('expiryTime', $config)) {
                $client['expiryTime'] = (int) $config['expiryTime'];
            }
            if (array_key_exists('enable', $config)) {
                $client['enable'] = (bool) $config['enable'];
            }
            $updated = yazidVpnUiRequest($session, 'POST', '/panel/api/inbounds/updateClient/' . rawurlencode((string) $client['password']), [
                'id' => $this->inboundId($panel),
                'settings' => json_encode(['clients' => [$client]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return !empty($updated['ok'])
                ? ['status' => true, 'data' => $updated['data']]
                : ['status' => false, 'msg' => $updated['msg'] ?? 'Could not update OpenVPN account'];
        } finally {
            yazidVpnUiLogout($session);
        }
    }

    public function changeStatus(array $vars)
    {
        $username = (string) $vars['username'];
        $currentlyActive = ($vars['DataUserOut']['status'] ?? '') === 'active';
        return $this->modify([
            'username' => $username,
            'config' => ['enable' => !$currentlyActive],
            'Get_Data_Panel' => $vars['Get_Data_Panel'],
        ]);
    }

    public function resetUsage(array $vars)
    {
        $panel = $vars['panel'];
        $username = (string) $vars['username'];
        $session = $this->session($panel);
        if (empty($session['ok'])) {
            return ['status' => false, 'msg' => $session['msg'] ?? 'VPN-UI login failed'];
        }
        try {
            $loaded = $this->loadInbound($panel, $session);
            if (empty($loaded['ok'])) {
                return ['status' => false, 'msg' => $loaded['msg']];
            }
            $client = yazidVpnUiFindClient($loaded['inbound'], $username);
            if (!$client) {
                return ['status' => false, 'msg' => 'User not found'];
            }
            $email = (string) ($client['email'] ?? $username);
            $reset = yazidVpnUiRequest($session, 'POST', '/panel/api/inbounds/' . $this->inboundId($panel) . '/resetClientTraffic/' . rawurlencode($email));
            return !empty($reset['ok'])
                ? ['status' => true, 'msg' => 'successful']
                : ['status' => false, 'msg' => $reset['msg'] ?? 'Could not reset OpenVPN traffic'];
        } finally {
            yazidVpnUiLogout($session);
        }
    }

    public function extendService(array $vars)
    {
        return $this->modify([
            'username' => (string) $vars['username'],
            'Get_Data_Panel' => $vars['panel'],
            'config' => [
                'totalGB' => (int) $vars['data_limit_new'],
                'expiryTime' => (int) $vars['time_new'] * 1000,
                'enable' => true,
            ],
        ]);
    }

    public function extraVolume(array $vars)
    {
        return $this->modify([
            'username' => (string) $vars['username_account'],
            'Get_Data_Panel' => $vars['panel'],
            'config' => ['totalGB' => (int) $vars['new_limit']],
        ]);
    }

    public function extraTime(array $vars)
    {
        return $this->modify([
            'username' => (string) $vars['username_account'],
            'Get_Data_Panel' => $vars['panel'],
            'config' => ['expiryTime' => (int) $vars['new_limit'] * 1000],
        ]);
    }
}
