#!/usr/bin/env bash
# Instala (o actualiza) el cron de Laravel schedule:run para Inventario.
# Uso:
#   sudo bash scripts/register-alertas-cron.sh
#   sudo bash scripts/register-alertas-cron.sh /var/www/inventario www-data
#   sudo bash scripts/register-alertas-cron.sh /var/www/inventario www-data --remove

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DEFAULT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

PROJECT_ROOT="${1:-$DEFAULT_ROOT}"
CRON_USER="${2:-www-data}"
ACTION="${3:-}"

if [[ "${PROJECT_ROOT}" == "--remove" ]]; then
  ACTION="--remove"
  PROJECT_ROOT="$DEFAULT_ROOT"
fi

if [[ "${CRON_USER}" == "--remove" ]]; then
  ACTION="--remove"
  CRON_USER="www-data"
fi

ARTISAN="${PROJECT_ROOT}/artisan"
MARKER="# inventario-induma-schedule"

if [[ ! -f "${ARTISAN}" ]]; then
  echo "No se encontró artisan en: ${PROJECT_ROOT}" >&2
  exit 1
fi

PHP_BIN="$(command -v php || true)"
if [[ -z "${PHP_BIN}" ]]; then
  echo "php no está en el PATH." >&2
  exit 1
fi

CRON_LINE="* * * * * cd ${PROJECT_ROOT} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1 ${MARKER}"

existing="$(crontab -u "${CRON_USER}" -l 2>/dev/null || true)"
filtered="$(printf '%s\n' "${existing}" | grep -v "${MARKER}" || true)"

if [[ "${ACTION}" == "--remove" ]]; then
  if [[ -z "${filtered}" ]]; then
    crontab -u "${CRON_USER}" -r 2>/dev/null || true
  else
    printf '%s\n' "${filtered}" | crontab -u "${CRON_USER}" -
  fi
  echo "Cron de Inventario eliminado para ${CRON_USER}."
  exit 0
fi

{
  [[ -n "${filtered}" ]] && printf '%s\n' "${filtered}"
  printf '%s\n' "${CRON_LINE}"
} | crontab -u "${CRON_USER}" -

echo "OK. Cron instalado para ${CRON_USER}:"
echo "  ${CRON_LINE}"
echo "Verifique con: sudo crontab -u ${CRON_USER} -l"
echo "               sudo -u ${CRON_USER} ${PHP_BIN} ${ARTISAN} schedule:list"
