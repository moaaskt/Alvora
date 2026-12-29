<div class="flex flex-col lg:flex-row items-start gap-6 lg:gap-8">
    <x-student.sidebar active="certificates" />

    <section class="flex-1 min-w-0 w-full flex flex-col gap-6">
        <div>
            <h1 class="font-bold text-[28px] sm:text-[32px] text-edtech-text tracking-tight leading-tight">Meus Certificados</h1>
            <p class="text-[15px] text-edtech-navy-soft font-medium mt-2 max-w-3xl leading-relaxed">
                Concluiu, recebeu: seus certificados aparecem aqui automaticamente, prontos para baixar e compartilhar.
            </p>
        </div>

        @if($feedback)
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-[16px] p-4 text-sm font-medium" role="status">{{ $feedback }}</div>
        @endif

        @if($valid->isEmpty() && $almostThere->isEmpty() && $inactive->isEmpty())
            <div class="bg-edtech-surface border border-edtech-border rounded-[16px] p-10 text-center shadow-card">
                <h2 class="text-lg font-semibold text-edtech-text">Nenhum certificado por aqui ainda</h2>
                <p class="text-sm text-edtech-muted mt-2">Escolha um curso, conclua as aulas e o certificado aparece aqui sozinho.</p>
                <a href="{{ route('catalog.index') }}" class="inline-flex mt-5 px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors min-h-[44px] items-center">
                    Ver catálogo de cursos
                </a>
            </div>
        @endif

        @foreach($valid as $certificate)
            @php
                $verifyUrl = $certificate->verificationUrl();
                $linkedInUrl = 'https://www.linkedin.com/profile/add?startTask=CERTIFICATION_NAME&name='.urlencode($certificate->course_title ?? 'Certificado Alvora')
                    .'&organizationName='.urlencode($certificate->issuer_name ?? 'Alvora')
                    .'&issueYear='.$certificate->issued_at->format('Y').'&issueMonth='.$certificate->issued_at->format('n')
                    .'&certUrl='.urlencode($verifyUrl).'&certId='.urlencode($certificate->validation_code);
            @endphp
            <article class="bg-edtech-surface border border-edtech-border rounded-[16px] p-5 sm:p-6 shadow-card">
                <div class="flex flex-col sm:flex-row gap-5">
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold text-edtech-text text-lg leading-snug">{{ $certificate->course_title }}</h2>
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">Válido</span>
                            @if($certificate->learning_track_id)
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-edtech-blue-light text-edtech-blue border-edtech-border">Trilha</span>
                            @endif
                        </div>
                        <p class="text-[13px] text-edtech-muted mt-1.5 leading-relaxed">
                            Emitido por {{ $certificate->issuer_name }} em {{ $certificate->issued_at->format('d/m/Y') }}
                            · {{ $certificate->formattedWorkload() }}
                            · Código <span class="font-mono font-semibold">{{ $certificate->validation_code }}</span>
                        </p>

                        <div class="flex flex-wrap gap-2 mt-4" x-data="{ copied: false }">
                            <a href="{{ route('student.certificate.download', $certificate->id) }}"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors min-h-[44px]">
                                <x-icon name="download" class="w-4 h-4 text-white" /> Baixar PDF
                            </a>
                            <button type="button"
                                    @click="navigator.clipboard.writeText(@js($verifyUrl)); copied = true; setTimeout(() => copied = false, 2500)"
                                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition-colors min-h-[44px]">
                                <span x-show="!copied">Copiar link</span>
                                <span x-show="copied" x-cloak>Link copiado ✓</span>
                            </button>
                            <button type="button"
                                    @click="if (navigator.share) { navigator.share({ title: @js('Meu certificado Alvora'), text: @js('Concluí '.($certificate->course_title ?? 'um curso').' na Alvora!'), url: @js($verifyUrl) }) } else { navigator.clipboard.writeText(@js($verifyUrl)); copied = true; setTimeout(() => copied = false, 2500) }"
                                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition-colors min-h-[44px]">
                                Compartilhar
                            </button>
                            <a href="{{ $linkedInUrl }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition-colors min-h-[44px]">
                                Adicionar ao LinkedIn
                            </a>
                        </div>
                    </div>
                    <div class="shrink-0 text-center">
                        <img src="{{ $qrByCertificate[$certificate->id] ?? '' }}" width="104" height="104"
                             alt="QR Code de verificação do certificado {{ $certificate->validation_code }}"
                             class="rounded-xl border border-edtech-border bg-white p-1.5 mx-auto">
                        <p class="text-[11px] text-edtech-muted mt-1.5">Aponte a câmera<br>para verificar</p>
                    </div>
                </div>
            </article>
        @endforeach

        @if($almostThere->isNotEmpty())
            <h2 class="font-semibold text-xl text-edtech-text mt-2">Quase lá</h2>
            @foreach($almostThere as $item)
                @php $req = $item['requirements']; $enrollment = $item['enrollment']; @endphp
                <article class="bg-edtech-surface border border-edtech-border rounded-[16px] p-5 sm:p-6 shadow-card">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-edtech-text">{{ $enrollment->course->title }}</h3>
                            <div class="w-full h-2 rounded-full bg-edtech-border overflow-hidden mt-3" role="progressbar"
                                 aria-valuenow="{{ $req['progress_percent'] }}" aria-valuemin="0" aria-valuemax="100"
                                 aria-label="Progresso do curso">
                                <div class="h-full rounded-full bg-gradient-to-r from-edtech-blue to-edtech-blue-dark" style="width: {{ $req['progress_percent'] }}%"></div>
                            </div>
                            <ul class="mt-3 space-y-1.5 text-sm">
                                <li class="flex items-center gap-2 {{ $req['lessons_done'] >= $req['lessons_total'] ? 'text-emerald-700' : 'text-edtech-muted' }}">
                                    <span aria-hidden="true">{{ $req['lessons_done'] >= $req['lessons_total'] ? '✓' : '○' }}</span>
                                    Aulas: {{ $req['lessons_done'] }} de {{ $req['lessons_total'] }} concluídas
                                </li>
                                @if($req['quizzes_total'] > 0)
                                    <li class="flex items-center gap-2 {{ $req['quizzes_passed'] >= $req['quizzes_total'] ? 'text-emerald-700' : 'text-edtech-muted' }}">
                                        <span aria-hidden="true">{{ $req['quizzes_passed'] >= $req['quizzes_total'] ? '✓' : '○' }}</span>
                                        Quizzes obrigatórios: {{ $req['quizzes_passed'] }} de {{ $req['quizzes_total'] }} aprovados
                                    </li>
                                @endif
                                <li class="flex items-center gap-2 text-edtech-muted">
                                    <span aria-hidden="true">○</span> Certificado emitido automaticamente ao concluir
                                </li>
                            </ul>
                            @if($req['eligible'] && $nameLooksIncomplete)
                                <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5 mt-3">
                                    O certificado sairá para <strong>{{ $userName }}</strong>. Está certo?
                                    <a href="{{ route('settings.profile') }}" class="underline font-semibold">Editar nome</a>
                                </p>
                            @endif
                        </div>
                        <div class="shrink-0">
                            @if($req['eligible'])
                                <button type="button" wire:click="confirmNameAndIssue({{ $enrollment->id }})"
                                        class="inline-flex items-center px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors min-h-[44px]">
                                    Receber meu certificado
                                </button>
                            @else
                                <a href="{{ $req['next_url'] }}"
                                   class="inline-flex items-center px-5 py-2.5 rounded-xl bg-edtech-blue hover:bg-edtech-blue-hover text-white text-sm font-semibold transition-colors min-h-[44px]">
                                    {{ $req['next_step'] }}
                                </a>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        @endif

        @if($inactive->isNotEmpty())
            <h2 class="font-semibold text-xl text-edtech-text mt-2">Histórico</h2>
            @foreach($inactive as $certificate)
                <article class="bg-slate-50 border border-edtech-border rounded-[16px] p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-semibold text-slate-700">{{ $certificate->course_title }}</h3>
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-200">{{ $certificate->statusLabel() }}</span>
                    </div>
                    <p class="text-[13px] text-edtech-muted mt-1.5">
                        Código {{ $certificate->validation_code }} · emitido em {{ $certificate->issued_at->format('d/m/Y') }}
                        @if($certificate->status === 'revoked')
                            · Este certificado não está mais válido. Se a compra foi reembolsada, um novo certificado nasce ao concluir o curso novamente.
                        @else
                            · Substituído por uma versão mais recente, que está na sua carteira.
                        @endif
                    </p>
                </article>
            @endforeach
        @endif
    </section>
</div>
