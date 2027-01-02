# Alvora — Runbook de operação (Fase 13)

Uma página pra subir, operar e recuperar a Alvora. Onde hospedar é decisão
do Moacir; este documento não presume a máquina.

## Subir do zero (compose)

1. `.env` a partir do `.env.example`, com o checklist abaixo conferido.
2. `docker compose up -d --build` — 5 serviços: `mysql`, `redis`, `app`,
   `worker` (fila), `scheduler` (score de evasão 6h, reconciliação de
   certificados diária, retenção semanal). O entrypoint do `app` roda as
   migrations.
3. Conferir: `curl -s http://localhost:8000/api/health` → `"status":"ok"`.
4. HTTPS/proxy reverso por fora do compose; atrás dele, `APP_BIND=127.0.0.1`
   fecha a porta do app e `APP_URL` vira a URL pública.

## Checklist de variáveis de produção

| Variável | Produção |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` (nunca `true` público) |
| `APP_KEY` | gerada uma vez, custódia separada (abaixo) |
| `APP_URL` | URL pública com HTTPS |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | fortes, sem default no repo |
| `MAIL_MAILER` + `MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_*` | provedor real — sem isso e-mail não sai |
| `MERCADO_PAGO_ACCESS_TOKEN`, `MERCADO_PAGO_PUBLIC_KEY`, `MERCADO_PAGO_WEBHOOK_SECRET` | conta de produção; webhook sem secret é recusado |
| `GROQ_API_KEY`, `OPENROUTER_API_KEY` | IA (sem elas, degrada com fallback) |
| `LOG_CHANNEL=daily`, `LOG_LEVEL=warning` | rotação com retenção |
| `REDIS_PASSWORD` | decisão registrada: vazio só é aceitável com Redis em loopback/rede interna do compose (padrão atual); se o Redis sair da rede interna, senha obrigatória |
| `RUN_SEEDERS`, `ALLOW_DEMO_SEED_IN_PRODUCTION` | `false` — seeder demo é bloqueado em produção sem opt-in + `SEED_DEMO_PASSWORD` |
| `APP_BIND` | `127.0.0.1` atrás de proxy; `0.0.0.0` só pra teste local |

## Custódia da APP_KEY

A chave Pix do instrutor é criptografada com a `APP_KEY`. **Perder a
APP_KEY = chaves Pix ilegíveis** e sessões/cookies inválidos. Guarde a
APP_KEY num cofre separado do backup do banco (gerenciador de senhas),
nunca no mesmo arquivo/lugar do dump. Backup do banco sem custódia da
APP_KEY é backup incompleto.

## Backup e restore (provados na Fase 13)

```bash
# Backup (agendar diário no host; retenção padrão 14 dias)
DB_PASSWORD=... ./scripts/backup.sh /caminho/backups

# Restore (substitui o banco alvo — confira DB_* antes)
DB_PASSWORD=... ./scripts/restore.sh /caminho/backups/alvora-YYYYMMDD-HHMMSS
```

O backup guarda dump consistente do MySQL + storage (sem logs/cache) com
sha256 no `MANIFEST.txt`. Restore testado em ambiente descartável na
Fase 13, com conferência de usuário, pedido, certificado e chave Pix
legível com a APP_KEY custodiada. Copie os backups pra fora da máquina
(risco de perder host e backup juntos).

## Falha visível

- `/api/health` responde `ok`/`degraded`/`error` sem vazar versão ou erro
  cru; `failed_jobs > 0` derruba pra `degraded` e loga aviso.
- Job que falha 3 vezes vai pra `failed_jobs`: `php artisan queue:failed`,
  retry com `php artisan queue:retry all` depois de corrigir a causa.
- Logs: `storage/logs/laravel-YYYY-MM-DD.log` (diário, retenção do canal
  `daily`). Sem Sentry/Telescope/Horizon instalados — as configs antigas
  eram órfãs e foram neutralizadas na Fase 13.

## Rollback

- Código: voltar a imagem/branch anterior e subir de novo; migrations da
  Fase 13 são aditivas (unique + coluna) e têm `down()`.
- **Rollback de schema impossível depois de dado B2C:** voltar
  `company_id` pra NOT NULL (Fase 09) falha se já existe curso/matrícula
  independente com nulo. Isso é esperado — não é caminho de rollback,
  é ponto sem volta registrado.
- Dado: restore do backup mais recente (acima), com a mesma APP_KEY.

## Limites conhecidos

- Servidor é `php artisan serve` (processo único) dentro da imagem
  FrankenPHP. A medição da Fase 13 registra os números; trocar pra
  FrankenPHP como servidor é a evolução natural se a carga pedir.
- Volume de storage compartilhado entre app/worker/scheduler presume um
  host só. Separar containers em máquinas diferentes exige outro desenho
  de uploads/logs.
- E-mail é síncrono (decisão da Fase 13): configurado de verdade e uma
  vez só, mas sem fila. Enfileirar é melhoria separada.
