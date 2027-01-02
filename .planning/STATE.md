---
gsd_state_version: "1.0"
current_phase: 13
current_phase_name: "Testes Integrados, Validação de Concorrência e Estabilização"
status: phase_13_closed_awaiting_merge
stopped_at: "Fase 13 fechada na branch separada fase-13-estabilizacao (base developer 8718dc3, Fase 12 absorvida via PR #44); aguardando merge do Moacir. Roadmap 13/13."
last_updated: "2026-12-25T23:30:00.000Z"
last_activity: 2026-12-25
last_activity_desc: "Fechamento da Fase 12 (evasão multi-contexto idempotente: score por matrícula, entrega real com opt-in/opt-out, Retenção do instrutor, painel admin) na branch fase-12-ia-multi-contexto"
progress:
  total_phases: 13
  completed_phases: 13
  total_plans: 24
  completed_plans: 24
  percent: 100
---

# Project State

## Project Reference

See: `.planning/PROJECT.md` e `.planning/milestones/v1.0-ROADMAP.md`

**Core value:** Plataforma LMS multi-tenant que atende tanto instrutores independentes (B2C) quanto organizações corporativas (B2B), com combate à evasão via Score Preditivo de Risco e intervenções ativas de IA.
**Current focus:** Roadmap fechado (13/13) e Ondas 0–1 do pós-roadmap concluídas na branch `pos-roadmap-completar-alvora` (correções rápidas + avaliação/favoritos/cupom B2C; plano e summary em `.planning/phases/pos-roadmap/`). Próximo passo é decisão do Moacir: publicação/merge e, quando quiser, as Ondas 2–6 e a hospedagem por último.

## Current Position

Phase: 13 (Testes Integrados, Validação de Concorrência e Estabilização) — FECHADA na branch separada `fase-13-estabilizacao`
Plan: 13-01 (`.planning/phases/13-testes-concorrencia-estabilizacao/`)
Status: Prova oficial em MySQL 8 (407 aprovados, 0 skipped), concorrência multi-processo de dinheiro/documento, instalação limpa e pré-09 com dados, backup/restore provado, compose com e-mail, health enxuto, falha visível, carga medida; decisões delegadas registradas no plano
Last activity: 2027-01-01 — Fase 13 completa, aguardando merge do Moacir (base `developer` `8718dc3`; Fase 12 absorvida via PR #44).

Progress: [████████████] 100% (13 de 13 fases)

## Performance & Test Status

**Suíte de Testes Automatizados (PHPUnit / Feature):**
- **MySQL 8 (prova oficial): 407 aprovados, 0 skipped, 0 falhas, 2101 assertions** — rodada em 01/01/2027 (Fase 13), incluindo concorrência multi-processo.
- SQLite (atalho rápido): 397 aprovados, 10 skipped (concorrência), 1866 assertions.

## Roadmap das Fases B2B + B2C (08 a 13)

| Phase | Nome | Status |
|---|---|---|
| **08** | **Governança de Rotas, Permissões Contextuais e Isolamento** | **Fechada (branch developer)** ✅ |
| **09** | **Suporte a Instrutores Independentes e Schema de Cursos** | **Fechada (branch developer)** ✅ |
| **10** | **Catálogo Público e Ciclo de Vida de Matrículas** | **Fechada (branch developer)** ✅ |
| **11** | **Progresso, Avaliações e Certificados Híbridos** | **Fechada (mergeada na developer via PR #42)** ✅ |
| **12** | **Inteligência de Evasão Multi-Contexto e Idempotência** | **Fechada (mergeada na developer via PR #44)** ✅ |
| **13** | **Testes Integrados, Validação de Concorrência e Estabilização** | **Fechada (branch fase-13-estabilizacao)** ✅ |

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
- [Phase 13]: Prova oficial é MySQL 8 (`phpunit.mysql.xml`); SQLite é atalho rápido. Corrida se corrige com teste multi-processo e padrão da casa (transação + lock, update condicional, unique). E-mail síncrono configurado no compose; backup simples provado com custódia separada da APP_KEY; health público enxuto; sem observabilidade paga. CI preparado em `.github/workflows/ci.yml`, entra pelo GitHub (snapshot não carrega workflows).

### Pending Todos
- [ ] Merge `fase-13-estabilizacao` → `developer` e depois `developer` → `master` (Moacir). Num deploy futuro: rodar migrations das Fases 09–13 e preparar `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MAIL_*`, `MERCADO_PAGO_ACCESS_TOKEN` e `MERCADO_PAGO_WEBHOOK_SECRET`.
- [ ] Decisões do Moacir pra ir ao ar: hospedagem (carga medida no summary da Fase 13; não cabe na micro atual com VetOS+G'STORE), domínio/HTTPS, conta Mercado Pago de produção, provedor de e-mail, custódia da APP_KEY e destino externo dos backups, colar o CI no GitHub.

### Blockers/Concerns
- Nenhum blocker conhecido. Concorrência provada em MySQL na Fase 13 (0 skipped na prova oficial).
