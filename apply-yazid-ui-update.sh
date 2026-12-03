#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="${YAZID_APP_DIR:-/var/www/html/mirzaprobotconfig}"
BRANCH="main"
BASE="https://raw.githubusercontent.com/mimi12356mimi-sudo/YAZID-VPN-SUITE/${BRANCH}"
FILES=(
  "index.php"
  "admin.php"
  "app/index.php"
  "api/miniapp.php"
  "app/js/yazid-app.js"
  "function.php"
  "keyboard.php"
  "botapi.php"
  "db/tables/config.php"
  "panel/inc/layout_head.php"
  "panel/css/yazid.css"
  "panel/button_styles.php"
  "panel/premium_emojis.php"
  "panel/card_payment.php"
  "panel/appearance.php"
  "panel/bot_factory.php"
  "panel/factory_customizations.php"
  "lang/fa.php"
  "lang/en.php"
  "lang/ru.php"
  "lang/zh.php"
)

if [[ ! -f "${APP_DIR}/config.php" || ! -d "${APP_DIR}/panel" ]]; then
  echo "ERROR: YAZID app not found at: ${APP_DIR}"
  echo "Set YAZID_APP_DIR=/your/app/path and retry."
  exit 1
fi
command -v curl >/dev/null || { echo "ERROR: curl is required"; exit 1; }
command -v php >/dev/null || { echo "ERROR: PHP CLI is required"; exit 1; }

STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="/root/yazid-ui-backup-${STAMP}"
TMP="$(mktemp -d)"
mkdir -p "${BACKUP}"
cleanup(){ rm -rf "${TMP}"; }
trap cleanup EXIT

echo "===== DOWNLOAD + PHP VALIDATION ====="
for file in "${FILES[@]}"; do
  mkdir -p "${TMP}/$(dirname "$file")"
  curl -fsSL --retry 3 --connect-timeout 10 "${BASE}/${file}" -o "${TMP}/${file}"
  if [[ "$file" == *.php ]]; then php -l "${TMP}/${file}" >/dev/null; fi
  if [[ "$file" == *.js ]] && command -v node >/dev/null 2>&1; then node --check "${TMP}/${file}" >/dev/null; fi
  echo "OK  ${file}"
done

echo
echo "===== BACKUP CURRENT FILES ====="
for file in "${FILES[@]}"; do
  if [[ -f "${APP_DIR}/${file}" ]]; then
    mkdir -p "${BACKUP}/$(dirname "$file")"
    cp -a "${APP_DIR}/${file}" "${BACKUP}/${file}"
  fi
done

restore_backup(){
  echo "ERROR: update failed; restoring previous files..."
  for file in "${FILES[@]}"; do
    if [[ -f "${BACKUP}/${file}" ]]; then
      install -D -m 0644 "${BACKUP}/${file}" "${APP_DIR}/${file}"
    else
      rm -f "${APP_DIR}/${file}"
    fi
  done
}
trap 'restore_backup; cleanup' ERR

echo
echo "===== APPLY FILES ====="
for file in "${FILES[@]}"; do
  install -D -m 0644 "${TMP}/${file}" "${APP_DIR}/${file}"
  echo "UPDATED  ${file}"
done

echo
echo "===== FINAL PHP VALIDATION ====="
for file in "${FILES[@]}"; do
  if [[ "$file" == *.php ]]; then php -l "${APP_DIR}/${file}"; fi
  if [[ "$file" == *.js ]] && command -v node >/dev/null 2>&1; then node --check "${APP_DIR}/${file}"; fi
done

trap cleanup EXIT
echo
echo "YAZID UI UPDATE COMPLETE"
echo "Backup: ${BACKUP}"
echo "Open panel pages: appearance.php and premium_emojis.php"
