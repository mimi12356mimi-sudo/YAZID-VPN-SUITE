#!/usr/bin/env bash
set -Eeuo pipefail

REPO="mimi12356mimi-sudo/YAZID-VPN-SUITE"
INSTALL_URL="https://raw.githubusercontent.com/${REPO}/main/install.sh"
INSTALLER="/root/yazid-install.sh"
TEMP_FILE="${INSTALLER}.download"

NEON=$'\\033[1;96m'
VIOLET=$'\\033[1;35m'
WHITE=$'\\033[1;97m'
MUTED=$'\\033[0;37m'
GREEN=$'\\033[1;32m'
RED=$'\\033[1;31m'
RESET=$'\\033[0m'

draw_header() {
  clear 2>/dev/null || true
  printf '\\n'
  printf '  %b╔═╗%b  %bY A Z I D%b  %bV P N   S U I T E%b\\n' "$VIOLET" "$RESET" "$WHITE" "$RESET" "$NEON" "$RESET"
  printf '  %bN E O N   B O O T S T R A P%b\\n' "$MUTED" "$RESET"
  printf '  %b━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━%b\\n\\n' "$VIOLET" "$RESET"
}

fail() {
  printf '  %b✖ %s%b\\n' "$RED" "$1" "$RESET" >&2
  exit 1
}

draw_header
if [[ "${EUID}" -ne 0 ]]; then
  fail "Run as root: sudo bash $0"
fi

printf '  %b01%b  Checking server access...\\n' "$NEON" "$RESET"
command -v curl >/dev/null 2>&1 || fail "curl is required. Install it with apt-get install -y curl."
mkdir -p /root

printf '  %b02%b  Downloading the official YAZID installer...\\n' "$NEON" "$RESET"
rm -f "$TEMP_FILE"
curl --fail --location --silent --show-error --retry 3 --retry-delay 2 --connect-timeout 10 "$INSTALL_URL" -o "$TEMP_FILE" \
  || fail "Could not download the installer. Check DNS and network access."

printf '  %b03%b  Verifying installer integrity and syntax...\\n' "$NEON" "$RESET"
[[ -s "$TEMP_FILE" ]] || fail "The downloaded installer is empty."
head -n 1 "$TEMP_FILE" | grep -q '^#!/bin/bash' || fail "The downloaded file is not a valid Bash installer."
grep -q 'process_arguments' "$TEMP_FILE" || fail "Installer validation failed."
bash -n "$TEMP_FILE" || fail "Installer syntax validation failed."

install -m 0700 "$TEMP_FILE" "$INSTALLER" || fail "Could not save the verified installer."
rm -f "$TEMP_FILE"

printf '  %b✔ YAZID bootstrap verified. Launching setup...%b\\n\\n' "$GREEN" "$RESET"
exec bash "$INSTALLER" "$@"
