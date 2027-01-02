# Pós-roadmap Ondas 0 e 1 — Summary

Branch `pos-roadmap-completar-alvora` sobre a Fase 13. Publicação e merge
são do Moacir. Decisões delegadas no `PLAN.md` desta pasta.

## Onda 0 — correções rápidas

- Tutor IA: padrão `openai/gpt-oss-120b` centralizado em `config/ai.php`
  (`GROQ_MODEL`), sem nome de modelo no `GroqAiService`; `.env.example`
  documentado. OpenRouter (outro provedor) inalterado.
- `welcome.blade.php` removido: template antigo com classes `dark:` e
  nenhuma rota apontando pra ele (rota morta comprovada).
- Vitrine demo só com `DEMO_TENANT_CNPJ` explícito (sem valor padrão em
  `config/app.php`): sem a variável, landing mostra o estado vazio honesto
  e não expõe empresa nenhuma. Fallbacks hardcoded removidos dos 3 lugares.

## Onda 1 — comercial B2C

- **Avaliação:** nota 1–5 + comentário, só matrícula com acesso ativo
  (ativa/concluída), uma por matrícula editável, instrutor não avalia o
  próprio curso, moderação no admin (`/admin/avaliacoes`, ocultar/reexibir
  com registro; editar não desoculta), média/contagem reais no catálogo,
  página do curso e página do instrutor; sem avaliação = sem estrela.
- **Favoritos:** coração no catálogo e na página do curso (só curso
  independente publicado/aprovado, visitante vai ao login), área
  `/aluno/favoritos` só do dono, curso fora do catálogo listado como
  indisponível.
- **Cupom:** plataforma (`/admin/cupons`) e instrutor (`/instrutor/cupons`,
  só nos cursos dele), percentual 1–90% ou fixo, janela de validade, limite
  total + um uso por aluno, reserva atômica na criação do pedido
  (recusado/cancelado libera, reembolso não devolve), snapshot no pedido
  (código/desconto/valor original), comissão de 30% sobre o valor
  efetivamente pago, teto pra sobrar no mínimo R$ 1,00, prévia honesta no
  card de compra (`?cupom=CODIGO`) com revalidação no servidor.
  `amount_cents` continua sendo o valor pago que o webhook confere —
  webhook/reembolso/idempotência da Fase 13 intactos e testados.

Migrations: `2027_01_02_000001` avaliações, `000002` favoritos,
`000003` cupons, `000004` snapshot em `course_orders` (reversíveis).

## Validação (02/01/2027)

- **MySQL 8.0.46 (prova oficial): 427 aprovados, 0 skipped, 2217 assertions**
  (banco de teste migrado/semeado antes da rodada; sem isso os testes
  `DatabaseTransactions` falham por estado, não por código).
- SQLite: 417 aprovados, 10 skipped (concorrência), 1982 assertions.
- Testes novos: 20 (4 Onda 0, 6 avaliação/favoritos, 10 cupons) cobrindo
  isolamento, limite/validade, um-por-aluno, troca de cupom no pedido
  pendente, webhook idempotente com desconto, liberação na recusa e
  reembolso sem devolver cupom.
- `npm run build` verde.
- Prints desktop+mobile (12) em
  `~/workspace/your_files/alvora-prints/pos-roadmap/`: catálogo com
  nota/favorito, avaliações do curso, checkout com cupom, Meus Favoritos,
  moderação admin e cupons admin — overflow-x 0 e fundo computado claro
  `rgb(248, 250, 252)` em todas.

## Pendências honestas

- Ondas 2–6 e hospedagem seguem no plano de ondas; nada aqui presume onde
  a Alvora vai morar. Num deploy futuro: rodar as 4 migrations novas e, se
  quiser vitrine demo, definir `DEMO_TENANT_CNPJ` (sem ela, estado vazio).
- CSS antigo do build no remoto continua sendo limitação do snapshot
  (registrado, não forçado).
