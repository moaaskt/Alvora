<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Minhas Vendas</h1>
        <p class="font-body-md text-body-md text-slate-500">
            Vendas dos seus cursos independentes, comissão da plataforma e repasses via Pix.
        </p>
    </header>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Vendas confirmadas</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ $salesCount }}</div>
            <span class="text-xs text-slate-500">Bruto de {{ \App\Models\CourseOrder::formatCents($grossCents) }}</span>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Comissão Alvora</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($commissionCents) }}</div>
            <span class="text-xs text-slate-500">Descontada de cada venda</span>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">A receber</span>
            <div class="text-3xl font-extrabold text-blue-700 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($pendingPayoutCents) }}</div>
            <span class="text-xs text-slate-500">Repasse pendente via Pix</span>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Já recebido</span>
            <div class="text-3xl font-extrabold text-emerald-700 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($paidPayoutCents) }}</div>
            <span class="text-xs text-slate-500">Líquido total {{ \App\Models\CourseOrder::formatCents($netCents) }}</span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_380px] gap-5 items-start">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/80">
                <h2 class="font-semibold text-slate-900">Extrato de vendas</h2>
            </div>
            @if($orders->isEmpty())
                <div class="p-10 text-center">
                    <p class="text-sm text-slate-500">Nenhuma venda ainda. Configure o recebimento e publique um curso aprovado para começar a vender.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[620px] text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wider text-slate-500 border-b border-slate-200/80">
                                <th class="px-5 py-3 font-semibold">Curso / aluno</th>
                                <th class="px-5 py-3 font-semibold">Status</th>
                                <th class="px-5 py-3 font-semibold text-right">Bruto</th>
                                <th class="px-5 py-3 font-semibold text-right">Comissão</th>
                                <th class="px-5 py-3 font-semibold text-right">Seu líquido</th>
                                <th class="px-5 py-3 font-semibold">Repasse</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($orders as $order)
                                <tr>
                                    <td class="px-5 py-3.5">
                                        <div class="font-semibold text-slate-900">{{ $order->course->title }}</div>
                                        <div class="text-xs text-slate-500">{{ $order->buyer->name }} · {{ $order->created_at->format('d/m/Y') }}</div>
                                        @if($order->coupon_code_snapshot)
                                            <div class="text-xs text-emerald-700 font-medium">Cupom {{ $order->coupon_code_snapshot }} · −{{ \App\Models\CourseOrder::formatCents($order->discount_cents) }} sobre {{ \App\Models\CourseOrder::formatCents($order->original_amount_cents ?? $order->amount_cents) }}</div>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $order->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($order->status === 'pending' ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-slate-100 text-slate-600 border-slate-200') }}">
                                            {{ match($order->status) { 'paid' => 'Pago', 'pending' => 'Pendente', 'refunded' => 'Reembolsado', 'cancelled' => 'Cancelado', default => 'Não aprovado' } }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-slate-700">{{ \App\Models\CourseOrder::formatCents($order->amount_cents) }}</td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-slate-500">− {{ \App\Models\CourseOrder::formatCents($order->commission_cents) }}</td>
                                    <td class="px-5 py-3.5 text-right tabular-nums font-semibold text-slate-900">{{ \App\Models\CourseOrder::formatCents($order->instructor_net_cents) }}</td>
                                    <td class="px-5 py-3.5 text-xs font-medium {{ $order->payout_status === 'paid' ? 'text-emerald-700' : 'text-slate-500' }}">
                                        {{ match($order->payout_status) { 'paid' => 'Pago em '.$order->payout_paid_at?->format('d/m/Y'), 'pending' => 'Pendente', default => '—' } }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-6">
            <h2 class="font-semibold text-slate-900">Recebimento via Pix</h2>
            <p class="text-xs text-slate-500 leading-relaxed mt-1.5">
                Sua chave é guardada criptografada e exibida mascarada. Curso pago só entra em venda com o recebimento configurado.
            </p>

            @if($payout)
                <div class="mt-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm">
                    <div class="font-semibold text-emerald-800">Recebimento ativo</div>
                    <div class="text-emerald-700 text-xs mt-1">
                        {{ \App\Models\InstructorPayoutProfile::PIX_TYPES[$payout->pix_key_type] ?? $payout->pix_key_type }} · {{ $payout->pix_key_masked }} · {{ $payout->holder_name }}
                    </div>
                </div>
            @else
                <div class="mt-4 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium">
                    Configure sua chave Pix para liberar a venda dos cursos pagos.
                </div>
            @endif

            <form wire:submit="savePayout" class="mt-5 space-y-4">
                <div>
                    <label for="pix_key_type" class="block text-xs font-semibold text-slate-700 mb-1.5">Tipo de chave</label>
                    <select id="pix_key_type" wire:model="pix_key_type" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm bg-white focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                        @foreach(\App\Models\InstructorPayoutProfile::PIX_TYPES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="pix_key" class="block text-xs font-semibold text-slate-700 mb-1.5">{{ $payout ? 'Nova chave Pix' : 'Chave Pix' }} *</label>
                    <input id="pix_key" wire:model="pix_key" type="text" autocomplete="off" placeholder="Informe a chave completa"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                    @error('pix_key')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="holder_name" class="block text-xs font-semibold text-slate-700 mb-1.5">Titular da conta *</label>
                    <input id="holder_name" wire:model="holder_name" type="text" autocomplete="name"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:ring-4 focus:ring-blue-600/20 focus:outline-none">
                    @error('holder_name')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                </div>
                <button type="submit" wire:loading.attr="disabled"
                        class="w-full py-3 px-4 rounded-xl font-semibold text-sm text-white bg-blue-600 hover:bg-blue-700 shadow-sm shadow-blue-600/25 transition-all disabled:opacity-75">
                    Salvar dados de repasse
                </button>
            </form>
        </div>
    </div>
</div>
