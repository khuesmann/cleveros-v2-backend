#!/usr/bin/env bash
# Usage: ./check-domain.sh <name> [name2 name3 ...]
# Checks .de and .com availability via official RDAP registries + DNS fallback.

set -euo pipefail

TLDS=("de" "com" "io" "app")

check_rdap() {
  local domain="$1"
  local tld="${domain##*.}"
  local status

  case "$tld" in
    de)  url="https://rdap.denic.de/domain/${domain}" ;;
    com) url="https://rdap.verisign.com/com/v1/domain/${domain}" ;;
    io)  url="https://rdap.nic.io/domain/${domain}" ;;
    app) url="https://rdap.nic.google/v1/domain/${domain}" ;;
    *)   echo "UNKNOWN_TLD"; return ;;
  esac

  status=$(curl -s -o /dev/null -w "%{http_code}" --max-time 5 "$url" 2>/dev/null)

  case "$status" in
    404) echo "FREE" ;;
    200) echo "TAKEN" ;;
    *)   echo "UNKNOWN($status)" ;;
  esac
}

check_dns() {
  local domain="$1"
  local ns a
  ns=$(dig +short NS "$domain" 2>/dev/null | head -1)
  a=$(dig +short A "$domain" 2>/dev/null | head -1)
  if [ -n "$ns" ] || [ -n "$a" ]; then
    echo "DNS:${ns:-$a}"
  else
    echo "NO_DNS"
  fi
}

print_row() {
  local name="$1"
  printf "\n  %-20s" "$name"

  local all_free=true
  local results=()

  for tld in "${TLDS[@]}"; do
    domain="${name}.${tld}"
    rdap=$(check_rdap "$domain")
    dns=$(check_dns "$domain")

    if [ "$rdap" = "FREE" ]; then
      results+=($'\033[32m'"✓ .${tld}"$'\033[0m')
    elif [ "$rdap" = "TAKEN" ]; then
      all_free=false
      results+=($'\033[31m'"✗ .${tld}"$'\033[0m')
    else
      # RDAP inconclusive — fall back to DNS
      if [ "$dns" = "NO_DNS" ]; then
        results+=($'\033[33m'"? .${tld}"$'\033[0m')
      else
        all_free=false
        results+=($'\033[31m'"✗ .${tld} (dns)"$'\033[0m')
      fi
    fi
  done

  for r in "${results[@]}"; do printf "  %s" "$r"; done

  if $all_free; then
    printf $'  \033[1m← all free\033[0m'
  fi
}

if [ $# -eq 0 ]; then
  echo "Usage: $0 <name> [name2 name3 ...]"
  echo "Example: $0 chargflow chargline chargvault"
  exit 1
fi

echo ""
echo "Checking domain availability..."
echo "  (✓ = free  ✗ = taken  ? = uncertain)"
echo "  ─────────────────────────────────────────────────"

for name in "$@"; do
  print_row "$name"
done

echo ""
echo ""
