#!/usr/bin/env bash
# Fase 13 — backup simples e provado da Alvora.
#
# Gera, num diretório com timestamp:
#   - database.sql.gz  (mysqldump consistente, --single-transaction)
#   - storage.tar.gz   (volume de storage: uploads, certificados, logs)
#   - MANIFEST.txt     (data, banco, tamanhos, sha256)
#
# A APP_KEY NÃO vai no backup de propósito: ela é custodiada separada
# (ver docs/OPERACAO.md). Backup do banco + APP_KEY no mesmo lugar anula
# a criptografia da chave Pix dos instrutores.
#
# Uso (na máquina do deploy, com o compose no ar):
#   ./scripts/backup.sh [diretorio-destino]
# Variáveis: DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD
#            STORAGE_PATH (padrão: storage/) BACKUP_KEEP_DAYS (padrão: 14)
set -euo pipefail

DEST_ROOT="${1:-backups}"
STAMP="$(date +%Y%m%d-%H%M%S)"
DEST="${DEST_ROOT}/alvora-${STAMP}"
mkdir -p "${DEST}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-alvora}"
DB_USERNAME="${DB_USERNAME:-alvora}"
STORAGE_PATH="${STORAGE_PATH:-storage}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"

echo "==> Dump do banco ${DB_DATABASE} (${DB_HOST}:${DB_PORT})"
MYSQL_PWD="${DB_PASSWORD:?Defina DB_PASSWORD}" mysqldump \
  --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USERNAME}" \
  --single-transaction --no-tablespaces --routines --triggers --events \
  "${DB_DATABASE}" | gzip > "${DEST}/database.sql.gz"

echo "==> Cópia do storage (${STORAGE_PATH})"
tar -czf "${DEST}/storage.tar.gz" \
  --exclude='logs/*' --exclude='framework/cache/*' \
  --exclude='framework/sessions/*' --exclude='framework/views/*' --exclude='framework/testing/*' \
  -C "$(dirname "${STORAGE_PATH}")" "$(basename "${STORAGE_PATH}")"

{
  echo "backup: ${STAMP}"
  echo "database: ${DB_DATABASE} @ ${DB_HOST}:${DB_PORT}"
  echo "storage: ${STORAGE_PATH}"
  (cd "${DEST}" && sha256sum database.sql.gz storage.tar.gz)
  du -h "${DEST}/database.sql.gz" "${DEST}/storage.tar.gz"
} > "${DEST}/MANIFEST.txt"

echo "==> Retenção: removendo backups com mais de ${KEEP_DAYS} dias em ${DEST_ROOT}"
find "${DEST_ROOT}" -maxdepth 1 -type d -name 'alvora-*' -mtime "+${KEEP_DAYS}" -exec rm -rf {} +

echo "Backup pronto: ${DEST}"
cat "${DEST}/MANIFEST.txt"
