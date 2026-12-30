<?php

namespace App\Livewire\Company;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningTrack;
use App\Models\LessonProgress;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\OpenRouterResilientService;
use Livewire\Component;

class AiExecutiveInsights extends Component
{
    public ?string $executiveSummary = null;
    public ?string $modelUsed = null;
    public bool $isRefreshing = false;
    public string $searchTrack = '';

    public function mount(): void
    {
        $this->loadCachedOrGenerateSummary();
    }

    public function refreshInsights(): void
    {
        $this->isRefreshing = true;
        $this->generateSummary();
        $this->isRefreshing = false;
        session()->flash('success', 'Diagnóstico executivo de IA atualizado com sucesso!');
        $this->dispatch('toast', message: 'Diagnóstico executivo de IA atualizado com sucesso!', type: 'success');
    }

    public function exportReport()
    {
        $company = auth()->user()->company;
        $metrics = $this->calculateMetrics();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="alvora_insights_roi_' . date('Y-m-d_His') . '.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($company, $metrics) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['Métrica Executiva ALVORA', 'Valor', 'Observação'], ';');

            fputcsv($handle, ['Organização', $company?->name ?? 'Acme Corp', 'Tenant Ativo'], ';');
            fputcsv($handle, ['Total de Colaboradores', $metrics['totalUsers'], 'Colaboradores matriculados'], ';');
            fputcsv($handle, ['Taxa Geral de Conclusão', $metrics['completionRate'] . '%', 'Aulas e módulos corporativos'], ';');
            fputcsv($handle, ['Colaboradores em Zona Segura', $metrics['safeUsersCount'] . ' (' . $metrics['safeUsersPercent'] . '%)', 'Baixo risco de abandono'], ';');
            fputcsv($handle, ['Colaboradores em Risco Alto', $metrics['highRiskCount'] . ' (' . $metrics['highRiskPercent'] . '%)', 'Score preditivo > 70 pts'], ';');
            fputcsv($handle, ['Score Médio de Evasão', $metrics['avgRiskScore'] . ' pts', 'Telemetria IA Groq & OpenRouter'], ';');
            fputcsv($handle, ['ROI Estimado de Treinamento', '+' . $metrics['roiPercent'] . '%', 'Retorno financeiro de retenção'], ';');
            fputcsv($handle, ['Valor Bruto Poupado (Turnover)', 'R$ ' . number_format($metrics['grossSavings'], 2, ',', '.'), 'Base: R$ 12.000 por contratação evitada'], ';');
            fputcsv($handle, ['Investimento Anual no Alvora', 'R$ ' . number_format($metrics['annualInvestment'], 2, ',', '.'), 'Plano corporativo'], ';');
            fputcsv($handle, ['Resultado Financeiro Líquido', 'R$ ' . number_format($metrics['netSavings'], 2, ',', '.'), 'Capital economizado com IA preditiva'], ';');

            fclose($handle);
        };

