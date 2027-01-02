<x-guest-layout
    :title="$profile->user->name . ' — Instrutor na Alvora'"
    :description="$profile->headline"
    theme="editorial"
    :hideNav="true"
>
    <x-landing.navbar />

    <main class="bg-edtech-bg min-h-screen">
        <section class="max-w-[1440px] mx-auto px-4 sm:px-8 lg:px-16 py-12 sm:py-16">
            <a href="{{ route('catalog.index') }}" class="text-sm font-semibold text-edtech-blue hover:text-edtech-blue-hover">← Voltar ao catálogo</a>

            <div class="mt-6 bg-edtech-surface border border-edtech-border rounded-[16px] shadow-sm p-6 sm:p-10 flex flex-col sm:flex-row gap-6 sm:gap-8">
                <div class="w-24 h-24 rounded-full bg-gradient-to-br from-edtech-blue to-edtech-blue-dark text-white flex items-center justify-center font-bold text-3xl shrink-0">
                    {{ strtoupper(mb_substr($profile->user->name, 0, 2)) }}
                </div>
                <div class="min-w-0">
                    <h1 class="text-3xl font-semibold text-edtech-text tracking-[-0.015em]">{{ $profile->user->name }}</h1>
                    <p class="text-base sm:text-lg text-edtech-blue font-medium mt-1">{{ $profile->headline }}</p>
                    @if($profile->user->bio)
                        <p class="text-base text-edtech-muted leading-[1.6] mt-4 max-w-3xl">{{ $profile->user->bio }}</p>
                    @endif
                    @if(!empty($profile->specialties))
                        <div class="flex flex-wrap gap-2 mt-5">
                            @foreach($profile->specialties as $specialty)
                                <span class="px-3 py-1 rounded-full bg-edtech-blue-light text-edtech-blue text-xs font-semibold">{{ $specialty }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <h2 class="text-2xl font-semibold text-edtech-text mt-12 mb-6">Cursos de {{ explode(' ', $profile->user->name)[0] }}</h2>

            @if($courses->isEmpty())
                <div class="bg-edtech-surface border border-edtech-border rounded-[16px] p-10 text-center shadow-sm">
                    <p class="text-sm text-edtech-muted">Este instrutor ainda não tem cursos publicados no catálogo.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
                    @foreach($courses as $course)
                        <article class="group bg-edtech-surface rounded-[16px] border border-edtech-border shadow-sm hover:-translate-y-1.5 hover:shadow-xl transition-all duration-300 overflow-hidden flex flex-col">
                            <div class="h-40 relative bg-gradient-to-br from-[#0B1528] via-[#102A56] to-[#1D4ED8] shrink-0">
                                @if($course->thumbnail_url)
                                    <img src="{{ $course->thumbnail_url }}" alt="{{ $course->title }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover">
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/40 to-slate-950/30"></div>
                                @endif
                                <div class="absolute inset-0 p-5 flex flex-col justify-between text-white">
                                    <span class="inline-flex self-start items-center px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider bg-black/50 backdrop-blur-md text-white border border-white/20">
                                        {{ $course->category->name ?? 'Curso' }}
                                    </span>
                                    <h3 class="text-[18px] font-bold leading-tight line-clamp-2 drop-shadow-md">
                                        <a href="{{ route('courses.public.show', $course->slug) }}" class="hover:underline">{{ $course->title }}</a>
                                    </h3>
                                </div>
                            </div>
                            <div class="p-6 flex flex-col flex-1">
                                @if($course->description)
                                    <p class="text-base text-edtech-muted leading-[1.6] line-clamp-3">{{ \Illuminate\Support\Str::limit(strip_tags($course->description), 150) }}</p>
                                @endif
                                <div class="mt-auto pt-5 flex items-end justify-between gap-3">
                                    <div>
                                        <div class="text-[13px] text-edtech-muted">{{ $course->lessons_count }} aulas · acesso vitalício</div>
                                        @php $rating = $course->ratingSummary(); @endphp
                                        @if($rating['count'] > 0)
                                            <div class="mt-1.5"><x-course-rating :average="$rating['average']" :count="$rating['count']" /></div>
                                        @endif
                                        <div class="text-2xl font-extrabold text-edtech-text leading-tight">{{ $course->formattedPrice() }}</div>
                                    </div>
                                    <a href="{{ route('courses.public.show', $course->slug) }}"
                                       class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors">
                                        Ver curso
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </main>

    <x-landing.footer />
</x-guest-layout>
