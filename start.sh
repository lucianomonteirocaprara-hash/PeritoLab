#!/usr/bin/env bash
PORT="${PORT:-8080}"
DIR="$(cd "$(dirname "$0")" && pwd)"

# Erros só aparecem na tela em desenvolvimento (APP_ENV=dev).
# Em produção ficam no log, sem expor caminho/stack trace ao visitante.
DISPLAY_ERRORS=0
if [ "${APP_ENV:-}" = "dev" ]; then
    DISPLAY_ERRORS=1
fi

exec php \
    -d upload_max_filesize=50M \
    -d post_max_size=55M \
    -d memory_limit=256M \
    -d display_errors="${DISPLAY_ERRORS}" \
    -d log_errors=1 \
    -d error_reporting=E_ALL \
    -S "0.0.0.0:${PORT}" \
    -t "${DIR}/public" \
    "${DIR}/public/index.php"
