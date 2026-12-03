<div align="center">

# 🚀 YAZID VPN

### YAZID-branded Telegram VPN sales and management platform, powered by the Mirza codebase.

> **YAZID VPN customization branch** — this repository preserves the upstream Mirza project and its AGPL-3.0-or-later license while adding YAZID-specific behavior. The upstream project and its authors remain credited below.

## YAZID customization

- Separate delivery: the purchase receipt, each direct configuration, and the subscription URL are sent as distinct Telegram messages.
- Premium custom emoji support is retained through Telegram's supported message entities and button icon fields, with a plain-emoji fallback when Telegram rejects custom emoji.
- Every discovered Reply and Inline button can be styled independently from the web admin panel using Telegram's blue (primary), green (success), or red (danger) styles. Arbitrary HEX button colors are not supported by Telegram.
- Premium emoji tags are accepted in bot text and product names; button labels are converted to Telegram's native custom-emoji icon field when supported.
- The web admin panel ships with a dedicated YAZID signature theme (neon violet + ice blue), and the Telegram admin menu uses the branded YAZID CONTROL CENTER layout.
- The admin text editor supports per-language overrides without modifying the upstream language files.

See [YAZID customization notes](YAZID_CUSTOMIZATION.md) for implementation status and planned work.


<p>
  <a href="https://t.me/YazidSup">
    <img src="https://img.shields.io/badge/YAZID-Support-2CA5E0?style=for-the-badge&logo=telegram&logoColor=white" alt="Telegram Channel"/>
  </a>
  <a href="https://t.me/mirzapanelgroup">
    <img src="https://img.shields.io/badge/Telegram-Group-229ED9?style=for-the-badge&logo=telegram&logoColor=white" alt="Telegram Group"/>
  </a>
  <a href="https://mirzabot.com/docs/">
    <img src="https://img.shields.io/badge/Docs-mirzabot.com-38BDF8?style=for-the-badge&logo=readthedocs&logoColor=white" alt="Documentation"/>
  </a>
</p>

<p>
  <a href="https://github.com/mahdiMGF2/mirzabot/stargazers">
    <img src="https://img.shields.io/github/stars/mahdiMGF2/mirzabot?style=flat-square&color=f5c518" alt="Stars"/>
  </a>
  <a href="https://github.com/mahdiMGF2/mirzabot/network/members">
    <img src="https://img.shields.io/github/forks/mahdiMGF2/mirzabot?style=flat-square" alt="Forks"/>
  </a>
  <a href="https://github.com/mahdiMGF2/mirzabot/issues">
    <img src="https://img.shields.io/github/issues/mahdiMGF2/mirzabot?style=flat-square" alt="Issues"/>
  </a>
  <a href="https://github.com/mahdiMGF2/mirzabot/blob/main/LICENSE">
    <img src="https://img.shields.io/github/license/mahdiMGF2/mirzabot?style=flat-square" alt="License"/>
  </a>
  <img src="https://img.shields.io/badge/PHP-8.4.27%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.4.27+"/>
</p>

</div>

---

## 📚 Contents

