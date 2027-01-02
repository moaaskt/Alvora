<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Avaliações de Cursos</h1>
        <p class="font-body-md text-body-md text-slate-600">
            Moderação simples: ocultar tira a avaliação da página do curso e da média, sem apagar o registro.
        </p>
    </header>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Avaliações</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ $totalCount }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Visíveis</span>
            <div class="text-3xl font-extrabold text-emerald-700 tabular-nums mt-2">{{ $visibleCount }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ocultas</span>
            <div class="text-3xl font-extrabold text-amber-700 tabular-nums mt-2">{{ $hiddenCount }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Nota média visível</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">
                {{ $averageRating !== null ? number_format($averageRating, 1, ',', '.') : '—' }}
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200/80 flex flex-wrap items-center gap-3">
            @foreach(['all' => 'Todas', 'visible' => 'Visíveis', 'hidden' => 'Ocultas'] as $value => $label)
                <button type="button" wire:click="$set('filter', '{{ $value }}')"
                        class="px-3.5 py-1.5 rounded-lg text-xs transition-colors cursor-pointer {{ $filter === $value ? 'bg-blue-600 text-white font-semibold' : 'bg-slate-100 text-slate-600 hover:text-slate-900 font-medium' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if($reviews->isEmpty())
            <div class="p-10 text-center text-sm text-slate-500">Nenhuma avaliação neste filtro.</div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($reviews as $review)
                    <article class="px-5 py-5 flex flex-col sm:flex-row sm:items-start gap-4 {{ $review->is_hidden ? 'bg-amber-50/50' : '' }}">
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-0.5" aria-label="Nota {{ $review->rating }} de 5">
                                    @for($i = 1; $i <= 5; $i++)
                                        <x-icon name="star" class="w-4 h-4 {{ $i <= $review->rating ? 'text-amber-500' : 'text-slate-300' }}" />
                                    @endfor
                                </span>
                                <span class="font-semibold text-slate-900 text-sm truncate">{{ $review->course->title }}</span>
                                @if($review->is_hidden)
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">Oculta</span>
                                @else
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Visível</span>
                                @endif
                            </div>
                            @if($review->comment)
                                <p class="text-sm text-slate-600 leading-relaxed mt-2">{{ $review->comment }}</p>
                            @endif
                            <p class="text-xs text-slate-500 mt-2">
                                {{ $review->user->name }} ({{ $review->user->email }}) · {{ $review->created_at->format('d/m/Y H:i') }}
                                @if($review->is_hidden && $review->hiddenBy)
                                    · ocultada por {{ $review->hiddenBy->name }} em {{ $review->hidden_at?->format('d/m/Y H:i') }}
                                @endif
                            </p>
                        </div>
                        <div class="shrink-0">
                            @if($review->is_hidden)
                                <button type="button" wire:click="unhide({{ $review->id }})" wire:loading.attr="disabled"
                                        class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-emerald-50 hover:text-emerald-700 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                                    Reexibir
                                </button>
                            @else
                                <button type="button" wire:click="hide({{ $review->id }})" wire:loading.attr="disabled"
                                        wire:confirm="Ocultar esta avaliação da página do curso e da média?"
                                        class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-amber-50 hover:text-amber-800 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                                    Ocultar
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="px-5 py-4 border-t border-slate-200/80">
                {{ $reviews->links() }}
            </div>
        @endif
    </div>
</div>
