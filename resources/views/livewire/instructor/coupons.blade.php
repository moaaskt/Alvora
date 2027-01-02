<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Meus Cupons</h1>
        <p class="font-body-md text-body-md text-slate-600">
            Cupons seus valem só nos seus cursos. Divulgue o código e o aluno aplica na página do curso, antes de pagar.
        </p>
    </header>

    @include('livewire.partials.coupon-manager', ['showOwner' => false])
</div>
