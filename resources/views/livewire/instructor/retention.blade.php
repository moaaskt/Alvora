<div class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-5 max-w-[1600px] mx-auto w-full min-w-0">
    <header class="flex flex-col gap-1">
        <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">Retenção</h1>
        <p class="font-body-md text-body-md text-slate-500">
            Alunos dos seus cursos agrupados pelo momento de cada um. Uma mensagem de incentivo na hora certa vale mais que cobrança.
        </p>
    </header>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium">{{ $feedback }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Compraram / se matricularam</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ $funnel['enrolled'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Começaram</span>
            <div class="text-3xl font-extrabold text-slate-900 tabular-nums mt-2">{{ $funnel['started'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Concluíram</span>
            <div class="text-3xl font-extrabold text-emerald-700 tabular-nums mt-2">{{ $funnel['completed'] }}</div>
        </div>
    </div>

    @if($selectedEnrollmentId)
        <form wire:submit.prevent="sendMessage" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col gap-3">
            <h2 class="font-semibold text-slate-900">Mensagem de incentivo</h2>
            <textarea wire:model="message" rows="4" maxlength="1000"
                      class="w-full rounded-xl border border-slate-200 p-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            @error('message') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            <div class="flex gap-2">
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm cursor-pointer">Enviar mensagem</button>
                <button type="button" wire:click="$set('selectedEnrollmentId', null)" class="px-5 py-2.5 rounded-lg border border-slate-200 text-slate-700 font-semibold text-sm cursor-pointer">Cancelar</button>
            </div>
            <p class="text-xs text-slate-500">Se o aluno desativou mensagens de incentivo, nada é enviado.</p>
        </form>
    @endif

    @foreach($groups as $key => $group)
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/80 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">{{ $group['label'] }}</h2>
                <span class="text-sm text-slate-500 tabular-nums">{{ $group['items']->count() }}</span>
            </div>
            @if($group['items']->isEmpty())
                <p class="px-5 py-4 text-sm text-slate-500">Ninguém neste momento agora.</p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach($group['items'] as $item)
                        <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="flex-1 min-w-0">
                                <span class="font-semibold text-slate-900 block truncate">{{ $item['enrollment']->user->name }}</span>
                                <span class="text-sm text-slate-500 block truncate">{{ $item['enrollment']->course->title }}</span>
                                <span class="text-xs text-slate-400 block mt-1">
                                    Progresso {{ $item['enrollment']->progress_percent }}%
                                    @if($item['last_activity_at']) · último acesso {{ \Illuminate\Support\Carbon::parse($item['last_activity_at'])->diffForHumans() }} @endif
                                </span>
                            </div>
                            <div class="w-full sm:w-40">
                                <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-blue-600 rounded-full" style="width: {{ $item['enrollment']->progress_percent }}%"></div>
                                </div>
                            </div>
                            @if(in_array($key, ['not_started', 'cooling']))
                                <button type="button" wire:click="openMessage({{ $item['enrollment']->id }})"
                                        class="shrink-0 px-4 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-sm cursor-pointer">
                                    Enviar incentivo
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach

    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200/80">
            <h2 class="font-semibold text-slate-900">Mensagens já enviadas</h2>
        </div>
        @if($interventions->isEmpty())
            <p class="px-5 py-4 text-sm text-slate-500">Nenhuma mensagem enviada ainda.</p>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($interventions as $intervention)
                    <div class="px-5 py-3 text-sm">
                        <span class="text-slate-700">{{ $intervention->message }}</span>
                        <span class="text-xs text-slate-400 block mt-1">
                            {{ $intervention->created_at->diffForHumans() }}
                            · {{ $intervention->kind === 'manual' ? 'manual' : 'automática' }}
                            @if($intervention->read_at) · vista @endif
                            @if($intervention->returned_at) · aluno retomou @endif
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
