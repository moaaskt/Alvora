# Fase 08 — Resumo de fechamento

Fechada em 25/12/2026 na branch `developer` (merge para `master` é do
Moacir). Plano reconstruído — ver nota no `08-01-PLAN.md`.

- 8.1–8.3 já estavam commitadas e testadas (permissões contextuais,
  rotas `/empresa/*` × `/instrutor/*`, policies e isolamento).
- 8.4 executada nesta frente: back_urls do Mercado Pago canônicas em
  `/empresa/faturamento/*`; scheduler despachando
  `CalculateEvasionRiskJob` a cada 6h; compose com `worker`
  (`queue:work`) e `scheduler` (`schedule:work`) no lugar dos serviços
  Horizon/Reverb que não existem como pacotes; broadcast padrão `log`
  (tempo real WebSocket fica para fase futura, sem promessa no README);
  fallbacks de segredo removidos de `config/services.php`; webhook
  Mercado Pago fail-closed em produção sem secret; senhas do compose
  obrigatórias via `.env` (`DB_PASSWORD`, `DB_ROOT_PASSWORD`,
  `APP_KEY`), MySQL/Redis só em loopback; seeder demo bloqueado em
  produção sem `SEED_DEMO_PASSWORD` e entrypoint ignorando
  `RUN_SEEDERS` em produção sem opt-in explícito; README/PROJECT/STATE
  contando a verdade (Laravel 13, Livewire 4, B2B + B2C).
- Próxima fase: 09 — Instrutores independentes e schema de cursos.
