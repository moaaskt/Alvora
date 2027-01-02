{{-- Formulário + lista de cupons compartilhados (admin plataforma / instrutor).
     Variáveis: $coupons, $showOwner (bool) --}}
@if($feedback)
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-[420px_1fr] gap-5 items-start">
    <form wire:submit="createCoupon" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-6 flex flex-col gap-4">
        <div>
            <h2 class="font-bold text-slate-900">Novo cupom</h2>
            <p class="text-sm text-slate-500 mt-1">Um uso por aluno, além do limite total. O desconto entra no pedido com snapshot e a comissão é sobre o valor pago.</p>
        </div>

        <div>
            <label for="coupon-code" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">Código</label>
            <input id="coupon-code" type="text" wire:model="code" placeholder="Ex.: BEMVINDO10" autocomplete="off"
                   class="w-full h-11 rounded-xl border border-slate-200 px-3.5 text-sm uppercase text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-600/30">
            @error('code') <p class="text-xs text-rose-600 font-medium mt-1.5">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="coupon-type" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">Tipo</label>
                <select id="coupon-type" wire:model="discount_type"
                        class="w-full h-11 rounded-xl border border-slate-200 px-3 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-600/30">
                    <option value="percent">Percentual (%)</option>
                    <option value="fixed">Valor fixo (R$)</option>
                </select>
            </div>
            <div>
                <label for="coupon-value" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">
                    {{ $discount_type === 'percent' ? 'Desconto (%)' : 'Desconto (R$)' }}
                </label>
                <input id="coupon-value" type="text" inputmode="decimal" wire:model="discount_value"
                       placeholder="{{ $discount_type === 'percent' ? '10' : '30,00' }}"
                       class="w-full h-11 rounded-xl border border-slate-200 px-3.5 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-600/30">
                @error('discount_value') <p class="text-xs text-rose-600 font-medium mt-1.5">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="coupon-starts" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">Começa em</label>
                <input id="coupon-starts" type="datetime-local" wire:model="starts_at"
                       class="w-full h-11 rounded-xl border border-slate-200 px-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-600/30">
                @error('starts_at') <p class="text-xs text-rose-600 font-medium mt-1.5">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="coupon-expires" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">Vence em</label>
                <input id="coupon-expires" type="datetime-local" wire:model="expires_at"
                       class="w-full h-11 rounded-xl border border-slate-200 px-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-600/30">
                @error('expires_at') <p class="text-xs text-rose-600 font-medium mt-1.5">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="coupon-max" class="text-xs font-semibold uppercase tracking-wider text-slate-500 block mb-1.5">Limite total de usos (opcional)</label>
            <input id="coupon-max" type="number" min="1" wire:model="max_uses" placeholder="Sem limite"
                   class="w-full h-11 rounded-xl border border-slate-200 px-3.5 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-600/30">
            @error('max_uses') <p class="text-xs text-rose-600 font-medium mt-1.5">{{ $message }}</p> @enderror
        </div>

        <button type="submit" wire:loading.attr="disabled"
                class="w-full h-11 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl transition-colors text-sm cursor-pointer">
            Criar cupom
        </button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden min-w-0">
        @if($coupons->isEmpty())
            <div class="p-10 text-center">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto">
                    <x-icon name="ticket-perforated" class="w-6 h-6" />
                </div>
                <h2 class="font-semibold text-slate-900 mt-4">Nenhum cupom ainda</h2>
                <p class="text-sm text-slate-500 mt-1.5">Crie o primeiro ao lado — ele já vale no checkout.</p>
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($coupons as $coupon)
                    <article class="px-5 py-4 flex flex-col sm:flex-row sm:items-center gap-3 {{ $coupon->is_active ? '' : 'opacity-60' }}">
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-bold text-slate-900 tracking-wide">{{ $coupon->code }}</span>
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">{{ $coupon->describe() }}</span>
                                @if($showOwner ?? false)
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        {{ $coupon->isPlatform() ? 'Plataforma' : 'Instrutor: '.$coupon->instructor->name }}
                                    </span>
                                @endif
                                @unless($coupon->is_active)
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">Desativado</span>
                                @endunless
                            </div>
                            <p class="text-xs text-slate-500 mt-1.5">
                                Usos: {{ $coupon->used_count }}{{ $coupon->max_uses ? ' de '.$coupon->max_uses : ' (sem limite total)' }}
                                @if($coupon->starts_at) · começa {{ $coupon->starts_at->format('d/m/Y H:i') }} @endif
                                @if($coupon->expires_at) · vence {{ $coupon->expires_at->format('d/m/Y H:i') }} @endif
                            </p>
                        </div>
                        @if(!($showOwner ?? false) || $coupon->isPlatform())
                            <button type="button" wire:click="toggleCoupon({{ $coupon->id }})" wire:loading.attr="disabled"
                                    class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer shrink-0">
                                {{ $coupon->is_active ? 'Desativar' : 'Reativar' }}
                            </button>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>
