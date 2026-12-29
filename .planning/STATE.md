---
gsd_state_version: "1.0"
current_phase: 11
current_phase_name: "Progresso, Avaliações e Certificados Híbridos"
status: phase_11_closed_awaiting_merge
stopped_at: "Fase 11 fechada na branch separada fase-11-certificados; aguardando merge do Moacir"
last_updated: "2026-12-25T23:30:00.000Z"
last_activity: 2026-12-25
last_activity_desc: "Fechamento da Fase 11 (certificados híbridos fáceis: emissão automática, carteira, modelos prontos, central de emitidos) na branch fase-11-certificados"
progress:
  total_phases: 13
  completed_phases: 11
  total_plans: 22
  completed_plans: 22
  percent: 85
---

# Project State

## Project Reference

See: `.planning/PROJECT.md` e `.planning/milestones/v1.0-ROADMAP.md`

**Core value:** Plataforma LMS multi-tenant que atende tanto instrutores independentes (B2C) quanto organizações corporativas (B2B), com combate à evasão via Score Preditivo de Risco e intervenções ativas de IA.
**Current focus:** Fase 12 — Inteligência de Evasão Multi-Contexto e Idempotência (futura; só quando o Moacir mandar).

## Current Position

Phase: 11 (Progresso, Avaliações e Certificados Híbridos) — FECHADA na branch separada `fase-11-certificados`
Plan: 11-01 (`.planning/phases/11-progresso-avaliacoes-certificados-hibridos/`)
Status: Certificado ligado por padrão com modelos prontos e prévia ao vivo, emissão automática, carteira Meus Certificados B2B+B2C, central de emitidos com lote/ZIP/CSV, revogação por reembolso e verificação pública mínima; decisões delegadas registradas no plano
Last activity: 2026-12-28 — Fase 11 completa, aguardando merge do Moacir.

Progress: [█████████░] 85% (11 de 13 fases)

## Performance & Test Status

**Suíte de Testes Automatizados (PHPUnit / Feature):**
- 382 testes: 381 aprovados, 1 skipped (concorrência de certificados em SQLite, Fase 13), 0 falhas, 1806 assertions — rodada em 28/12/2026 com SQLite migrado (Fase 11).

## Roadmap das Fases B2B + B2C (08 a 13)

| Phase | Nome | Status |
|---|---|---|
| **08** | **Governança de Rotas, Permissões Contextuais e Isolamento** | **Fechada (branch developer)** ✅ |
| **09** | **Suporte a Instrutores Independentes e Schema de Cursos** | **Fechada (branch developer)** ✅ |
| **10** | **Catálogo Público e Ciclo de Vida de Matrículas** | **Fechada (branch developer)** ✅ |
| **11** | **Progresso, Avaliações e Certificados Híbridos** | **Fechada (branch fase-11-certificados)** ✅ |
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
- [Phase 10]: Decisões delegadas pelo Moacir: acesso vitalício, comissão de 30% com snapshot no pedido, gratuito sem checkout, reembolso em 7 dias revogando acesso, repasse manual via Pix (chave criptografada com APP_KEY) antes do split automático.
- [Phase 10]: Catálogo público só lista curso independente publicado e aprovado; curso corporativo não é comprável e aluno B2C não enxerga tenant corporativo.

### Pending Todos
- [ ] Merge `developer` → `master` (Moacir). Num deploy futuro: rodar migrations das Fases 09/10 e preparar `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MERCADO_PAGO_ACCESS_TOKEN` e `MERCADO_PAGO_WEBHOOK_SECRET`.
- [ ] Planejar a Fase 11 (progresso, avaliações e certificados híbridos).

### Blockers/Concerns
- Nenhum blocker conhecido. Teste de concorrência de certificados segue skipped em SQLite (validação em MySQL é escopo da Fase 13).
