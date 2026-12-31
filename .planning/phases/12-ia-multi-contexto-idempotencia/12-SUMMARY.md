# Fase 12 — Inteligência de Evasão Multi-Contexto e Idempotência: Summary

**Status:** fechada na branch separada `fase-12-ia-multi-contexto`, aguardando merge do Moacir.
**Base:** `developer` em `9c053a2` (merge PR #42, que já absorveu a Fase 11 da branch `fase-11-certificados`). Ordem de merge: esta branch depois da `developer` atual; a Fase 11 não é mais pré-requisito pendente.
**Brief aprovado:** 2026-12-29, decisões delegadas registradas em `12-01-PLAN.md`.

## O que foi construído

### Motor multi-contexto (waves 0–1)
- `risk_scores` e `ai_interventions` ganharam `enrollment_id`, `instructor_id`, `context_type` (corporate/independent), `dedupe_key` único e `company_id` anulável (migration `2026_12_29_000001_phase12_evasion_multi_context`).
- Score agora é **por matrícula/contexto**, não por usuário: a mesma pessoa como colaboradora e compradora tem scores separados; empresa não vê o curso pessoal e instrutor não vê o corporativo (`TenantScope` com regra fina por contexto + `latestRiskScore` corporativo).
- Job de 6h (`CalculateEvasionRiskJob`) com `ShouldBeUnique`, `chunkById`, try/catch por matrícula e só matrículas com acesso ativo: aluno B2C não quebra mais o lote nem para os demais.
- Fatores por contexto: inatividade por progresso real na matrícula, estagnação/quiz só daquele curso, desvio de pares só no mesmo curso com turma mínima de 10 (abaixo disso o peso redistribui), graça de 3 dias após a compra B2C.
- Idempotência no banco: rodar o recálculo duas vezes na mesma janela gera 0 scores/intervenções duplicados; alerta corporativo com cooldown de 48h (`alerted_at`).

### Entrega que chega e respeita (wave 2)
- Intervenção nasce com `delivered_at` e aparece no painel do aluno como card calmo "Continue de onde parou" (sem a frase "risco de evasão"), com "Retomar agora" e "Agora não" (marca como vista).
- E-mail só com opt-in explícito, no máximo 1 por semana por curso, com link para preferências; opt-out bloqueia automática e manual do instrutor na hora.
- Preferências de notificação persistem de verdade (`users.notification_preferences`), incluindo os novos toggles de retomada/opt-out.
- E-mail de certificado com marcador único `email_sent_at` (claim atômico, envio após commit na transação própria): nunca duplica.
- Cooldowns: 48h corporativo, 7 dias B2C; intervenção manual 1 por matrícula/dia; aula recomendada validada dentro do curso da matrícula.

### Superfícies de quem ajuda (wave 3)
- **Instrutor:** nova área **Retenção** (`/instrutor/retencao`) com funil comprou → começou → concluiu, alunos agrupados por momento, incentivo em 1 clique e histórico; sem e-mail do aluno nem dado de outro instrutor/empresa.
- **Empresa:** Sala de Situação alimentada só pelo contexto corporativo; insights executivos sem números inventados (fallback "40 colaboradores / R$ 48.000 / 78%" removido; ROI só sobre retorno medido, com premissa explícita).
- **Admin Alvora:** painel **Motor de Evasão** (`/admin/evasao`) com distribuição B2B×B2C agregada, entregues/vistas/retornaram e interruptores de segurança (pausar automática por contexto, teto diário) em `platform_settings`, sem deploy.

### Medição e retenção (wave 4)
- Atividade em até 7 dias após a intervenção grava `returned_at`; taxa de retorno visível no admin e nos insights.
- Comando semanal `evasion:prune-scores`: scores detalhados por 180 dias, depois 1 por matrícula/dia.

## Validação
- Suíte completa: **390 testes, 389 aprovados, 1 skipped** (concorrência de certificados em SQLite, Fase 13), **0 falhas**, 1846 assertions.
- 8 testes novos em `Phase12EvasionMultiContextTest`: lote B2C+corporativo sem quebrar e idempotente, isolamento de contexto da mesma pessoa, graça/opt-out, e-mail só com opt-in e estado entregue, retorno medido, preferências persistidas, Retenção/admin escopados, insights sem números inventados.
- Build verde; app local com dados demo; prints desktop+mobile em `alvora-prints/fase12/` (Retenção, dashboard da aluna com card de retomada, admin, Sala de Situação, preferências), overflow-x = 0 medido em todas.

## Deploy futuro (Alvora fora de produção, sem urgência)
- Rodar a migration da Fase 12 junto das anteriores; **nenhuma variável de ambiente nova**.
- Calibração dos limiares 40/70 só com dados reais de retorno; WhatsApp/push/Reverb/ML supervisionado seguem fora de escopo. Fase 13 (concorrência MySQL/estabilização) só quando o Moacir mandar.
