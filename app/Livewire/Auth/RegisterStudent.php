<?php

namespace App\Livewire\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

/** Cadastro público do aluno B2C: sem empresa, compra no catálogo. */
class RegisterStudent extends Component
{
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $accept_terms = false;

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'accept_terms' => 'accepted',
        ];
    }

    protected array $messages = [
        'name.required' => 'Informe seu nome completo.',
        'email.required' => 'Informe seu e-mail.',
        'email.unique' => 'Este e-mail já está cadastrado. Faça login para continuar.',
        'password.required' => 'Crie uma senha de acesso.',
        'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
        'password.confirmed' => 'A confirmação de senha não confere.',
        'accept_terms.accepted' => 'É necessário aceitar os termos para criar a conta.',
    ];

    public function register()
    {
        $validated = $this->validate();

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'company_id' => null,
            'role' => UserRole::STUDENT,
            'is_active' => true,
        ]);

        Auth::login($user);
        session()->regenerate();

        return redirect()->intended(route('catalog.index'));
    }

    public function render()
    {
        return view('livewire.auth.register-student')->layout('layouts.guest', [
            'title' => 'Criar conta — Alvora',
            'theme' => 'editorial',
            'hideNav' => true,
        ]);
    }
}
