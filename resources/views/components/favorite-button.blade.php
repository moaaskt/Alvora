@props(['course', 'isFavorite' => false, 'withLabel' => false])

{{-- Favoritar/desfavoritar (wishlist). Visitante é levado ao login. --}}
@auth
    <form method="POST" action="{{ route('courses.favorite.toggle', $course->slug) }}" class="{{ $withLabel ? 'flex w-full' : 'inline-flex' }}">
        @csrf
        <button type="submit"
                aria-pressed="{{ $isFavorite ? 'true' : 'false' }}"
                aria-label="{{ $isFavorite ? 'Remover dos favoritos' : 'Salvar nos favoritos' }}"
                title="{{ $isFavorite ? 'Remover dos favoritos' : 'Salvar nos favoritos' }}"
                class="inline-flex items-center justify-center gap-2 {{ $withLabel ? 'h-10 px-4 w-full text-xs sm:text-sm font-semibold' : 'w-9 h-9' }} rounded-xl border transition-colors cursor-pointer {{ $isFavorite ? 'bg-rose-50 border-rose-200 text-rose-600 hover:bg-rose-100' : 'bg-white border-slate-200 text-slate-500 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50' }}">
            <x-icon name="{{ $isFavorite ? 'heart-fill' : 'heart' }}" class="w-4 h-4 shrink-0" />
            @if($withLabel)
                <span>{{ $isFavorite ? 'Nos seus favoritos' : 'Salvar nos favoritos' }}</span>
            @endif
        </button>
    </form>
@else
    <a href="{{ route('login') }}"
       aria-label="Entrar para salvar nos favoritos"
       title="Entrar para salvar nos favoritos"
       class="inline-flex items-center justify-center gap-2 {{ $withLabel ? 'h-10 px-4 w-full text-xs sm:text-sm font-semibold' : 'w-9 h-9' }} rounded-xl border bg-white border-slate-200 text-slate-500 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 transition-colors">
        <x-icon name="heart" class="w-4 h-4 shrink-0" />
        @if($withLabel)
            <span>Salvar nos favoritos</span>
        @endif
    </a>
@endauth