        $this->dispatch('toast', message: 'Relatório Executivo ALVORA gerado com sucesso!', type: 'success');
        return response()->stream($callback, 200, $headers);
    }

    protected function loadCachedOrGenerateSummary(): void
    {
        $this->generateSummary();
    }

    protected function generateSummary(): void
    {
        $company = auth()->user()->company;
        if (!$company) return;

        $metrics = $this->calculateMetrics();

        $prompt = <<<PROMPT
Você é o Consultor Estratégico de Aprendizagem & People Analytics do ALVORA.
Analise a telemetria corporativa desta organização e forneça um Diagnóstico Executivo de Retenção e ROI de Treinamento em 3 parágrafos objetivos:
1. Diagnóstico do Engajamento & Risco de Evasão
2. Gargalos Identificados e Impacto nos Treinamentos
3. Três Recomendações Prioritárias para o RH

Métricas Atuais da Empresa ({$company->name}):
- Total de Colaboradores: {$metrics['totalUsers']}
- Total de Matrículas Ativas: {$metrics['totalEnrollments']}
- Aulas Concluídas: {$metrics['completedLessons']}
- Taxa Geral de Conclusão: {$metrics['completionRate']}%
- Colaboradores em Alto Risco de Abandono: {$metrics['highRiskCount']} ({$metrics['highRiskPercent']}%)
- Média do Score de Risco: {$metrics['avgRiskScore']}/100

Escreva em tom executivo, fundamentado em dados e orientado à retenção ativa.
PROMPT;

        $result = app(OpenRouterResilientService::class)->complete($prompt, ['temperature' => 0.4]);
        $summary = $result['content'];

        // Fase 12: fallback só com número real da empresa. Sem dado
        // suficiente, diz isso em vez de inventar.
        if (str_starts_with(trim($summary), '{') || str_contains($summary, '"modules":') || trim($summary) === '') {
            if ($metrics['totalUsers'] === 0 || $metrics['scoredEnrollments'] === 0) {
                $summary = "Ainda não há dados suficientes de {$company->name} para um diagnóstico executivo: "
                    . "{$metrics['totalUsers']} colaboradores e {$metrics['scoredEnrollments']} matrículas com score calculado. "
                    . 'Assim que o recálculo contínuo tiver histórico, este painel mostra risco, conclusão e retorno das intervenções com números reais.';
            } else {
                $summary = "A telemetria de {$company->name} acompanha {$metrics['totalUsers']} colaboradores em "
                    . "{$metrics['totalEnrollments']} matrículas corporativas. O score médio de risco está em "
                    . "{$metrics['avgRiskScore']} pontos, com {$metrics['highRiskCount']} matrículas em risco alto "
                    . "({$metrics['highRiskPercent']}%) e taxa de conclusão de {$metrics['completionRate']}%."
                    . "\n\nDas intervenções enviadas, {$metrics['returnedCount']} geraram retorno aos estudos em até 7 dias "
                    . "({$metrics['returnRate']}% das entregues). Recomendações: acompanhar os alertas da Sala de Situação, "
                    . 'priorizar quem está em risco alto e revisar trilhas com baixa conclusão.';
            }
        }

        $this->executiveSummary = $summary;
        $this->modelUsed = $result['model_used'];
    }

    protected function calculateMetrics(): array
    {
        $company = auth()->user()->company;
        $companyId = auth()->user()->company_id;

        // Fase 12: tudo só do contexto corporativo, por matrícula.
        $totalUsers = User::where('company_id', $companyId)->where('role', 'student')->count();
        $enrollments = Enrollment::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->get(['id', 'status', 'progress_percent']);
        $totalEnrollments = $enrollments->count();
        $completedLessons = LessonProgress::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereNotNull('completed_at')->count();

        $latestScores = RiskScore::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('context_type', RiskScore::CONTEXT_CORPORATE)
            ->whereIn('id', function ($query) use ($companyId) {
                $query->selectRaw('MAX(id)')->from('risk_scores')
                    ->where('company_id', $companyId)
                    ->where('context_type', RiskScore::CONTEXT_CORPORATE)
                    ->groupBy('enrollment_id');
            })
            ->get(['score', 'level']);

        $scoredEnrollments = $latestScores->count();
        $highRiskCount = $latestScores->where('level', 'high')->count();
        $avgRiskScore = $scoredEnrollments > 0 ? (int) round($latestScores->avg('score')) : 0;
        $highRiskPercent = $scoredEnrollments > 0 ? round(($highRiskCount / $scoredEnrollments) * 100) : 0;

        // Conclusão real: progresso médio das matrículas corporativas.
        $completionRate = $totalEnrollments > 0
            ? (int) round($enrollments->avg('progress_percent'))
            : 0;

        $safeUsersCount = max(0, $scoredEnrollments - $highRiskCount);
        $safeUsersPercent = $scoredEnrollments > 0 ? round(($safeUsersCount / $scoredEnrollments) * 100) : 0;

        // Retorno medido das intervenções (atividade em até 7 dias).
        $deliveredCount = \App\Models\AiIntervention::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('context_type', RiskScore::CONTEXT_CORPORATE)
            ->whereNotNull('delivered_at')
            ->count();
        $returnedCount = \App\Models\AiIntervention::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('context_type', RiskScore::CONTEXT_CORPORATE)
            ->whereNotNull('returned_at')
            ->count();
        $returnRate = $deliveredCount > 0 ? (int) round(($returnedCount / $deliveredCount) * 100) : 0;

        // Financeiro só com premissa explícita e retorno medido — sem
        // inventar economia quando ninguém voltou ainda.
        $subscriptionAmount = (float) ($company?->activeSubscription()?->amount ?? 0);
        $annualInvestment = $subscriptionAmount * 12;
        $costPerTurnover = 12000.00;
        $savedEmployeesCount = $returnedCount;
        $grossSavings = $savedEmployeesCount * $costPerTurnover;
        $netSavings = $grossSavings - $annualInvestment;
        $roiPercent = $annualInvestment > 0 && $grossSavings > 0
            ? (int) round((($grossSavings - $annualInvestment) / $annualInvestment) * 100)
            : 0;

        return [
            'totalUsers' => $totalUsers,
            'totalEnrollments' => $totalEnrollments,
            'scoredEnrollments' => $scoredEnrollments,
            'completedLessons' => $completedLessons,
            'highRiskCount' => $highRiskCount,
            'highRiskPercent' => $highRiskPercent,
            'avgRiskScore' => $avgRiskScore,
            'completionRate' => $completionRate,
            'safeUsersCount' => $safeUsersCount,
            'safeUsersPercent' => $safeUsersPercent,
            'deliveredCount' => $deliveredCount,
            'returnedCount' => $returnedCount,
            'returnRate' => $returnRate,
            'subscriptionAmount' => $subscriptionAmount,
            'annualInvestment' => $annualInvestment,
            'costPerTurnover' => $costPerTurnover,
            'savedEmployeesCount' => $savedEmployeesCount,
            'grossSavings' => $grossSavings,
            'netSavings' => $netSavings,
            'roiPercent' => $roiPercent,
        ];
    }

    public function render()
    {
        $companyId = auth()->user()->company_id;
        $metrics = $this->calculateMetrics();

        // Get tracks or fallback courses
        $tracksQuery = LearningTrack::where('company_id', $companyId)->withCount('courses');
        if (!empty($this->searchTrack)) {
            $tracksQuery->where('title', 'like', "%{$this->searchTrack}%")
                ->orWhere('department', 'like', "%{$this->searchTrack}%");
        }
        $tracks = $tracksQuery->get();

        return view('livewire.company.ai-executive-insights', [
            'metrics' => $metrics,
            'tracks' => $tracks,
        ])->layout('layouts.instructor', [
            'title' => 'Insights Executivos & ROI — ALVORA',
            'breadcrumb' => 'Insights Executivos & ROI',
        ]);
    }
}
