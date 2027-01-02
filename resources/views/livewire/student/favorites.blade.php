<div class="flex flex-col lg:flex-row items-start gap-6 lg:gap-8">
    <x-student.sidebar active="favorites" />

    <section class="flex-1 min-w-0 w-full flex flex-col gap-6">
        <div>
            <h1 class="font-bold text-[28px] sm:text-[32px] text-edtech-text tracking-tight leading-tight">Meus Favoritos</h1>
            <p class="text-[15px] text-edtech-navy-soft font-medium mt-2 max-w-3xl leading-relaxed">
                Cursos que você salvou pra decidir depois. Eles continuam aqui até você remover.
            </p>
        </div>

        @if($feedback)
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-[16px] p-4 text-sm font-medium">{{ $feedback }}</div>
        @endif

        @if($favorites->isEmpty())
            <div class="bg-edtech-surface border border-edtech-border rounded-[16px] p-10 text-center shadow-card">
                <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-500 flex items-center justify-center mx-auto">
                    <x-icon name="heart" class="w-6 h-6" />
                </div>
                <h2 class="text-lg font-semibold text-edtech-text mt-4">Nenhum favorito ainda</h2>
                <p class="text-sm text-edtech-muted mt-2">Toque no coração de um curso do catálogo pra salvar aqui.</p>
                <a href="{{ route('catalog.index') }}" class="inline-flex mt-5 px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                    Ver catálogo de cursos
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach($favorites as $favorite)
                    @php
                        $course = $favorite->course;
                        $rating = $course?->ratingSummary() ?? ['average' => null, 'count' => 0];
                    @endphp
                    <article class="bg-edtech-surface border border-edtech-border rounded-[16px] p-5 sm:p-6 shadow-card flex flex-col gap-3 min-w-0">
                        <div class="flex items-start justify-between gap-3">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider bg-edtech-blue-light text-edtech-blue">
                                {{ $course->category->name ?? 'Curso' }}
                            </span>
                            <button type="button" wire:click="remove({{ $favorite->id }})" wire:loading.attr="disabled"
                                    aria-label="Remover {{ $course->title }} dos favoritos"
                                    class="inline-flex items-center justify-center w-9 h-9 rounded-xl border bg-rose-50 border-rose-200 text-rose-600 hover:bg-rose-100 transition-colors cursor-pointer shrink-0">
                                <x-icon name="heart-fill" class="w-4 h-4" />
                            </button>
                        </div>
                        <h2 class="font-bold text-edtech-text text-lg leading-snug">{{ $course->title }}</h2>
                        <p class="text-sm text-edtech-muted">por {{ $course->instructor->name ?? 'Instrutor Alvora' }} · {{ $course->lessons_count }} aulas</p>
                        @if($rating['count'] > 0)
                            <x-course-rating :average="$rating['average']" :count="$rating['count']" />
                        @endif
                        <div class="mt-auto pt-2 flex items-end justify-between gap-3 flex-wrap">
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-edtech-muted">{{ $course->isFree() ? 'Curso gratuito' : 'Investimento' }}</div>
                                <div class="text-2xl font-extrabold text-edtech-text leading-tight">{{ $course->formattedPrice() }}</div>
                            </div>
                            @if($course->isSellable())
                                <a href="{{ route('courses.public.show', $course->slug) }}"
                                   class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                                    Ver curso
                                </a>
                            @else
                                <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                    Indisponível no catálogo agora
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
