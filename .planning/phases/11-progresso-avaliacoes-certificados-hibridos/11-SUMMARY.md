# Fase 11 — Progresso, Avaliações e Certificados Híbridos · SUMMARY

**Status:** fechada na branch separada `fase-11-certificados` (base: `developer` publicada `79ce16e`, Fase 10 fechada), aguardando merge do Moacir.
**Autorização:** 2026-12-28 21:49 BRT — "aprovado mestre, faça em uma branch separada, pode ser?" Decisões delegadas como na Fase 10, registradas em `11-01-PLAN.md`.
**Centro da fase (palavras do Moacir):** certificado bem fácil de usar, simples e fácil de fazer, máxima experiência pro usuário não passar dificuldade.

## O que foi construído, por wave

### Wave 0 — Fundação
- Migration `2026_12_28_000002_phase11_hybrid_certificates`: template com dono (`owner_user_id`), config de certificado no curso/trilha (ligado por padrão, modelo, carga, emissor), certificado com status (`issued`/`revoked`/`superseded`), `active_key`, vínculo com matrícula/pedido/trilha, emissor e auditoria de revogação.
- Sai a unicidade rígida aluno+curso; entra **um válido por matrícula e por aluno+curso** (`active_key`), permitindo histórico e reemissão legítima sem reutilizar código.
- `CertificateService::requirements()` acionável: o que cumpriu, o que falta em PT-BR e próximo passo com URL — nunca só um bool.
- Emissão automática e idempotente ao concluir (listener de progresso, quiz aprovado, trilha completa), com e-mail de conquista (sem anexo) e rede de segurança `certificates:reconcile` diária.
- Reembolso/chargeback **revoga** o certificado da compra; revogação/reemissão auditadas (ator, motivo, código novo, anterior substituído).
- QR Code real (`bacon/bacon-qr-code`) no PDF e na carteira.

### Wave 1 — Aluno
- Carteira **Meus Certificados** (`/aluno/certificados`) B2B+B2C junta: download em 1 clique, copiar link, compartilhar (menu nativo), LinkedIn, QR, seção "Quase lá" com checklist e próximo passo, histórico de revogados/substituídos em linguagem simples.
- Player com jornada do certificado sempre visível (aulas/quizzes, baixar, quiz pendente); quiz aprovado leva ao certificado; dashboard com atalho; trilhas mostram certificado por curso e o final da trilha.
- Verificação pública mínima com `noindex` (header + meta): válido/revogado/substituído/não localizado, só aluno, emissor, curso/trilha, carga, data e código — sem e-mail, nota ou motivo de revogação. Avisos históricos de snapshot preservados.

### Wave 2 — Instrutor/empresa (fácil de fazer)
- Seção **Certificado** no editor do curso: ligado por padrão, regra em uma frase, **3 modelos prontos em 1 clique** (Alvora Essencial, Instrutor em destaque, Corporativo limpo) com **prévia ao vivo**, emissor e carga opcionais (carga automática pela soma das aulas), editor visual avançado opcional.
- Instrutor independente com template próprio; resolução previsível: modelo do curso → padrão do instrutor/empresa → Alvora. Trocar modelo vale só para novos certificados.
- Desligar o certificado não invalida os já emitidos.

### Wave 3 — Central de emitidos
- `/instrutor/certificados`, `/empresa/certificados` e `/admin/certificados/emitidos` com escopo por dono (instrutor só os próprios cursos, empresa só o tenant, admin tudo).
- Busca/filtro por status, emitir para elegíveis em lote, reenviar link, **ZIP de PDFs** e **CSV**, revogar e reemitir com motivo/nome corrigido — um item com problema não derruba o lote.

### Wave 4 — Jornada sem beco
- Checklist e próximo passo em player, quiz, carteira, dashboard e trilhas; certificado final de trilha automático; reconciliação agendada; overflow mobile do cabeçalho do editor corrigido.

## Validação
- Suíte completa: **382 testes, 381 aprovados, 1 skipped** (concorrência em SQLite, Fase 13), **0 falhas**, 1806 assertions. 10 testes novos em `Phase11HybridCertificatesTest`: emissão automática + e-mail + idempotência, quiz pendente acionável, revogação por reembolso, reemissão com nome corrigido sem reutilizar código, carteira B2B+B2C e isolamento de download, template próprio do instrutor, lote/CSV/ZIP com escopo, certificado final de trilha, verificação pública mínima/noindex, certificado desligado.
- Contratos antigos preservados: frases históricas da verificação, avisos de snapshot, download legado, concorrência de emissão (unique composta), templates globais ocultos ao tenant.
- `npm run build` verde. App local com dados demo; prints desktop+mobile em `~/workspace/your_files/alvora-prints/fase11/`, **overflow-x = 0** em todas as telas.

## Critérios de facilidade (brief) — conferidos
- Instrutor: zero configuração obrigatória; personalizar = escolher modelo (1 clique) + salvar, com prévia ao vivo; avançado opcional.
- Aluno: concluiu, recebeu — sem pedir a ninguém; download em 1 clique; "quase lá" diz exatamente o que falta e leva ao próximo passo.
- Empresa/admin: central única com lote, ZIP/CSV, reenvio, revogação e reemissão sem caçar aluno por aluno.

## Pendências / fora de escopo
- Concorrência multi-processo em MySQL continua Fase 13 (migration provada em SQLite).
- Sem ICP-Brasil, marketplace de modelos, certificado físico ou arte por IA.
- Merge `fase-11-certificados → developer/master` é do Moacir; Alvora fora de produção, sem urgência. Deploy futuro roda a migration da Fase 11.
- Nota de ambiente: a aprovação do `composer require bacon/bacon-qr-code` expirou durante a execução; o pacote e as mudanças em `composer.json`/`composer.lock` estão no commit e a suíte roda com ele — registrar para ciência do Moacir.
