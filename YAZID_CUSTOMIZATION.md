# YAZID VPN customization status

This document tracks the YAZID-specific work separately from the upstream Mirza feature set. The upstream copyright and AGPL-3.0-or-later license notices must remain intact.

## Implemented in this branch

- [x] Add the YAZID signature web-panel theme: deep navy surfaces, neon violet and ice-blue gradients, refined cards, navigation, responsive spacing, and glow accents; it is the default theme for fresh browser sessions.
- [x] Replace the Telegram administrator menu layout with a branded YAZID CONTROL CENTER, grouped management actions, and clearer icon-led navigation while retaining the existing callback actions.

- [x] Keep the upstream Mirza source and its existing panel/payment integrations.
- [x] Provide a complete Telegram-native text editor for all bot-facing string entries across the language catalogue, grouped by section with search, pagination, changed-only filtering, per-language selection, and reset-to-default.
- [x] Keep the web text editor and Telegram text editor synchronized through the same database override map; source language files remain untouched and legacy override files are still loaded as a baseline.
- [x] Retain Telegram custom-emoji handling and its fallback path.
- [x] Retain Telegram's supported button styles: primary, success, danger.
- [x] Add a live-discovered button catalog and a web admin page to assign blue/green/red styles independently to each reply or inline button; Telegram's default style can be restored per button.
- [x] Keep button style rules separate by callback action, URL, Web App URL, or reply-keyboard label; no single global color is forced across all buttons.
- [x] Let admins paste Premium custom emoji directly from Telegram's emoji panel; convert Telegram's UTF-16 custom-emoji entities into safe editable HTML tags without requiring manual IDs.
- [x] Support Telegram custom-emoji tags in messages and both reply and inline keyboard icons, converting button tags to `icon_custom_emoji_id` using Bot API 9.4 support.
- [x] Expand the text override editor to include admin bot messages as well as customer messages, and document Premium custom-emoji syntax.
- [x] Separate post-purchase delivery: receipt first, each direct config in its own message, and the subscription URL in its own message.
- [x] Keep WireGuard file delivery in its dedicated .conf document flow.
- [x] Apply YAZID branding to the installer header/messages and admin panel title/sidebar mark.
- [x] Split native `wireguard://` links from regular Xray/VLESS direct-config messages in the X-UI Single driver; pass WireGuard links only to the dedicated `.conf` delivery handler.
- [x] Add a dedicated Agent reports forum topic, created and synchronized with the other report topics.
- [x] Route agent approval, rejection, removal, type changes, and expiry events into that topic with Persian, English, Russian, and Chinese text.
- [x] Make child bot schema initialization strict for both tables and indexes; failures now return the underlying schema error instead of silently continuing.
- [x] Resolve the PHP CLI executable from `PHP_BINDIR` with standard CLI fallbacks instead of hard-coding PHP 8.5.
- [x] Provision the bot-factory lifecycle table during helper installation and verify that the `www-data` account can execute the root helper and reach the parent database.
- [x] Add a GitHub Actions integration job that initializes a fresh child schema against a real MySQL 8.4 service and verifies tables, indexes, owner seed, and webhook secret.

## Telegram platform constraints

Telegram button background styles are limited to primary (blue), success (green), and danger (red); arbitrary HEX colors cannot be applied to native Telegram buttons. Bot API 9.4 supports both button styles and custom-emoji icons on reply and inline keyboards. Custom emoji in messages and button icons require the bot owner's active Telegram Premium subscription or a Fragment-purchased additional bot username. Clients that do not support the fields may render a fallback.

## Remaining implementation plan

1. Complete a live Telegram regression pass through every customer, admin, reseller, payment, support, and Mini App flow. The runtime catalog discovers every reply/inline button when it is sent; each flow still needs to be exercised at least once to populate and verify the full catalog.
2. Add safe HTML/custom-emoji preview and a guided custom-emoji picker to the text editor; all language text groups are now included except the web admin panel's own interface labels.
3. Add a dedicated YAZID branding/settings section for logo, support link, bot identity, default messages, and delivery preferences.
4. Add per-panel delivery controls for direct configs, subscription URL, QR images, and WireGuard files. Verify whether each panel can provide protocol-filtered subscription URLs; direct-link separation alone does not guarantee a mixed subscription URL excludes WireGuard. Keep direct configs and subscription links separate by default.
5. Improve config-creation diagnostics: capture panel response/error context, show a safe admin report, and never expose credentials, private keys, or tokens to customers or logs.
6. Expand regression tests for panel drivers, delivery combinations, message templates, and Telegram markup. Current CI integration coverage now checks the full bot text catalogue, recursive and legacy override migration/reset, direct Premium emoji entity conversion, Premium icons on both keyboard types, and independent reply/inline button styles; run the full suite before production deployment.
7. Review backup/restore, access control, CSRF, webhook security, and upgrade compatibility before release.
8. Run a real Telegram BotFather end-to-end test for child-bot creation, webhook delivery, pause/resume, and deletion; CI cannot hold a real bot token or prove Telegram network reachability.
9. Add integration coverage for Mini App purchase/payment flows and the agent bot's Premium/custom-emoji delivery behavior; current CI verifies syntax and isolated child database initialization, not the full Telegram commerce lifecycle.

