# Pós-roadmap — Ondas 0 e 1 (correções rápidas + comercial B2C)

**Autorização do Moacir (01/01/2027):** resolver tudo que falta no sistema em
ondas, hospedagem/VPS por último, decisões delegadas registradas aqui (como
Fases 10–13). Branch `pos-roadmap-completar-alvora` empilhada sobre a Fase 13
publicada (`fase-13-estabilizacao`). Merge e publicação são do Moacir; a
Alvora não está em produção. Comissão de 30% não muda. Design fiel ao padrão
claro do site — **não existe tema escuro na Alvora**.

Base: plano de ondas e análise de estado de 01/01/2027
(`aluno`/`instrutor` como referência de fundo claro em tela nova).

## Onda 0 — Correções rápidas e verdade do sistema

Diagnóstico confirmado no código:

- Tutor IA: padrão `llama-3.3-70b-versatile` (saiu do plano grátis da Groq)
  espalhado em `config/ai.php`, `GroqAiService` e `.env.example`.
- `resources/views/welcome.blade.php`: template antigo do Laravel com 28
  classes `dark:`, **sem nenhuma rota** apontando pra ele (rota morta).
- Landing/vitrine demo: `config('app.demo_tenant_cnpj', '12.345.678/0001-90')`
  com fallback hardcoded em 3 lugares (rota `/`, `CourseAccessScope`,
  `PublicCourseController`) e a chave nem existia em `config/app.php` — em
  produção, uma empresa real com esse CNPJ viraria vitrine sem ninguém pedir.

Decisões:

1. **Modelo do tutor IA:** padrão único `openai/gpt-oss-120b` (substituto
   oficial do plano grátis, mesmo adotado no VetOS), só em `config/ai.php`
   via `GROQ_MODEL`; serviço lê da config sem nome de modelo próprio.
   `.env.example` documentado. A lista de fallback do OpenRouter é outro
   provedor e fica como está.
2. **`welcome.blade.php` removido** (rota morta comprovada: nenhuma referência
   em rotas/código; a home real é `landing.blade.php`). Limpar template sem
   uso só manteria um segundo "padrão" visual competindo com o do site.
3. **Vitrine demo só com configuração explícita:** `DEMO_TENANT_CNPJ` em
   `config/app.php` (env), **sem valor padrão**. Sem a variável, landing não
   expõe empresa nenhuma: catálogo mostra o estado vazio honesto que já
   existe ("Catálogo em Atualização Curatorial") e as seções de
   instrutores/trilhas somem. Pra manter a demo local, basta
   `DEMO_TENANT_CNPJ=12.345.678/0001-90` no `.env` de desenvolvimento
   (documentado no `.env.example`). Testes que dependiam do fallback passam
   a configurar explicitamente.

## Onda 1 — Prova social e alavancas comerciais (B2C)

### Avaliação de curso

4. Só avalia quem tem **matrícula com acesso ativo** (ativa ou concluída, não
   expirada, não reembolsada) naquele curso; instrutor não avalia o próprio
   curso. **Uma avaliação por matrícula** (unique no banco), editável pelo
   aluno — editar não desoculta avaliação moderada.
5. Nota 1–5 + comentário opcional (máx. 1000 caracteres). Publica na hora
   (plataforma de cursos reage assim); **moderação simples no admin**
   (`/admin/avaliacoes`): ocultar/reexibir com registro de quem ocultou.
   Avaliação oculta sai da média, da contagem e da lista pública.
6. Média e contagem **reais** (só visíveis) no catálogo e na página do curso.
   Sem avaliação = **sem estrela** (nada de número inventado). Reembolso não
   apaga a avaliação já feita, mas matrícula reembolsada não avalia nem edita.

### Wishlist / favoritos

7. Favoritar só curso **independente publicado e aprovado** (o que está no
   catálogo), com conta logada; visitante é levado ao login. Um favorito por
   aluno/curso (unique), alterna no clique. Área **Meus favoritos**
   (`/aluno/favoritos`) lista só os do dono, com remoção; curso que sair do
   catálogo continua listado como indisponível, sem link de compra.

### Cupom de desconto

8. Dois donos: **plataforma** (admin cria em `/admin/cupons`, vale pra
   qualquer curso independente) e **instrutor** (cria em `/instrutor/cupons`,
   vale **só nos cursos dele** — cupom de outro instrutor não aplica).
   Percentual (1–90%) ou fixo (centavos), janela de validade opcional,
   limite total de usos opcional, ativar/desativar. Código único global,
   maiúsculas, sem espaços.
9. **Um uso por aluno** por cupom (padrão de plataforma de cursos contra
   abuso), além do limite total. O uso é **reservado na criação do pedido**
   com incremento condicional atômico (padrão Fase 13): dois checkouts
   simultâneos não furam o limite. Pagamento recusado/cancelado **libera** a
   reserva; **reembolso não devolve** o cupom (anti-abuso, registrado).
10. Pedido guarda **snapshot**: `coupon_id`, código, desconto e valor
    original; `amount_cents` continua sendo o valor efetivamente pago — é
    ele que o webhook confere, então webhook/reembolso/idempotência da
    Fase 13 não mudam. **Comissão de 30% sobre o valor efetivamente pago**
    (decisão do plano de ondas).
11. Cupom **não zera** o pedido: desconto tem teto pra sobrar no mínimo
    R$ 1,00 (curso gratuito já tem fluxo próprio sem checkout). Cupom em
    curso gratuito é recusado com mensagem clara.
12. Checkout: campo de cupom no card de compra da página do curso, com
    prévia honesta (aplicar → preço original riscado, desconto e total)
    antes de pagar; a validação de verdade acontece de novo no servidor ao
    criar o pedido. Pedido pendente reaproveitado com cupom diferente é
    atualizado (libera a reserva antiga, reserva a nova) em vez de duplicar.

### Migrations

`2027_01_02_000001` avaliações, `000002` favoritos, `000003` cupons,
`000004` snapshot de cupom em `course_orders`. Todas reversíveis.

## Fora desta entrega

Ondas 2–6 (comunidade, aula ao vivo, LGPD/2FA, trial B2B, tempo real) e a
etapa de hospedagem seguem no plano de ondas. Split automático, WhatsApp e
ML continuam dependentes externos registrados.
