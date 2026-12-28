<div class="min-h-screen w-full flex flex-col lg:grid lg:grid-cols-12 bg-[#F8FAFC]">
    <div class="lg:col-span-5 bg-[#0F172A] text-white flex flex-col justify-between p-6 sm:p-10 lg:p-12 relative overflow-hidden border-b lg:border-b-0 lg:border-r border-slate-800">
        <img src="{{ asset('images/login/img-login.jpg') }}" alt="Ambiente de capacitação" class="absolute inset-0 w-full h-full object-cover object-center pointer-events-none">
        <div class="absolute inset-0 bg-gradient-to-b from-[#0F172A]/90 via-[#0F172A]/85 to-[#0F172A]/95 pointer-events-none"></div>
        <div class="relative z-10 flex items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="flex items-center space-x-3 group focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg p-1">
                <img src="{{ asset('images/logo-symbol.png') }}" alt="ALVORA" class="h-8 w-auto shrink-0">
                <div class="flex flex-col justify-center">
                    <span class="font-bold text-xl tracking-tight text-white leading-none">ALVORA</span>
                    <span class="text-[9px] uppercase tracking-[0.18em] text-blue-300/80 font-semibold mt-0.5">Corporate EdTech</span>
                </div>
            </a>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-500/15 border border-blue-400/25 text-blue-300 text-xs font-medium">
                <span class="w-1.5 h-1.5 rounded-full bg-blue-400"></span>
                Instrutor independente
            </span>
        </div>

        <div class="relative z-10 my-8 lg:my-auto max-w-lg hidden lg:block space-y-6">
            <div class="space-y-3">
                <span class="text-xs uppercase tracking-widest font-semibold text-blue-400">Ensine com a Alvora</span>
                <h2 class="text-3xl xl:text-4xl font-extrabold text-white tracking-tight leading-tight">Seu conhecimento, seu curso, sua audiência.</h2>
                <p class="text-slate-400 text-sm leading-relaxed">Solicite seu perfil de instrutor independente. Depois da aprovação, você cria cursos próprios, define o preço e acompanha a revisão de publicação no mesmo painel da Alvora.</p>
            </div>
            <div class="pt-4 space-y-3 border-t border-slate-800/80 text-xs text-slate-300">
                <p><strong class="text-white">1.</strong> Cadastro e análise do perfil</p>
                <p><strong class="text-white">2.</strong> Criação do curso e da grade curricular</p>
                <p><strong class="text-white">3.</strong> Revisão Alvora antes da publicação</p>
            </div>
        </div>

        <div class="relative z-10 flex items-center justify-between text-xs text-slate-400 pt-4 border-t border-slate-800/60">
            <a href="{{ route('login') }}" class="text-slate-300 hover:text-white transition-colors">Já tenho conta</a>
            <span class="hidden sm:inline text-slate-500">Conformidade LGPD</span>
        </div>
    </div>

    <div class="lg:col-span-7 flex flex-col justify-center items-center px-4 sm:px-8 md:px-12 lg:px-16 py-10 lg:py-14">
        <div class="w-full max-w-2xl space-y-7">
            <div class="space-y-2">
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">Solicitar perfil de instrutor</h1>
                <p class="text-slate-500 text-sm">Preencha seus dados. O perfil nasce pendente e só libera a criação de cursos independentes após aprovação da Alvora.</p>
            </div>

            <div class="bg-white border border-slate-200/90 rounded-2xl p-6 sm:p-8 shadow-sm">
                <form wire:submit="register" class="space-y-5" novalidate>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-xs font-semibold text-slate-700 mb-1.5">Nome completo *</label>
                            <input id="name" wire:model="name" type="text" autocomplete="name" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                            @error('name')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="email" class="block text-xs font-semibold text-slate-700 mb-1.5">E-mail *</label>
                            <input id="email" wire:model="email" type="email" autocomplete="email" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                            @error('email')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="phone" class="block text-xs font-semibold text-slate-700 mb-1.5">Telefone</label>
                            <input id="phone" wire:model="phone" type="tel" autocomplete="tel" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                        </div>
                        <div>
                            <label for="website_url" class="block text-xs font-semibold text-slate-700 mb-1.5">Site ou portfólio</label>
                            <input id="website_url" wire:model="website_url" type="url" placeholder="https://..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                            @error('website_url')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div>
                        <label for="headline" class="block text-xs font-semibold text-slate-700 mb-1.5">Especialidade em uma frase *</label>
                        <input id="headline" wire:model="headline" type="text" placeholder="Ex: Especialista em liderança e gestão de equipes" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                        @error('headline')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="specialties" class="block text-xs font-semibold text-slate-700 mb-1.5">Temas que você ensina</label>
                        <input id="specialties" wire:model="specialties" type="text" placeholder="Liderança, vendas, Excel" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1.5">Separe por vírgulas.</p>
                    </div>

                    <div>
                        <label for="bio" class="block text-xs font-semibold text-slate-700 mb-1.5">Sobre você</label>
                        <textarea id="bio" wire:model="bio" rows="3" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none"></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="block text-xs font-semibold text-slate-700 mb-1.5">Senha *</label>
                            <input id="password" wire:model="password" type="password" autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                            @error('password')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="password_confirmation" class="block text-xs font-semibold text-slate-700 mb-1.5">Confirmar senha *</label>
                            <input id="password_confirmation" wire:model="password_confirmation" type="password" autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 text-xs text-slate-600 cursor-pointer">
                        <input wire:model="accept_terms" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span>Concordo em passar pela análise de perfil e pela revisão dos cursos antes da publicação.</span>
                    </label>
                    @error('accept_terms')<p class="text-rose-600 text-xs">{{ $message }}</p>@enderror

                    <button type="submit" wire:loading.attr="disabled" class="w-full py-3 px-4 rounded-xl font-semibold text-sm text-white bg-blue-600 hover:bg-blue-700 shadow-sm shadow-blue-600/25 transition-all disabled:opacity-75">
                        <span wire:loading.remove>Enviar solicitação</span>
                        <span wire:loading>Enviando...</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