## Delivery behavior

The purchase summary is sent independently. When direct-config delivery is enabled, each non-empty returned config is sent as a separate message. When subscription delivery is enabled, the subscription URL is sent in another message. The legacy {config}, {links}, and {links2} placeholders are intentionally blank in the purchase summary to prevent accidental concatenation. WireGuard remains a separate native .conf document flow.

## Safety and release notes

- The full text-editor, Premium-button, and fresh-install fixes are merged into `dev/yazid-customization`; PHP lint, installer validation, and MySQL 8.4 integration checks passed. Live Telegram/BotFather and Mini App purchase checks still require a real bot token before production rollout.
- Do not commit bot tokens, database credentials, private keys, real user configs, or backups.
- Preserve upstream notices and comply with AGPL-3.0-or-later when distributing modified versions.


## December 2026 UI and emoji controls

- [x] Add a web-based global Premium emoji mapping page at `panel/premium_emojis.php`: map a normal fallback emoji to a numeric Telegram custom-emoji ID.
- [x] Apply those mappings centrally to HTML-formatted outgoing message text and captions; preserve explicitly authored `<tg-emoji>` tags and leave non-HTML payloads unchanged.
- [x] Add a web-panel appearance editor at `panel/appearance.php` for background, surfaces, accent, secondary accent, text, border, success, and danger colors.
- [x] Apply the saved palette across the web panel themes. Native Telegram button colors remain limited to Telegram's supported styles.
- [x] Remove the legacy Premium button-icon entry from the Telegram admin menu; global emoji mappings are managed from the web panel instead.
- [x] Change the fresh-install customer menu order and safely migrate only the untouched previous default menu; custom user keyboard layouts are preserved.
- [x] Keep separate subscription-link and individual-config delivery buttons after successful test-account creation and purchase where the selected server supports each item.

The global emoji map requires a real Telegram custom-emoji ID and applies to messages/captions sent with HTML parse mode. Plain-text/Markdown messages and Telegram's native button labels are not rewritten by this map. The web appearance editor changes the web panel palette; it cannot assign arbitrary HEX colors to Telegram buttons.


## Next release: Mini App, invoice IDs, and Telegram UI

- [x] Mini App document title and visible brand are exactly **YAZID**; its independent version is read from `app/version`.
- [x] The bot About screen reads the bot version from the root `version` file and Mini App version from `app/version`, and includes the Mirza upstream attribution and YAZID notice/support text.
- [x] The Persian payment-gateway management intro is `مدیریت درگاه ها`; the YAZID legal/about notice remains in the About screen, not the gateway settings page.
- [x] The default customer inline menu and YAZID administrator control center use Telegram's supported blue `primary` button style. Telegram does not support custom background colors on native reply-keyboard buttons.
- [x] Payment order IDs are generated as random numeric invoice codes and linked to the corresponding user/order. Migration `018_payment_order_unique.php` adds a database-enforced unique index to close concurrent allocation races without rewriting legacy payment IDs. If duplicate legacy IDs are detected, the migration logs and skips the index rather than modifying historical payment records.
- [x] Add a one-command wrapper for fresh VPS installation at `scripts/install-new-vps.sh`; it downloads and syntax-checks the official suite installer before launching it.

Fresh VPS command:

```bash
curl -fsSL "https://raw.githubusercontent.com/mimi12356mimi-sudo/YAZID-VPN-SUITE/main/scripts/install-new-vps.sh" -o /root/yazid-vps.sh
bash -n /root/yazid-vps.sh && bash /root/yazid-vps.sh
```

A live Telegram payment/Mini App regression still requires a real bot token and configured payment provider. The new payment uniqueness migration is applied by the existing `table.php` database initialization step during installation.


## Wallet deposits forum topic

- [x] Create and persist a dedicated main report-group forum topic named exactly `گزارش رسید` using the existing `syncReportTopics()` setup flow. Existing topic IDs are retained and renamed; missing topics are created automatically when `table.php` runs.
- [x] Route pending manual payment receipts (card-to-card and offline/crypto receipt submissions) to `depositreport` in the report group while retaining the private admin messages and their approve/reject controls.
- [x] Route receipt approval/rejection outcome reports and successful wallet top-up reports (Telegram Stars, Zarinpal, Aqayepardakht, IranPay, AbanGateway, NowPayments, Plisio, and Variza callbacks) to the `گزارش رسید` topic instead of mixing them into the general financial topic.
- [x] Give internal admin navigation buttons distinct YAZID-branded labels for the management home and previous-step actions.
- [x] Keep the existing general financial topic and its stored ID intact for compatibility.
