# Fase 09 — Resumo de execução (2026-12-26, branch `developer`)

## Entregue

- **Schema:** `instructor_profiles` (slug público único, headline, especialidades,
  site, status de onboarding, comissão, revisão) e colunas comerciais em
  `courses` (`ownership_type`, `price_cents`, `currency`,
  `commission_rate_bps`, `review_status`, revisor/notas). `company_id` virou
  anulável em cursos e tabelas filhas de conteúdo/progresso/certificados.
  Migration `2026_12_26_000001_add_independent_instructors_and_course_schema`
  com backfill corporativo/independente.
- **Isolamento:** contexto independente exige perfil aprovado; outro instrutor
  não edita curso/grade/quiz alheio; tenant corporativo não vaza; curso
  independente só é público publicado **e** aprovado. Compatibilidade B2B:
  instrutor corporativo legado (empresa primária) continua lecionando nela.
- **Onboarding:** cadastro público em `/instrutores/cadastro` (perfil nasce
  pendente, sem empresa), link no login, dashboard com status
  pendente/aprovado/rejeitado/suspenso e CTA só para aprovado.
- **Editor/lista:** contexto explícito corporativo × independente, preço em
  BRL, comissão snapshot do perfil, publicação de independente vira pedido
  de revisão (rascunho), edição comercial pós-aprovação volta pra revisão,
  lista só com cursos próprios e estado de revisão/preço visíveis.
- **Moderação admin:** aprovar/rejeitar/suspender perfil em Usuários →
  Instrutores; fila de revisão de cursos com filtro, aprovar publica,
  rejeitar devolve a rascunho; publicar pelo toggle também marca aprovado.
- **Polish Sala de Situação:** tokens Stitch no CSS buildado (antes só no CDN
  inline), espaçamentos/badges/legenda do heatmap sem sobreposição, sidebar
  desktop-only com navegação mobile, dashboard responsivo.

## Decisões adotadas (revisão do Moacir)

Cadastro aberto com aprovação; moderação de curso antes de publicar; preço
definido pelo instrutor; comissão padrão recomendada de 30%; sem dados
bancários/Pix nesta fase (coleta segura é pré-requisito da Fase 10).

## Validação

- Suíte completa: **359 aprovados, 1 skipped** (concorrência de certificados
  em SQLite, Fase 13), **0 falhas**, 1680 assertions.
- `npm run build` verde. App local com migration aplicada e prints
  desktop/mobile sem overflow horizontal.
- Fora do escopo, como planejado: catálogo/checkout/matrícula B2C (Fase 10),
  certificados híbridos (11), IA multi-contexto (12).

## Merge

Merge `developer` → `master` é do Moacir. Antes de qualquer deploy: rodar a
migration nova e preparar `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`
(Alvora não está em produção).
