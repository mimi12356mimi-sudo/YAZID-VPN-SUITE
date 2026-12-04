<?php
declare(strict_types=1);

/**
 * Emergency backup for an agent bot. Uses the shared encrypted full-instance
 * archive so the group never receives clear-text tokens or customer records.
 */
function yazidAgentBotSendRecoveryBackup(array $bot, string $reason = 'health failure'): bool
{
    require_once __DIR__ . '/secure_backup_lib.php';
    $idUser = (string)($bot['id_user'] ?? '');
    $username = preg_replace('/[^A-Za-z0-9_]/', '', (string)($bot['username'] ?? 'agent'));
    if ($idUser === '' || $username === '') return false;
    $folder = dirname(__DIR__) . '/vpnbot/' . $idUser . $username;
    return yazid_secure_backup_send(
        'YAZID emergency agent backup @' . $username,
        $reason,
        is_dir($folder) ? [$folder] : []
    );
}
