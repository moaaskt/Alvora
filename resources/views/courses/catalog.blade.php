<x-guest-layout
    title="Catálogo de Cursos — Alvora"
    description="Cursos de instrutores independentes com acesso vitalício, pagamento via Pix ou cartão e garantia de 7 dias."
    theme="editorial"
    :hideNav="true"
>
    <x-landing.navbar />

    <main class="bg-edtech-bg min-h-screen">
        <section class="max-w-[1440px] mx-auto px-4 sm:px-8 lg:px-16 py-12 sm:py-16">
            <div class="max-w-2xl">
                <h1 class="text-3xl sm:text-[38px] lg:text-[40px] leading-[1.15] font-semibold text-edtech-text tracking-[-0.015em]">
                    Catálogo de Cursos
                </h1>
                <p class="text-base sm:text-lg text-edtech-muted mt-2 leading-[1.6]">
                    Aprenda com instrutores independentes aprovados pela Alvora. Acesso vitalício, pagamento via Pix ou cartão e garantia de 7 dias.
                </p>
            </div>

            <form method="GET" action="{{ route('catalog.index') }}" class="mt-8 bg-edtech-surface border border-edtech-border rounded-[16px] p-4 sm:p-5 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1fr_220px_180px_200px_auto] gap-3">
                <input type="search" name="busca" value="{{ request('busca') }}" placeholder="Buscar curso ou tema"
                       class="h-11 rounded-xl border border-edtech-border px-4 text-sm text-edtech-text focus:outline-none focus:ring-2 focus:ring-edtech-blue/40">
                <select name="categoria" class="h-11 rounded-xl border border-edtech-border px-3 text-sm text-edtech-text bg-white focus:outline-none focus:ring-2 focus:ring-edtech-blue/40">
                    <option value="">Todas as categorias</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->slug }}" @selected(request('categoria') === $category->slug)>{{ $category->name }}</option>
                    @endforeach
                </select>
                <select name="preco" class="h-11 rounded-xl border border-edtech-border px-3 text-sm text-edtech-text bg-white focus:outline-none focus:ring-2 focus:ring-edtech-blue/40">
                    <option value="">Pago e gratuito</option>
                    <option value="gratis" @selected(request('preco') === 'gratis')>Gratuitos</option>
                    <option value="pago" @selected(request('preco') === 'pago')>Pagos</option>
                </select>
                <select name="ordem" class="h-11 rounded-xl border border-edtech-border px-3 text-sm text-edtech-text bg-white focus:outline-none focus:ring-2 focus:ring-edtech-blue/40">
                    <option value="recentes" @selected(request('ordem') === 'recentes')>Mais recentes</option>
                    <option value="preco-menor" @selected(request('ordem') === 'preco-menor')>Menor preço</option>
                    <option value="preco-maior" @selected(request('ordem') === 'preco-maior')>Maior preço</option>
                    <option value="titulo" @selected(request('ordem') === 'titulo')>Título A–Z</option>
                </select>
                <button type="submit" class="h-11 px-6 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                    Filtrar
                </button>
            </form>

            @if($courses->isEmpty())
                <div class="mt-10 bg-edtech-surface border border-edtech-border rounded-[16px] p-10 text-center shadow-sm">
                    <h2 class="text-lg font-semibold text-edtech-text">Nenhum curso encontrado</h2>
                    <p class="text-sm text-edtech-muted mt-2">Ajuste a busca ou limpe os filtros para ver todo o catálogo.</p>
                    <a href="{{ route('catalog.index') }}" class="inline-flex mt-5 px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                        Ver todos os cursos
                    </a>
                </div>
            @else
                <div class="mt-10 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
                    @foreach($courses as $index => $course)
                        @php
                            $gradients = [
                                'from-[#0B1528] via-[#102A56] to-[#1D4ED8]',
                                'from-[#0A192F] via-[#133E7C] to-[#2563EB]',
                                'from-[#081734] via-[#1E3A8A] to-[#1E40AF]',
                                'from-[#0F172A] via-[#1B355A] to-[#2563EB]',
                            ];
                            $gradient = $gradients[$index % count($gradients)];
                            $initials = collect(explode(' ', $course->instructor->name ?? 'Alvora'))
                                ->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->join('');
                        @endphp
                        <article class="group bg-edtech-surface rounded-[16px] border border-edtech-border shadow-sm hover:-translate-y-1.5 hover:shadow-xl transition-all duration-300 overflow-hidden flex flex-col">
                            <div class="h-44 overflow-hidden relative bg-slate-900 shrink-0">
                                @if($course->thumbnail_url)
                                    <img src="{{ $course->thumbnail_url }}" alt="{{ $course->title }}" loading="lazy"
                                         class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105">
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/40 to-slate-950/30"></div>
                                @else
                                    <div class="w-full h-full bg-gradient-to-br {{ $gradient }} transition-transform duration-300 group-hover:scale-105"></div>
                                @endif
                                <div class="absolute inset-0 p-5 flex flex-col justify-between text-white z-10">
                                    <div class="flex justify-between items-start">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider bg-black/50 backdrop-blur-md text-white border border-white/20">
                                            {{ $course->category->name ?? 'Curso' }}
                                        </span>
                                        <img src="{{ asset('images/logo-symbol.png') }}" width="20" height="16" loading="lazy" alt="Alvora" class="h-3.5 w-auto opacity-85 shrink-0 drop-shadow">
                                    </div>
                                    <h2 class="text-[18px] sm:text-[19px] font-bold text-white leading-tight line-clamp-2 drop-shadow-md">
                                        <a href="{{ route('courses.public.show', $course->slug) }}" class="hover:underline">{{ $course->title }}</a>
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6 flex flex-col flex-1">
                                @if($course->instructor)
                                    <div class="flex items-center gap-3 mb-4 pb-4 border-b border-edtech-border-light">
                                        <div class="w-10 h-10 rounded-full bg-edtech-navy text-white font-bold text-xs shrink-0 flex items-center justify-center border border-edtech-navy-soft shadow-xs">
                                            <span>{{ $initials ?: 'AV' }}</span>
                                        </div>
                                        <div class="min-w-0">
                                            @if($course->instructor->instructorProfile)
                                                <a href="{{ route('instructors.public.show', $course->instructor->instructorProfile->slug) }}"
                                                   class="text-sm font-semibold text-edtech-text hover:text-edtech-blue truncate block">{{ $course->instructor->name }}</a>
                                            @else
                                                <div class="text-sm font-semibold text-edtech-text truncate">{{ $course->instructor->name }}</div>
                                            @endif
                                            <div class="text-[13px] text-edtech-muted truncate">{{ $course->instructor->instructorProfile->headline ?? 'Instrutor independente' }}</div>
                                        </div>
                                    </div>
                                @endif

                                @if($course->description)
                                    <p class="text-base text-edtech-muted leading-[1.6] line-clamp-3">
                                        {{ \Illuminate\Support\Str::limit(strip_tags($course->description), 160) }}
                                    </p>
                                @endif

                                <div class="mt-auto pt-5">
                                    @php $rating = $course->ratingSummary(); @endphp
                                    @if($rating['count'] > 0)
                                        <div class="mb-3">
                                            <x-course-rating :average="$rating['average']" :count="$rating['count']" />
                                        </div>
                                    @endif
                                    <div class="flex items-center gap-4 text-[13px] text-edtech-muted mb-4">
                                        <span>{{ $course->lessons_count }} aulas</span>
                                        <span>{{ $course->modules_count }} módulos</span>
                                        <span>Acesso vitalício</span>
                                    </div>
                                    <div class="flex items-end justify-between gap-3">
                                        <div>
                                            <div class="text-[11px] font-semibold uppercase tracking-wider text-edtech-muted">{{ $course->isFree() ? 'Curso gratuito' : 'Investimento' }}</div>
                                            <div class="text-2xl font-extrabold text-edtech-text leading-tight">{{ $course->formattedPrice() }}</div>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <x-favorite-button :course="$course" :is-favorite="in_array($course->id, $favoriteCourseIds ?? [])" />
                                            <a href="{{ route('courses.public.show', $course->slug) }}"
                                               class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                                                Ver curso
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="mt-10">
                    {{ $courses->links() }}
                </div>
            @endif
        </section>
    </main>

    <x-landing.footer />
</x-guest-layout>
