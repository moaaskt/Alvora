# Fase 13 — Summary

**Status: fechada na branch `fase-13-estabilizacao`** (base `developer`
`8718dc3`, merge do PR #44 — Fase 12 já absorvida). Merge do Moacir:
esta branch → `developer` → `master`. Alvora fora de produção; nenhuma
variável nova obrigatória além das já documentadas (MAIL_* passa a ser
repassado pelo compose e precisa estar no `.env` de um deploy futuro).

## O que foi provado (números medidos nesta máquina, 01/01/2027)

- **Suíte completa em MySQL 8.0.46: 407 aprovados, 0 skipped, 0 falhas,
  2101 assertions** (`php artisan test -c phpunit.mysql.xml`, 3m52s —
  duração dominada por DDL/fsync deste disco; em CI tende a ser menor).
  SQLite (atalho rápido): 397 aprovados, 10 skipped (concorrência), 1866
  assertions. Build verde.
- **Concorrência multi-processo real** (5 subprocessos com barreira de
  largada, `Phase13ConcurrencyTest` + `CertificateConcurrencyTest`, que
  rodou de verdade pela primeira vez): 1 fatura + 1 assinatura por
  pagamento B2B simultâneo (e repetição sequencial não estende o
  período), 1 assinatura por preapproval, 1 certificado de curso, 1 de
  trilha, 1 baixa de repasse, 1 chamada de reembolso ao provedor, 1
  pedido pendente por checkout duplo, 1 matrícula gratuita, 1 e-mail de
  intervenção, dedupe de score sem duplicar com 3 jobs simultâneos.
- **Achados que só o MySQL mostrou** (vermelho antes, verde depois):
  1. A unique rígida `certificates(user_id, course_id)` da era pré-Fase 11
     nunca caiu em MySQL — sustentava as FKs e o drop falhava em silêncio
     no try/catch. Reemissão de certificado quebrava só em MySQL.
     Corrigido na migration da Fase 11 (índices de apoio antes do drop) e
     reparado em bases existentes pela migration da Fase 13.
  2. Checkout duplo simultâneo gerava **deadlock** (gap lock do
     `lockForUpdate` em linha inexistente + insert na unique). Transações
     dos caminhos de corrida agora têm retry de deadlock (3 tentativas).
  3. O teste antigo de concorrência buscava curso/usuário com global
     scope no subprocesso e recebia `null` — nunca tinha rodado.
- **Instalação limpa MySQL:** banco vazio → 35 migrations → OK
  (`scripts/verify-install.sh`). **Base pré-Fase 09 com dados** →
  migrations 09–13 → empresa, usuários, curso com `company_id` e
  matrícula preservados (conferido por script). Rollback impossível com
  dado B2C documentado no runbook; `down()` da Fase 11 ganhou o unique
  que faltava.
- **Backup que restaura:** `scripts/backup.sh` (dump consistente +
  storage + sha256, retenção 14d) gerou em 0,4s; `scripts/restore.sh`
  restaurou em banco descartável em ~27s (DDL/fsync local) com
  conferência de usuário, pedido, certificado e **chave Pix legível com
  a APP_KEY custodiada**. Runbook em `docs/OPERACAO.md`.
- **Carga mínima medida** (`scripts/measure-load.php`, volume sintético:
  5 empresas, 10 cursos independentes, 200 alunos, 1.001 matrículas
  ativas): job de evasão completo **16,8–18,8s** (~19ms/matrícula, 1.001
  scores), catálogo público 14ms, página do curso 30ms, dashboard do
  aluno 30ms, login 4ms, health 3ms (médias, kernel HTTP local), pico de
  memória do processo PHP 38,5MB, mysqld ~570MB RSS nesta máquina com
  defaults. `artisan serve` não foi condenado neste volume; limite
  registrado no runbook. A VPS atual (1GB, VetOS+G'STORE) não comporta a
  Alvora junto — hospedagem continua decisão do Moacir, agora com número.

## O que foi construído

- **W0:** `phpunit.mysql.xml` + `docker-compose.test.yml` (MySQL 8
  descartável), `scripts/verify-install.sh` (limpa e pré-09).
- **W1:** correções mínimas de corrida — webhook B2B/preapproval
  transacional com trava na empresa e no-op em repetição; certificado de
  trilha com trava + recuperação de colisão; baixa de repasse atômica
  (`CourseOrderService::markPayoutPaid`); reembolso travando antes do
  provedor; `pending_key` único (1 pedido pendente por comprador+curso,
  mantido pelo model); matrícula gratuita devolvendo a vencedora; e-mail
  de intervenção com marcador reivindicado antes do envio sob trava na
  matrícula; retry de deadlock nas transações de corrida. Migration
  `2027_01_01_000001` (uniques + reparo do índice órfão, com saneamento
  de duplicados pré-existentes).
- **W2:** compose com ambiente compartilhado (`x-php-env`) nos três
  containers PHP — `MAIL_*`, `LOG_*` (daily/warning), Mercado Pago e IA
  chegam ao worker/scheduler; `APP_BIND` e limites de memória por
  variável; health público enxuto (sem versão/ambiente/erro cru) com
  contagem de `failed_jobs`; backup/restore + runbook + checklist de
  produção no `.env.example` e no runbook.
- **W3:** `php artisan alvora:ops-status` (failed_jobs, fila, batimento
  do scheduler a cada minuto; sai 1 se há falha); configs órfãs de
  Sentry/Telescope/Horizon neutralizadas com nota (pacotes não
  instalados); varredura de segredos no repo e no histórico (333
  commits, padrões fortes) limpa, sem fallback de segredo em config;
  seeder demo bloqueado e webhook fail-closed em produção provados por
  teste; Redis sem senha registrado como decisão (loopback/rede interna).
- **W4:** medição de carga (acima), CI preparado em
  `.github/workflows/ci.yml` (MySQL + SQLite + build) — **não sobe pelo
  snapshot** (limite com `.github/workflows/*`); entra pelo GitHub.
  README com números e serviços reais. Nenhuma tela nova; único toque
  visual foi guarda contra curso nulo no card do dashboard (matrícula
  órfã não derruba a página), sem mudança de padrão — sem prints porque
  não há superfície nova/alterada.

## Provado em código × decisão/providência do Moacir pra ir ao ar

**Provado:** concorrência de dinheiro/documento, instalação limpa e
upgrade com dados, backup/restore com Pix legível, e-mail configurável
no compose, falha visível, health sem vazamento, carga medida.

**Falta decidir/providenciar (fora do código):** onde hospedar (número
medido acima; não cabe na micro atual junto de VetOS+G'STORE), domínio +
HTTPS/proxy, conta Mercado Pago de produção + webhook, provedor de
e-mail com reputação, custódia da APP_KEY e destino externo dos
backups, colar o workflow de CI no GitHub, termos/LGPD. Merge e deploy
continuam dele; num deploy futuro, rodar a migration da Fase 13 e
preencher `MAIL_*` no `.env`.
