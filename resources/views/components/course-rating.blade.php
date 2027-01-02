@props(['average' => null, 'count' => 0])

{{-- Média real das avaliações visíveis. Sem avaliação = sem estrela. --}}
@if($count > 0 && $average !== null)
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 text-[13px]']) }}
          aria-label="Nota média {{ number_format($average, 1, ',', '.') }} de 5, em {{ $count }} {{ $count === 1 ? 'avaliação' : 'avaliações' }}">
        <span class="inline-flex items-center gap-0.5" aria-hidden="true">
            @for($i = 1; $i <= 5; $i++)
                <x-icon name="star" class="w-3.5 h-3.5 {{ $i <= round($average) ? 'text-amber-500' : 'text-slate-300' }}" />
            @endfor
        </span>
        <span class="font-bold text-edtech-text tabular-nums">{{ number_format($average, 1, ',', '.') }}</span>
        <span class="text-edtech-muted">({{ $count }} {{ $count === 1 ? 'avaliação' : 'avaliações' }})</span>
    </span>
@endif
