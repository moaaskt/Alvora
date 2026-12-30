---
gsd_state_version: "1.0"
current_phase: 12
current_phase_name: "Inteligência de Evasão Multi-Contexto e Idempotência"
status: phase_12_closed_awaiting_merge
stopped_at: "Fase 12 fechada na branch separada fase-12-ia-multi-contexto (base developer 9c053a2, Fase 11 já absorvida via PR #42); aguardando merge do Moacir"
last_updated: "2026-12-25T23:30:00.000Z"
last_activity: 2026-12-25
last_activity_desc: "Fechamento da Fase 12 (evasão multi-contexto idempotente: score por matrícula, entrega real com opt-in/opt-out, Retenção do instrutor, painel admin) na branch fase-12-ia-multi-contexto"
progress:
  total_phases: 13
  completed_phases: 12
  total_plans: 23
  completed_plans: 23
  percent: 92
---

# Project State

## Project Reference

See: `.planning/PROJECT.md` e `.planning/milestones/v1.0-ROADMAP.md`

**Core value:** Plataforma LMS multi-tenant que atende tanto instrutores independentes (B2C) quanto organizações corporativas (B2B), com combate à evasão via Score Preditivo de Risco e intervenções ativas de IA.
**Current focus:** Fase 13 — Testes Integrados, Validação de Concorrência e Estabilização (futura; só quando o Moacir mandar).

## Current Position

Phase: 12 (Inteligência de Evasão Multi-Contexto e Idempotência) — FECHADA na branch separada `fase-12-ia-multi-contexto`
Plan: 12-01 (`.planning/phases/12-ia-multi-contexto-idempotencia/`)
Status: Score por matrícula/contexto com idempotência no banco, job de 6h sem quebrar no B2C, intervenção entregue no painel com e-mail opt-in e opt-out respeitado, Retenção do instrutor, Sala só corporativa, insights sem números inventados, painel admin com interruptores; decisões delegadas registradas no plano
Last activity: 2026-12-29 — Fase 12 completa, aguardando merge do Moacir (base `developer` `9c053a2`; Fase 11 já absorvida via PR #42).

Progress: [███████████░] 92% (12 de 13 fases)

## Performance & Test Status

**Suíte de Testes Automatizados (PHPUnit / Feature):**
- 390 testes: 389 aprovados, 1 skipped (concorrência de certificados em SQLite, Fase 13), 0 falhas, 1846 assertions — rodada em 29/12/2026 com SQLite migrado (Fase 12).

## Roadmap das Fases B2B + B2C (08 a 13)

| Phase | Nome | Status |
|---|---|---|
| **08** | **Governança de Rotas, Permissões Contextuais e Isolamento** | **Fechada (branch developer)** ✅ |
| **09** | **Suporte a Instrutores Independentes e Schema de Cursos** | **Fechada (branch developer)** ✅ |
| **10** | **Catálogo Público e Ciclo de Vida de Matrículas** | **Fechada (branch developer)** ✅ |
| **11** | **Progresso, Avaliações e Certificados Híbridos** | **Fechada (mergeada na developer via PR #42)** ✅ |
| **12** | **Inteligência de Evasão Multi-Contexto e Idempotência** | **Fechada (branch fase-12-ia-multi-contexto)** ✅ |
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
- [Phase 11]: Certificado ligado por padrão com modelos prontos; emissão automática aos 100% + quizzes obrigatórios; reembolso revoga; verificação pública mínima.
- [Phase 12]: Score de evasão é por matrícula/contexto (corporate/independent), nunca por usuário; intervenção entregue no painel, e-mail só opt-in, opt-out bloqueia tudo no B2C; limiares 40/70 mantidos até haver dado real de retorno.

### Pending Todos
- [ ] Merge `fase-12-ia-multi-contexto` → `developer` e depois `developer` → `master` (Moacir). Num deploy futuro: rodar migrations das Fases 09/10/11/12 e preparar `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MERCADO_PAGO_ACCESS_TOKEN` e `MERCADO_PAGO_WEBHOOK_SECRET`. Nenhuma variável nova na Fase 12.
- [ ] Planejar a Fase 13 (testes integrados, concorrência MySQL e estabilização) só quando o Moacir mandar.

### Blockers/Concerns
- Nenhum blocker conhecido. Teste de concorrência de certificados segue skipped em SQLite (validação em MySQL é escopo da Fase 13).
