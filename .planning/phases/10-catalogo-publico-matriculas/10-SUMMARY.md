# Fase 10 — Summary

Status: **fechada na branch `developer`** (merge pra `master` é do Moacir;
Alvora fora de produção).

## Entregue

- Catálogo público `/catalogo` (busca, categoria, preço, ordenação) só com
  curso independente publicado e aprovado; página do curso com preço real,
  instrutor, currículo e CTA de compra; página pública do instrutor.
- Cadastro público de aluno B2C `/cadastro`, sem empresa.
- Pedido próprio `course_orders` com snapshot de comissão (30%), checkout
  Mercado Pago (Pix/cartão), webhook idempotente com conferência de valor,
  matrícula vitalícia liberada só com pagamento aprovado.
- Curso gratuito com matrícula direta; player de curso independente exige
  matrícula ativa (sem auto-matrícula); reembolso em 7 dias e chargeback
  revogam o acesso.
- Repasse: chave Pix criptografada em repouso e mascarada na exibição,
  venda paga bloqueada sem repasse configurado, extrato do instrutor e
  visão admin de pedidos com baixa manual de repasse.
- Aluno: Minhas Compras com solicitação de reembolso; Meu Aprendizado só
  com matrículas de acesso ativo.
- Isolamento B2B × B2C testado nos dois sentidos.

## Decisões (delegadas pelo Moacir em 28/12/2026)

Acesso vitalício, comissão de 30%, gratuito sem checkout, reembolso em
7 dias, repasse manual via Pix antes do split automático. Detalhe e
porquês no `10-01-PLAN.md`.

## Validação

- Suíte completa: 372 testes, 371 aprovados, 1 skipped (concorrência de
  certificados em SQLite, Fase 13), 0 falhas, 1751 assertions.
- 12 testes novos da fase (catálogo, cadastro, gratuito, player bloqueado,
  checkout/comissão, bloqueio sem repasse, webhook idempotente e valor
  divergente, reembolso na janela e fora dela, chargeback, Pix
  criptografado, baixa de repasse, isolamento).
- Build verde; prints desktop/mobile em
  `~/workspace/your_files/alvora-prints/fase10/`, overflow-x = 0.

## Variáveis de ambiente

Nenhuma nova. A compra reusa `MERCADO_PAGO_ACCESS_TOKEN` e
`MERCADO_PAGO_WEBHOOK_SECRET` já documentadas; a chave Pix é criptografada
com a `APP_KEY` existente — trocar a `APP_KEY` sem recriptografar torna as
chaves Pix ilegíveis. Num deploy futuro: rodar a migration da Fase 10.