- [Overview](#-overview)
- [Documentation](#-documentation)
- [Supported Panels](#-supported-panels)
- [Payment Gateways](#-payment-gateways)
- [Features](#️-features)
- [Installation](#-installation)
- [Command Line](#-command-line)
- [Free vs. Pro](#-free-vs-pro)
- [Languages](#-languages)
- [Support the Project](#-support-the-project)
- [Contributors](#-contributors)

---

## ✨ Overview

**YAZID VPN** is a YAZID-branded Telegram VPN sales and management platform based on the upstream Mirza codebase. It automates purchases, payments, configuration creation and service management.

It connects to supported VPN panels, creates configurations, accepts supported payment methods, and includes a **Telegram Mini App** and **web admin panel**.

---

## 📖 Documentation

The full manual is at **[mirzabot.com/docs](https://mirzabot.com/docs/)**: 61 pages in **Persian (فارسی)**. Every menu is documented with the steps the bot asks for, what each field accepts, and the errors you can get.

| Section | What it covers |
|---------|----------------|
| **شروع** (Getting started) | Requirements, server and shared-host install, CLI, updating and removing |
| **ساختار** (Structure) | Repository layout, database tables, which file does what |
| **پنل‌ها** (Panels) | Adding each panel type, protocols and inbounds, manual configs, nodes |
| **فروشگاه** (Shop) | Products, categories, trial accounts, On-Hold, bulk purchase, manual sale, renewals |
| **پرداخت** (Payments) | Card-to-card, online and crypto gateways, wallet and refunds |
| **مدیریت** (Administration) | Admin roles, feature switches, report channel, texts, forced join, web panel |
| **رشد و بازاریابی** (Growth) | Referrals, cashback, discount and gift codes, lottery, reseller system |
| **نگهداری** (Operations) | Cron jobs, backup and restore, security checklist, troubleshooting |

---

## 🧩 Supported Panels

| | |
|---|---|
| Marzban | Pasarguard |
| Marzneshin | 3x-ui (Sanaei) |
| Hiddify | Rebecca |
| Nexora | WGDashboard (WireGuard) |
| WG-Mate | MikroTik |
| IBSng | Mirza Agent |
| Manual sale | |

---

## 💳 Payment Gateways

| Gateway | Type |
|---------|------|
| Card-to-card | Manual (receipt + admin approval) |
| Variza | Automated card-to-card |
| AbanGateway | Automated card-to-card |
| Zarinpal | Online gateway |
| Aqayepardakht | Online gateway |
| IranPay | Online gateway |
| NOWPayments | Crypto |
| Plisio | Crypto |
| CubePay | Crypto |
| Offline crypto | Manual (admin approval) |
| Telegram Stars | Telegram |

---

## ⚙️ Features

**Sales**
- Automated config creation for every purchase, with QR codes
- Trial accounts, bulk purchase and On-Hold services
- Renewal, extra volume, extra time and location change

**Customers**
- Telegram Mini App
- Wallet, purchase history and service management
- Support, FAQ and tutorials
- Phone verification and forced channel join

**Growth**
- Referrals, cashback, discount and gift codes
- Lottery and wheel of fortune
- Agent / reseller system with their own bots

**Administration**
- Web admin panel in four languages
- Multiple admins with roles
- Editable bot texts and username formats
- Automatic backups, expiry reminders and reports

---

## 🚀 Installation

### Requirements

| | |
|---|---|
| **Server** | A clean Ubuntu 22.04 / 24.04 / 26.04 or Debian 12 / 13 |
| **Domain** | A domain pointed to the server's IP |
| **Stack** | PHP 8.5.12+ (or 8.4.27+), Apache, MySQL / MariaDB and SSL, installed by the script |

> 💡 Start from a fresh server with no web server, database or panel on it.

### Install, update, remove

Run this as **root** on a fresh supported server:

```bash
curl -fsSL "https://raw.githubusercontent.com/mimi12356mimi-sudo/YAZID-VPN-SUITE/main/scripts/install-new-vps.sh" -o /root/yazid-vps.sh
bash -n /root/yazid-vps.sh && bash /root/yazid-vps.sh
```

The wrapper verifies the official installer syntax, then launches the current `main` installer. Database migrations (including globally unique payment invoice numbers) run during table initialization.

The installer downloads its current version from the YAZID repository, then installs the management command as `yazid`. Open the YAZID menu at any time with:

```bash
yazid
```

The legacy `mirza` command is retained as a compatibility alias only. The installer, menu and management commands are branded YAZID VPN.

---

## 💻 Command Line

The menu items can also run directly, which is handy for scripts.

| Command | What it does |
|---------|--------------|
| `yazid install` | Install YAZID VPN |
| `yazid update` | Update YAZID VPN |
| `yazid remove` | Remove YAZID VPN and its services |
| `yazid update-php` | Upgrade PHP to the required version |
| `yazid renew` | Renew the SSL certificate |
| `yazid backup` | Back up the database and send it to Telegram |
| `yazid import` | Import a database from an SQL file (beta) |
| `yazid migrate` | Migrate Free → Pro |

| Option | Description |
|--------|-------------|
| `--token` | Telegram bot token |
| `--admin` | Admin chat ID |
| `--domain` | Domain, e.g. `bot.example.com` |
| `--db-user` / `--db-pass` | Database username and password |
| `--version` | A specific release, e.g. `0.9.1` |
| `--channel` | `release`, `beta` or `auto` |
| `-h`, `--help` | Show help |

```bash
yazid install --token 123:ABC --admin 111 --domain bot.example.com --version 0.9.1
yazid update --channel release
yazid update --channel beta  # update from the YAZID customization branch
```

---

## 💎 Free vs. Pro

| | Free | Pro |
|---|:---:|:---:|
| Automated sales and config creation | ✅ | ✅ |
| Trial accounts, wallet and service management | ✅ | ✅ |
| All supported panels and payment gateways | ✅ | ✅ |
| Advanced customization and analytics | — | ✅ |
| Extra management modules | — | ✅ |

📌 **How to buy Pro:** [see on Telegram](https://t.me/mirzaperimium/4)

---

## 🌍 Languages

The bot and the web panel are fully translated into:

🇮🇷 Persian (فارسی) · 🇬🇧 English · 🇷🇺 Russian (Русский) · 🇨🇳 Chinese (中文)

---

## 💵 Support the Project

If Mirza Bot helps your business, you can support its development with a crypto donation:

<a href="https://nowpayments.io/donation/mahdi">
  <img src="https://img.shields.io/badge/Donate-NowPayments-1A1A2E?style=for-the-badge&logo=bitcoin&logoColor=white" alt="Donate"/>
</a>

---

## 👥 Contributors

<a href="https://github.com/mahdiMGF2/mirzabot/graphs/contributors">
  <img src="https://contrib.rocks/image?repo=mahdiMGF2/mirzabot" alt="Contributors"/>
</a>

---

<div align="center">

📖 [Documentation](https://mirzabot.com/docs/) · 💬 [Channel](https://t.me/mirzapanel) · 👥 [Group](https://t.me/mirzapanelgroup) · ⭐ [Star on GitHub](https://github.com/mahdiMGF2/mirzabot)

</div>
