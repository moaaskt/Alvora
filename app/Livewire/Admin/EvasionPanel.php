<?php

namespace App\Livewire\Admin;

use App\Models\AiIntervention;
use App\Models\RiskScore;
use App\Services\EvasionSettingsService;
use Livewire\Component;

/**
 * Fase 12 — painel agregado do motor de evasão no admin.
 * Só números agregados por contexto, sem dado individual de aluno.
 */
class EvasionPanel extends Component
{
    public bool $auto_corporate = true;
    public bool $auto_independent = true;
    public int $daily_cap = 500;
    public ?string $feedback = null;

    public function mount(): void
    {
        $settings = app(EvasionSettingsService::class)->all();
        $this->auto_corporate = (bool) $settings['auto_corporate'];
        $this->auto_independent = (bool) $settings['auto_independent'];
        $this->daily_cap = (int) $settings['daily_cap'];
    }

    public function saveSettings(): void
    {
        $this->validate(['daily_cap' => 'required|integer|min:0|max:100000']);
        app(EvasionSettingsService::class)->save([
            'auto_corporate' => $this->auto_corporate,
            'auto_independent' => $this->auto_independent,
            'daily_cap' => $this->daily_cap,
        ]);
        $this->feedback = 'Interruptores salvos. Valem a partir do próximo recálculo, sem deploy.';
    }

    public function render()
    {
        $contexts = collect(['corporate' => 'Corporativo (B2B)', 'independent' => 'Independente (B2C)'])
            ->map(function ($label, $context) {
                $latest = RiskScore::withoutGlobalScopes()
                    ->where('context_type', $context)
                    ->whereIn('id', function ($query) use ($context) {
                        $query->selectRaw('MAX(id)')->from('risk_scores')
                            ->where('context_type', $context)
                            ->groupBy('enrollment_id');
                    })
                    ->get(['score', 'level']);
                $interventions = AiIntervention::withoutGlobalScopes()->where('context_type', $context);

                return [
                    'label' => $label,
                    'scored' => $latest->count(),
                    'high' => $latest->where('level', 'high')->count(),
                    'medium' => $latest->where('level', 'medium')->count(),
                    'low' => $latest->where('level', 'low')->count(),
                    'sent' => (clone $interventions)->count(),
                    'delivered' => (clone $interventions)->whereNotNull('delivered_at')->count(),
                    'viewed' => (clone $interventions)->whereNotNull('read_at')->count(),
                    'returned' => (clone $interventions)->whereNotNull('returned_at')->count(),
                ];
            });

        return view('livewire.admin.evasion-panel', ['contexts' => $contexts])
            ->layout('layouts.admin', [
                'title' => 'Motor de Evasão — ALVORA',
                'breadcrumb' => 'Motor de Evasão',
            ]);
    }
}
