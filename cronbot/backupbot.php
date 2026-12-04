<?php
declare(strict_types=1);
chdir(__DIR__);
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/function.php';
require_once dirname(__DIR__) . '/botapi.php';
require_once __DIR__ . '/secure_backup_lib.php';

$setting = config_all('setting');
$sent = yazid_secure_backup_send('YAZID full daily backup', 'scheduled 24-hour backup');
if (!$sent) {
    error_log('YAZID daily backup did not complete successfully.');
}
