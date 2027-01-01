<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Fase 12 — preferências reais, persistidas e respeitadas pelo motor. */
class Notifications extends Component
{
    public bool $email_announcements = true;
    public bool $email_course_updates = true;
    public bool $email_assessments = true;
    public bool $email_interventions = false;
    public bool $intervention_opt_out = false;

    public function mount(): void
    {
        $user = Auth::user();
        $this->email_announcements = (bool) $user->notificationPreference('email_announcements');
        $this->email_course_updates = (bool) $user->notificationPreference('email_course_updates');
        $this->email_assessments = (bool) $user->notificationPreference('email_assessments');
        $this->email_interventions = (bool) $user->notificationPreference('email_interventions');
        $this->intervention_opt_out = (bool) $user->notificationPreference('intervention_opt_out');
    }

    public function savePreferences(): void
    {
        Auth::user()->forceFill([
            'notification_preferences' => [
                'email_announcements' => $this->email_announcements,
                'email_course_updates' => $this->email_course_updates,
                'email_assessments' => $this->email_assessments,
                'email_interventions' => $this->email_interventions && ! $this->intervention_opt_out,
                'intervention_opt_out' => $this->intervention_opt_out,
            ],
        ])->save();

        $this->dispatch('toast', type: 'success', title: 'Preferências salvas!', message: 'Suas preferências de notificações foram atualizadas e já estão valendo.');
    }

    public function render()
    {
        $user = Auth::user();
        $layout = match ($user?->role?->value ?? '') {
            'admin_alvora' => 'layouts.admin',
            'student' => 'layouts.student',
            default => 'layouts.instructor',
        };

        return view('livewire.settings.notifications', [
            'user' => $user,
        ])->layout($layout, [
            'title' => 'Notificações — Configurações',
            'breadcrumb' => 'Configurações > Notificações',
        ]);
    }
}
