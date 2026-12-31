<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Motor de Evasão</h1>
        <p class="font-body-md text-body-md text-slate-600">
            Score por matrícula e contexto, intervenções entregues e retorno medido. Só números agregados, sem dado individual de aluno.
        </p>
    </header>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        @foreach($contexts as $context)
            <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col gap-4">
                <h2 class="font-semibold text-slate-900">{{ $context['label'] }}</h2>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                    <div><div class="text-2xl font-extrabold text-slate-900 tabular-nums">{{ $context['scored'] }}</div><span class="text-xs text-slate-500">matrículas avaliadas</span></div>
                    <div><div class="text-2xl font-extrabold text-red-700 tabular-nums">{{ $context['high'] }}</div><span class="text-xs text-slate-500">risco alto</span></div>
                    <div><div class="text-2xl font-extrabold text-amber-700 tabular-nums">{{ $context['medium'] }}</div><span class="text-xs text-slate-500">risco médio</span></div>
                    <div><div class="text-2xl font-extrabold text-emerald-700 tabular-nums">{{ $context['low'] }}</div><span class="text-xs text-slate-500">risco baixo</span></div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center border-t border-slate-100 pt-4">
                    <div><div class="text-xl font-extrabold text-slate-900 tabular-nums">{{ $context['sent'] }}</div><span class="text-xs text-slate-500">intervenções</span></div>
                    <div><div class="text-xl font-extrabold text-slate-900 tabular-nums">{{ $context['delivered'] }}</div><span class="text-xs text-slate-500">entregues</span></div>
                    <div><div class="text-xl font-extrabold text-slate-900 tabular-nums">{{ $context['viewed'] }}</div><span class="text-xs text-slate-500">vistas</span></div>
                    <div><div class="text-xl font-extrabold text-emerald-700 tabular-nums">{{ $context['returned'] }}</div><span class="text-xs text-slate-500">retornaram em 7 dias</span></div>
                </div>
            </section>
        @endforeach
    </div>

    <form wire:submit.prevent="saveSettings" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col gap-4 max-w-2xl">
        <h2 class="font-semibold text-slate-900">Interruptores de segurança</h2>
        <label class="flex items-center justify-between gap-4">
            <span class="text-sm text-slate-700">Intervenções automáticas no corporativo</span>
            <input type="checkbox" wire:model="auto_corporate" class="w-5 h-5 accent-blue-600 cursor-pointer">
        </label>
        <label class="flex items-center justify-between gap-4">
            <span class="text-sm text-slate-700">Intervenções automáticas no independente (B2C)</span>
            <input type="checkbox" wire:model="auto_independent" class="w-5 h-5 accent-blue-600 cursor-pointer">
        </label>
        <label class="flex items-center justify-between gap-4">
            <span class="text-sm text-slate-700">Teto diário de intervenções automáticas</span>
            <input type="number" min="0" max="100000" wire:model="daily_cap"
                   class="w-32 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 tabular-nums">
        </label>
        @error('daily_cap') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        <div>
            <button type="submit" class="px-5 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm cursor-pointer">Salvar interruptores</button>
        </div>
        <p class="text-xs text-slate-500">Valem a partir do próximo recálculo, sem deploy. Score nunca bloqueia acesso, certificado ou repasse.</p>
    </form>
</div>
