<div align="center">

# Alvora

**LMS B2B + B2C com IA anti-evasão: prevê quem vai abandonar o treinamento e intervém antes que aconteça.**

![Tests](https://img.shields.io/badge/tests-350%20passed%20%C2%B7%201626%20assertions-brightgreen?logo=phpunit&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

</div>

---

## O problema

A evasão em EAD no Brasil chega a **41,6%**. Plataformas tradicionais só mostram o abandono *depois* que ele acontece. A Alvora calcula um **Score de Risco de Evasão (0–100)** por colaborador e dispara intervenções automáticas via IA **antes** da desistência.


## Por que a Alvora é diferente

- **Predição, não relatório:** o score é recalculado automaticamente a cada 6 horas (scheduler + job em fila) e score alto (≥ 70) dispara alerta e intervenção; a Sala de Situação mostra o ranking de risco ao RH.
- **Intervenção ativa:** score alto aciona o `EvasionInterventionService`, que gera uma mensagem personalizada por IA, sem depender de ação manual do RH.
- **IA resiliente:** chat em baixa latência via Groq; análises e geração de currículo via OpenRouter com **fallback em cascata** (DeepSeek R1 → Llama 3.3 → Qwen 3). Um provedor fora do ar não derruba o produto.

## Como o score é calculado

| Fator | Peso | Sinal |
|---|---|---|
| Inatividade | 35% | Dias sem acesso (0 → 14+ dias) |
| Estagnação | 25% | Dias sem concluir aula |
| Desempenho em quiz | 20% | `100 − nota média` |
| Desvio de pares | 20% | Distância abaixo da média de conclusões da empresa |

Faixas: **baixo** 0–39 · **médio** 40–69 · **alto** 70–100. Cada cálculo persiste o `breakdown` por fator em `risk_scores`, tornando o score auditável.
Implementação: [`EvasionRiskCalculatorService`](app/Services/EvasionRiskCalculatorService.php).

## Stack

![Laravel](https://img.shields.io/badge/Laravel_13-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire_4-FB70A9?logo=livewire&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind_CSS-06B6D4?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-646CFF?logo=vite&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL_8-4479A1?logo=mysql&logoColor=white)
![Redis](https://img.shields.io/badge/Redis_7-DC382D?logo=redis&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_multi--stage-2496ED?logo=docker&logoColor=white)
![Groq](https://img.shields.io/badge/Groq_API-F55036)
![OpenRouter](https://img.shields.io/badge/OpenRouter-6467F2)
![Mercado Pago](https://img.shields.io/badge/Mercado_Pago-00B1EA?logo=mercadopago&logoColor=white)
![PHPUnit](https://img.shields.io/badge/PHPUnit-3776AB?logo=php&logoColor=white)

DomPDF para certificados.

## Funcionalidades

**Admin (plataforma)**
- Gestão de faturamento e assinaturas das empresas clientes
- Checkout e webhooks via Mercado Pago
- Health check da infraestrutura (`/api/health`)

**RH (empresa)**
- **Sala de Situação:** painel com score de risco e alertas por colaborador
- Convite e gestão de colaboradores (aceite por token)
- Trilhas de aprendizado por equipe
- **Insights executivos por IA** sobre engajamento da empresa
- Faturamento e plano contratado

**Instrutor**
- Editor de cursos, módulos e aulas (curriculum builder)
- **Gerador de currículo por IA** a partir de um tema
- Editor de quizzes com tentativas e nota

**Aluno**
- Dashboard com progresso e cursos matriculados
- Player de aulas com registro de conclusão
- Quizzes com correção automática
- Certificado em PDF (DomPDF)
- **Tutor IA** (drawer de chat em tempo real via Groq)

**IA**
- Score de risco de evasão com breakdown auditável
- Intervenção automática em risco alto (alerta + mensagem gerada)
- Fallback em cascata entre modelos ([`OpenRouterResilientService`](app/Services/OpenRouterResilientService.php))
- Chat de baixa latência ([`GroqAiService`](app/Services/GroqAiService.php))


## Arquitetura

```
 Browser (Blade + Livewire 4 + Tailwind)
        │  HTTP
        ▼
 ┌──────────────────────────────┐        ┌──────────────────┐
 │ app: FrankenPHP (artisan     │◄──────►│ MySQL 8          │
 │  serve) · Livewire · Services│        └──────────────────┘
 └──────┬───────────────┬───────┘        ┌──────────────────┐
        │ dispatch      │                │ Redis 7          │
        ▼               ▼                │ cache·fila·sessão│
 ┌─────────────┐  ┌───────────┐          └──────────────────┘
 │ worker      │  │ scheduler │
 │ queue:work  │  │ score 6/6h│
 └──────┬──────┘  └───────────┘
        │ CalculateEvasionRiskJob (agendado)
        ▼
 EvasionRiskCalculatorService ──► score ≥ 70
        │                              │
        │                   EvasionRiskAlertEvent
        │                   EvasionInterventionService
        ▼                              ▼
   risk_scores              OpenRouter (cascata) / Groq
```

```
app/
├── Livewire/{Admin,Auth,Company,Instructor,Student}   # UI por papel
├── Services/    # Risco, Intervenção, Groq, OpenRouter, MercadoPago, Certificado
├── Jobs/        # CalculateEvasionRiskJob
├── Events/      # EvasionRiskAlertEvent, NewInterventionDispatchedEvent
└── Models/ · Enums/ · Traits/
```

Papéis controlados por middleware `role:` (aluno, instrutor, `company_admin`, admin).

## Rodando localmente

Pré-requisitos: Docker e Docker Compose.

```bash
git clone https://github.com/moaaskt/alvora.git && cd alvora
cp .env.example .env
# gere uma APP_KEY (ex.: base64:...) e preencha no .env
docker compose up -d --build
```

O container `app` roda as migrations no boot (`RUN_MIGRATIONS=true`).
Serviços: `app` (:8000), `worker` (filas), `scheduler` (recálculo do score a cada 6h), `mysql` e `redis` (só loopback). Horizon/Reverb/Octane não são dependências instaladas.

- App: http://localhost:8000
- Health: http://localhost:8000/api/health

Testes:

```bash
docker compose exec app php artisan test
# Tests: 350 passed, 1 skipped (1626 assertions)
```

## Variáveis de ambiente

Além das padrão do Laravel (`.env.example`), adicione:

```dotenv
APP_KEY=                       # obrigatória (php artisan key:generate --show)
APP_URL=http://localhost:8000

# Banco / Redis (senhas obrigatórias, sem default no compose)
DB_DATABASE=alvora
DB_USERNAME=alvora
DB_PASSWORD=secret
DB_ROOT_PASSWORD=root_secret

# IA
GROQ_API_KEY=
GROQ_MODEL=llama-3.3-70b-versatile
OPENROUTER_API_KEY=

# Pagamentos
MERCADO_PAGO_ACCESS_TOKEN=
MERCADO_PAGO_PUBLIC_KEY=
MERCADO_PAGO_WEBHOOK_SECRET=
```

Sem as chaves de IA/pagamento a aplicação sobe normalmente e os recursos dependentes degradam; em produção, webhook do Mercado Pago sem secret é recusado e o seeder demo não roda sem `SEED_DEMO_PASSWORD` explícita.

## Licença

MIT © Alvora
