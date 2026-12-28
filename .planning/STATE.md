---
gsd_state_version: "1.0"
current_phase: 10
current_phase_name: "Catálogo Público e Ciclo de Vida de Matrículas"
status: ready_to_plan
stopped_at: "Fases 08 e 09 fechadas na branch developer; aguardando merge para master"
last_updated: "2026-12-25T23:30:00.000Z"
last_activity: 2026-12-25
last_activity_desc: "Fechamento da Fase 09 (instrutores independentes) + polish da Sala de Situação na branch developer"
progress:
  total_phases: 13
  completed_phases: 9
  total_plans: 20
  completed_plans: 20
  percent: 69
---

# Project State

## Project Reference

See: `.planning/PROJECT.md` e `.planning/milestones/v1.0-ROADMAP.md`

**Core value:** Plataforma LMS multi-tenant que atende tanto instrutores independentes (B2C) quanto organizações corporativas (B2B), com combate à evasão via Score Preditivo de Risco e intervenções ativas de IA.
**Current focus:** Fase 10 — Catálogo Público e Ciclo de Vida de Matrículas (a planejar, após o merge das Fases 08/09).

## Current Position

Phase: 09 (Suporte a Instrutores Independentes e Schema de Cursos) — FECHADA na branch `developer`
Plan: 09-01 (`.planning/phases/09-instrutores-independentes-schema-cursos/`)
Status: Tarefas 9.1 a 9.6 concluídas; decisões de produto adotadas marcadas pra revisão no plano/summary
Last activity: 2026-12-26 — Fase 09 completa + polish de layout da Sala de Situação.

Progress: [███████░░░] 69% (9 de 13 fases)

## Performance & Test Status

**Suíte de Testes Automatizados (PHPUnit / Feature):**
- 360 testes: 359 aprovados, 1 skipped (concorrência de certificados em SQLite), 0 falhas, 1680 assertions — rodada em 26/12/2026 com SQLite migrado.

## Roadmap das Fases B2B + B2C (08 a 13)

| Phase | Nome | Status |
|---|---|---|
| **08** | **Governança de Rotas, Permissões Contextuais e Isolamento** | **Fechada (branch developer)** ✅ |
| **09** | **Suporte a Instrutores Independentes e Schema de Cursos** | **Fechada (branch developer)** ✅ |
| 10 | Catálogo Público e Ciclo de Vida de Matrículas | Próxima — a planejar |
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

- [Phase 09]: Instrutor independente é usuário sem empresa com `instructor_profiles` aprovado; curso independente tem `company_id` nulo, preço/comissão próprios e só publica após revisão do Admin Alvora.
- [Phase 09]: Cadastro público nasce pendente; dados bancários/Pix ficam fora até a Fase 10 definir coleta segura.

### Pending Todos
- [ ] Merge `developer` → `master` (Moacir), preparando as variáveis novas do `.env` antes.
- [ ] Planejar a Fase 10 (catálogo/checkout/matrículas B2C; definir coleta segura de dados de payout antes de vender).
- [ ] Revisar decisões adotadas da Fase 09: aprovação de perfil/curso, preço do instrutor, comissão padrão de 30%.

### Blockers/Concerns
- Nenhum blocker conhecido. Teste de concorrência de certificados segue skipped em SQLite (validação em MySQL é escopo da Fase 13).
