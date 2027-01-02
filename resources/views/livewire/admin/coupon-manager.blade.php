<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Cupons de Desconto</h1>
        <p class="font-body-md text-body-md text-slate-600">
            Cupons da plataforma valem em qualquer curso independente. Os dos instrutores aparecem aqui pra acompanhamento e só valem nos cursos deles.
        </p>
    </header>

    @include('livewire.partials.coupon-manager', ['showOwner' => true])
</div>
