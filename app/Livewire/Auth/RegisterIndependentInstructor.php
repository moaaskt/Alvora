<?php

namespace App\Livewire\Auth;

use App\Enums\UserRole;
use App\Models\InstructorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

class RegisterIndependentInstructor extends Component
{
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $headline = '';
    public string $specialties = '';
    public string $website_url = '';
    public string $bio = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $accept_terms = false;

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'headline' => 'required|string|min:5|max:160',
            'specialties' => 'nullable|string|max:500',
            'website_url' => 'nullable|url|max:2048',
            'bio' => 'nullable|string|max:2000',
            'password' => 'required|string|min:8|confirmed',
            'accept_terms' => 'accepted',
        ];
    }

    protected array $messages = [
        'name.required' => 'Informe seu nome completo.',
        'email.required' => 'Informe seu e-mail.',
        'email.unique' => 'Este e-mail já está cadastrado. Faça login para continuar.',
        'headline.required' => 'Conte em uma frase sua especialidade.',
        'password.required' => 'Crie uma senha de acesso.',
        'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
        'password.confirmed' => 'A confirmação de senha não confere.',
        'accept_terms.accepted' => 'É necessário aceitar os termos para solicitar o perfil.',
    ];

    public function register()
    {
        $validated = $this->validate();

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => trim($validated['phone']) ?: null,
                'bio' => trim($validated['bio']) ?: null,
                'job_title' => trim($validated['headline']),
                'password' => Hash::make($validated['password']),
                'company_id' => null,
                'role' => UserRole::INSTRUCTOR,
                'is_active' => true,
            ]);

            $specialties = collect(explode(',', $validated['specialties'] ?? ''))
                ->map(fn ($item) => trim($item))
                ->filter()
                ->unique()
                ->take(12)
                ->values()
                ->all();

            InstructorProfile::create([
                'user_id' => $user->id,
                'headline' => trim($validated['headline']),
                'specialties' => $specialties ?: null,
                'website_url' => trim($validated['website_url']) ?: null,
                'onboarding_status' => InstructorProfile::STATUS_PENDING,
                'commission_rate_bps' => 3000,
                'is_public' => false,
            ]);

            return $user;
        });

        Auth::login($user);
        session()->regenerate();
        session()->flash('message', 'Solicitação enviada. Seu perfil de instrutor independente aguarda aprovação da Alvora.');

        return redirect()->route('dashboard');
    }

    public function render()
    {
        return view('livewire.auth.register-independent-instructor')->layout('layouts.guest', [
            'title' => 'Ensinar na Alvora — Instrutor Independente',
            'theme' => 'editorial',
            'hideNav' => true,
        ]);
    }
}
