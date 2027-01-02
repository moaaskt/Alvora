<div class="flex flex-col lg:flex-row items-start gap-6 lg:gap-8">
    <x-student.sidebar active="purchases" />

    <section class="flex-1 min-w-0 w-full flex flex-col gap-6">
        <div>
            <h1 class="font-bold text-[28px] sm:text-[32px] text-edtech-text tracking-tight leading-tight">Minhas Compras</h1>
            <p class="text-[15px] text-edtech-navy-soft font-medium mt-2 max-w-3xl leading-relaxed">
                Pedidos dos cursos que você comprou no catálogo. Acesso vitalício e garantia de reembolso em até 7 dias da confirmação do pagamento.
            </p>
        </div>

        @if($feedback)
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-[16px] p-4 text-sm font-medium">{{ $feedback }}</div>
        @endif
        @if($error)
            <div class="bg-rose-50 border border-rose-200 text-rose-700 rounded-[16px] p-4 text-sm font-medium">{{ $error }}</div>
        @endif

        @if($orders->isEmpty())
            <div class="bg-edtech-surface border border-edtech-border rounded-[16px] p-10 text-center shadow-card">
                <h2 class="text-lg font-semibold text-edtech-text">Você ainda não comprou nenhum curso</h2>
                <p class="text-sm text-edtech-muted mt-2">Explore o catálogo e encontre seu próximo passo.</p>
                <a href="{{ route('catalog.index') }}" class="inline-flex mt-5 px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                    Ver catálogo de cursos
                </a>
            </div>
        @else
            <div class="flex flex-col gap-4">
                @foreach($orders as $order)
                    @php
                        $statusLabel = match($order->status) {
                            'paid' => ['Pago', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                            'pending' => ['Aguardando pagamento', 'bg-amber-50 text-amber-700 border-amber-200'],
                            'refunded' => ['Reembolsado', 'bg-slate-100 text-slate-600 border-slate-200'],
                            'cancelled' => ['Cancelado', 'bg-slate-100 text-slate-600 border-slate-200'],
                            default => ['Não aprovado', 'bg-rose-50 text-rose-700 border-rose-200'],
                        };
                    @endphp
                    <article class="bg-edtech-surface border border-edtech-border rounded-[16px] p-5 sm:p-6 shadow-card flex flex-col sm:flex-row sm:items-center gap-4">
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-semibold text-edtech-text truncate">{{ $order->course->title }}</h2>
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $statusLabel[1] }}">{{ $statusLabel[0] }}</span>
                            </div>
                            <p class="text-[13px] text-edtech-muted mt-1.5">
                                Instrutor: {{ $order->instructor->name }}
                                · Pedido #{{ $order->id }} de {{ $order->created_at->format('d/m/Y') }}
                                @if($order->paid_at) · Pago em {{ $order->paid_at->format('d/m/Y') }} @endif
                                @if($order->payment_method) · {{ strtoupper($order->payment_method) }} @endif
                            </p>
                            @if($order->coupon_code_snapshot)
                                <p class="text-[13px] text-emerald-700 font-medium mt-1">
                                    Cupom {{ $order->coupon_code_snapshot }} · você economizou {{ \App\Models\CourseOrder::formatCents($order->discount_cents) }}
                                    (de {{ \App\Models\CourseOrder::formatCents($order->original_amount_cents ?? $order->amount_cents) }})
                                </p>
                            @endif
                        </div>
                        <div class="text-left sm:text-right shrink-0">
                            <div class="text-xl font-extrabold text-edtech-text tabular-nums">{{ \App\Models\CourseOrder::formatCents($order->amount_cents) }}</div>
                            <div class="flex sm:justify-end gap-2 mt-2">
                                @if($order->isPaid())
                                    <a href="{{ route('student.player', $order->course->slug) }}"
                                       class="px-4 py-2 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-xs font-semibold transition-colors">Acessar curso</a>
                                    @if($order->isWithinRefundWindow())
                                        <button type="button"
                                                wire:click="requestRefund({{ $order->id }})"
                                                wire:confirm="Solicitar reembolso? O acesso ao curso é encerrado imediatamente."
                                                wire:loading.attr="disabled"
                                                class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 text-slate-600 text-xs font-semibold transition-colors">
                                            Solicitar reembolso
                                        </button>
                                    @endif
                                @elseif($order->status === 'pending')
                                    <a href="{{ route('courses.public.show', $order->course->slug) }}"
                                       class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">Retomar compra</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
