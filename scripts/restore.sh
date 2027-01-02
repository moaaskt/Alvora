#!/usr/bin/env bash
# Fase 13 — restore do backup gerado por scripts/backup.sh.
#
# Uso:
#   ./scripts/restore.sh backups/alvora-YYYYMMDD-HHMMSS [diretorio-storage]
#
# Restaura o dump no banco apontado por DB_* (DESTRÓI o conteúdo atual
# desse banco — confira o alvo antes) e extrai o storage no destino
# (padrão: storage/). Depois do restore, a APP_KEY custodiada separada
# precisa ser a mesma do ambiente de origem, senão chave Pix e sessões
# não abrem (ver docs/OPERACAO.md).
set -euo pipefail

BACKUP_DIR="${1:?Informe o diretório do backup}"
STORAGE_DEST="${2:-storage}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-alvora}"
DB_USERNAME="${DB_USERNAME:-alvora}"

echo "==> Conferindo integridade (sha256)"
(cd "${BACKUP_DIR}" && sha256sum -c <(grep -E '^[0-9a-f]{64} ' MANIFEST.txt))

echo "==> Restaurando banco ${DB_DATABASE} (${DB_HOST}:${DB_PORT}) — conteúdo atual será substituído"
gunzip -c "${BACKUP_DIR}/database.sql.gz" | MYSQL_PWD="${DB_PASSWORD:?Defina DB_PASSWORD}" mysql \
  --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USERNAME}" \
  "${DB_DATABASE}"

echo "==> Restaurando storage em ${STORAGE_DEST}"
mkdir -p "$(dirname "${STORAGE_DEST}")"
tar --no-same-owner -xzf "${BACKUP_DIR}/storage.tar.gz" -C "$(dirname "${STORAGE_DEST}")"

echo "Restore pronto. Confira: php artisan migrate:status && curl -s \$APP_URL/api/health"
