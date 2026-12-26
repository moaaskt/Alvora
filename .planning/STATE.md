---
gsd_state_version: "1.0"
current_phase: 9
current_phase_name: "Suporte a Instrutores Independentes e Schema de Cursos"
status: ready_to_plan
stopped_at: "Fase 08 fechada na branch developer; aguardando merge para master e planejamento da Fase 09"
last_updated: "2026-12-25T23:30:00.000Z"
last_activity: 2026-12-25
last_activity_desc: "Fechamento da Fase 08 (tarefa 8.4 reconstruída) + P0 de runtime na branch developer"
progress:
  total_phases: 13
  completed_phases: 8
  total_plans: 19
  completed_plans: 19
  percent: 62
---

# Project State

## Project Reference

See: `.planning/PROJECT.md` e `.planning/milestones/v1.0-ROADMAP.md`

**Core value:** Plataforma LMS multi-tenant que atende tanto instrutores independentes (B2C) quanto organizações corporativas (B2B), com combate à evasão via Score Preditivo de Risco e intervenções ativas de IA.
**Current focus:** Fase 09 — Suporte a Instrutores Independentes e Schema de Cursos (a planejar, após o merge da Fase 08).

## Current Position

Phase: 08 (Governança de Rotas, Permissões Contextuais e Isolamento) — FECHADA na branch `developer`
Plan: 08-01 (reconstruído em 25/12/2026; o original nunca foi versionado)
Status: Tarefas 8.1, 8.2, 8.3 e 8.4 concluídas
Last activity: 2026-12-25 — Fechamento da 8.4 + P0 de runtime (scheduler do score, compose sem Horizon/Reverb, segredos sem fallback).

Progress: [██████░░░░] 62% (8 de 13 fases)

## Performance & Test Status

**Suíte de Testes Automatizados (PHPUnit / Feature):**
- 351 testes: 350 aprovados, 1 skipped (concorrência de certificados em SQLite), 0 falhas — rodada em 25/12/2026 com SQLite migrado.

## Roadmap das Fases B2B + B2C (08 a 13)

| Phase | Nome | Status |
|---|---|---|
| **08** | **Governança de Rotas, Permissões Contextuais e Isolamento** | **Fechada (branch developer)** ✅ |
| 09 | Suporte a Instrutores Independentes e Schema de Cursos | Próxima — a planejar |
| 10 | Catálogo Público e Ciclo de Vida de Matrículas | Futura |
| 11 | Progresso, Avaliações e Certificados Híbridos | Futura |
| 12 | Inteligência de Evasão Multi-Contexto e Idempotência | Futura |
| 13 | Testes Integrados, Validação de Concorrência e Estabilização | Futura |

## Accumulated Context

### Recent Architectural Decisions
- [Phase 08]: `company_users` é formalizada como autoridade suprema para permissões corporativas; `users.company_id` atua como contexto de sessão ativa validado contra a associação.
- [Phase 08]: Separação física de rotas entre `/empresa/*` (gestão corporativa) e `/instrutor/*` (gestão pedagógica), permitindo trânsito fluido para usuários com múltiplos papéis.
- [Phase 08]: `ResourceAccessScope` restringe rascunhos corporativos estritamente ao instrutor autor e gestores autorizados.
- [Phase 08]: `EnrollmentCreationService` centraliza as regras de autorização de matrículas corporativas; o model `Enrollment` concentra a integridade relacional.
- [Runtime 25/12/2026]: Horizon/Reverb/Octane não são dependências instaladas. O compose roda `worker` (`queue:work`) e `scheduler` (`schedule:work`); o score de evasão recalcula a cada 6h via scheduler. Tempo real WebSocket é trabalho futuro, não promessa atual.
- [Runtime 25/12/2026]: Segredos sem fallback no repo; compose exige `APP_KEY`, `DB_PASSWORD` e `DB_ROOT_PASSWORD` do `.env`; seeder demo bloqueado em produção sem `SEED_DEMO_PASSWORD`.

### Pending Todos
- [ ] Merge `developer` → `master` (Moacir), preparando as variáveis novas do `.env` antes.
- [ ] Planejar a Fase 09.

### Blockers/Concerns
- Nenhum blocker conhecido. Teste de concorrência de certificados segue skipped em SQLite (validação em MySQL é escopo da Fase 13).
