#!/usr/bin/env bash
set -Eeuo pipefail

REPO="mimi12356mimi-sudo/YAZID-VPN-SUITE"
INSTALL_URL="https://raw.githubusercontent.com/${REPO}/main/install.sh"
INSTALLER="/root/yazid-install.sh"

if [[ "${EUID}" -ne 0 ]]; then
  echo "Run this installer as root: sudo bash $0" >&2
  exit 1
fi

command -v curl >/dev/null 2>&1 || {
  echo "curl is required. Install it first: apt-get update && apt-get install -y curl" >&2
  exit 1
}

mkdir -p /root
curl --fail --location --silent --show-error --retry 3 --retry-delay 2 "$INSTALL_URL" -o "$INSTALLER"
chmod 700 "$INSTALLER"
bash -n "$INSTALLER"
echo "Starting the official YAZID VPN SUITE installer..."
exec bash "$INSTALLER" "$@"
