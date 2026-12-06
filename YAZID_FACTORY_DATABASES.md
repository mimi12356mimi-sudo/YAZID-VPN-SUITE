# YAZID isolated bot database provisioning

Each child bot receives its own MySQL database and dedicated MySQL account. The main application's MySQL credentials are never copied into child configurations.

## Fresh VPS setup

The main `install.sh` installs the helper automatically after creating `config.php` and initializing the parent database schema. For an existing installation or a manual repair, run this once as root:

```bash
bash /var/www/html/mirzaprobotconfig/panel/install_factory_db_helper.sh /var/www/html/mirzaprobotconfig
```

The installer requires Ubuntu/Debian's root-only `/etc/mysql/debian.cnf` client credentials, verifies socket access, installs a root-owned helper, and grants `www-data` permission to invoke only that helper with JSON on stdin. The system MySQL password is not placed in PHP, child configs, or Git.

Per child bot:
- Database: `yazid_bot_<telegram_bot_id>`
- MySQL account: `yzb_<telegram_bot_id>@localhost`
- Password: random 256-bit hex value stored only in that child's `config.php`
- Grants: limited to that child's database.

The helper requires a matching `provisioning` or `deleting` row in the main `yazid_bot_instances` table before creating or dropping resources. It rejects pre-existing database/user names and only rolls back resources created by the current invocation.

The child initializer creates current schema tables without running legacy table renames/migrations or setting a temporary webhook. Old factory entries using the former shared-DB layout are deliberately refused by automatic deletion.


## Standalone customer bot provisioning

The reseller factory function `ybf_create()` provisions a reseller bot from `vpnbot/Default`; it is not used for customer-owned standalone YAZID bots.

The standalone provisioner is `panel/factory_standalone_lib.php` and creates a separate runtime under `bots/y<telegram_bot_id>`, with its own `yazid_bot_<telegram_bot_id>` database and restricted MySQL account. It uses `panel/factory_child_init.php` to initialize the current schema, copies only approved presentation settings (including `premium_emoji_map` and `panel_appearance`), and configures a child-specific webhook.

The private customer Factory bridge is `panel/factory_bridge.php`. It requires HTTPS and the PHP runtime environment variable `YAZID_FACTORY_BRIDGE_SECRET` (at least 32 characters). Requests use HMAC-SHA256 with timestamp and idempotency headers. Configure the exact same secret as `SUITE_BRIDGE_SHARED_SECRET` in the Python Factory service. Never put this secret in Git, a URL, or browser JavaScript.

The first bridge release supports provisioning only. Pause/resume, backup/restore, delete, status synchronization, and owner-side controls must be added and tested before production service.
