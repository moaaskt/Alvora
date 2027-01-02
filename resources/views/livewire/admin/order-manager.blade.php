<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Pedidos de Cursos</h1>
        <p class="font-body-md text-body-md text-slate-600">
            Compras B2C do catálogo, comissão da plataforma e baixa de repasse aos instrutores.
        </p>
    </header>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pedidos</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ $ordersCount }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Volume bruto pago</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($grossCents) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Comissão Alvora</span>
            <div class="text-3xl font-extrabold text-blue-700 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($commissionCents) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Repasse pendente</span>
            <div class="text-3xl font-extrabold text-amber-700 tabular-nums mt-2">{{ \App\Models\CourseOrder::formatCents($pendingPayoutCents) }}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200/80 flex flex-wrap items-center gap-3">
            @foreach(['all' => 'Todos', 'paid' => 'Pagos', 'pending' => 'Pendentes', 'refunded' => 'Reembolsados'] as $value => $label)
                <button type="button" wire:click="$set('status', '{{ $value }}')"
                        class="px-3.5 py-1.5 rounded-lg text-xs transition-colors {{ $status === $value ? 'bg-blue-600 text-white font-semibold' : 'bg-slate-100 text-slate-600 hover:text-slate-900 font-medium' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if($orders->isEmpty())
            <div class="p-10 text-center text-sm text-slate-500">Nenhum pedido neste filtro.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wider text-slate-500 border-b border-slate-200/80">
                            <th class="px-5 py-3 font-semibold">Pedido</th>
                            <th class="px-5 py-3 font-semibold">Aluno → instrutor</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold text-right">Bruto</th>
                            <th class="px-5 py-3 font-semibold text-right">Comissão</th>
                            <th class="px-5 py-3 font-semibold text-right">Líquido</th>
                            <th class="px-5 py-3 font-semibold">Repasse</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($orders as $order)
                            <tr>
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-slate-900">{{ $order->course->title }}</div>
                                    <div class="text-xs text-slate-500">#{{ $order->id }} · {{ $order->created_at->format('d/m/Y H:i') }}@if($order->payment_method) · {{ strtoupper($order->payment_method) }}@endif</div>
                                    @if($order->coupon_code_snapshot)
                                        <div class="text-xs text-emerald-700 font-medium">Cupom {{ $order->coupon_code_snapshot }} · −{{ \App\Models\CourseOrder::formatCents($order->discount_cents) }} sobre {{ \App\Models\CourseOrder::formatCents($order->original_amount_cents ?? $order->amount_cents) }}</div>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="text-slate-800">{{ $order->buyer->name }}</div>
                                    <div class="text-xs text-slate-500">→ {{ $order->instructor->name }}
                                        @if($order->instructor->instructorProfile?->payoutProfile)
                                            · Pix {{ $order->instructor->instructorProfile->payoutProfile->pix_key_masked }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $order->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($order->status === 'pending' ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-slate-100 text-slate-600 border-slate-200') }}">
                                        {{ match($order->status) { 'paid' => 'Pago', 'pending' => 'Pendente', 'refunded' => 'Reembolsado', 'cancelled' => 'Cancelado', default => 'Não aprovado' } }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right tabular-nums text-slate-700">{{ \App\Models\CourseOrder::formatCents($order->amount_cents) }}</td>
                                <td class="px-5 py-3.5 text-right tabular-nums text-slate-500">{{ \App\Models\CourseOrder::formatCents($order->commission_cents) }}</td>
                                <td class="px-5 py-3.5 text-right tabular-nums font-semibold text-slate-900">{{ \App\Models\CourseOrder::formatCents($order->instructor_net_cents) }}</td>
                                <td class="px-5 py-3.5">
                                    @if($order->status === 'paid' && $order->payout_status === 'pending')
                                        @if($payingOrderId === $order->id)
                                            <form wire:submit="markPayoutPaid({{ $order->id }})" class="flex items-center gap-2">
                                                <input wire:model="payoutReference" type="text" placeholder="Referência do Pix"
                                                       class="h-9 w-44 rounded-lg border border-slate-300 px-3 text-xs focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none">
                                                <button type="submit" class="h-9 px-3 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Confirmar</button>
                                            </form>
                                            @error('payoutReference')<p class="text-rose-600 text-xs mt-1.5">{{ $message }}</p>@enderror
                                        @else
                                            <button type="button" wire:click="$set('payingOrderId', {{ $order->id }})"
                                                    class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 hover:bg-blue-50 hover:text-blue-700 text-slate-700 text-xs font-semibold transition-colors">
                                                Marcar repasse pago
                                            </button>
                                        @endif
                                    @elseif($order->payout_status === 'paid')
                                        <span class="text-xs font-medium text-emerald-700">Pago {{ $order->payout_paid_at?->format('d/m/Y') }} · {{ $order->payout_reference }}</span>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4 border-t border-slate-200/80">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
