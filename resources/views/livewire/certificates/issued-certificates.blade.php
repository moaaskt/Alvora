<div class="flex flex-col gap-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Certificados emitidos</h1>
            <p class="text-sm text-slate-500 mt-1 max-w-2xl">
                Quem concluiu aparece aqui automaticamente. Emita para elegíveis, reenvie, baixe em lote e resolva exceções sem caçar aluno por aluno.
            </p>
        </div>
        <div class="flex flex-wrap gap-2 shrink-0">
            <button type="button" wire:click="issueEligible" wire:loading.attr="disabled"
                    class="inline-flex items-center px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-colors min-h-[44px]">
                Emitir para elegíveis{{ $pendingEligible > 0 ? " ({$pendingEligible})" : '' }}
            </button>
            <button type="button" wire:click="downloadZip" wire:loading.attr="disabled"
                    class="inline-flex items-center px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors min-h-[44px]">
                Baixar PDFs (ZIP)
            </button>
            <button type="button" wire:click="exportCsv"
                    class="inline-flex items-center px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors min-h-[44px]">
                Exportar CSV
            </button>
        </div>
    </div>

    @if($feedback)
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-sm font-medium" role="status">{{ $feedback }}</div>
    @endif
    @if($error)
        <div class="bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl p-4 text-sm font-medium" role="alert">{{ $error }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col sm:flex-row gap-3">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por aluno, curso ou código…"
               class="flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-blue-500 min-h-[44px]">
        <select wire:model.live="statusFilter"
                class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-blue-500 min-h-[44px]">
            <option value="">Todos os status</option>
            <option value="issued">Válidos</option>
            <option value="revoked">Revogados</option>
            <option value="superseded">Substituídos</option>
        </select>
    </div>

    @if($certificates->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-10 text-center">
            <h2 class="text-base font-semibold text-slate-800">Nenhum certificado ainda</h2>
            <p class="text-sm text-slate-500 mt-2">Quando um aluno concluir um curso, o certificado aparece aqui automaticamente.</p>
        </div>
    @else
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-slate-400 border-b border-slate-100">
                        <th class="px-4 py-3 font-semibold"><span class="sr-only">Selecionar</span></th>
                        <th class="px-4 py-3 font-semibold">Aluno</th>
                        <th class="px-4 py-3 font-semibold">Curso / Trilha</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Emitido em</th>
                        <th class="px-4 py-3 font-semibold text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($certificates as $certificate)
                        <tr>
                            <td class="px-4 py-3">
                                @if($certificate->isValid())
                                    <input type="checkbox" wire:model.live="selected" value="{{ $certificate->id }}"
                                           aria-label="Selecionar certificado de {{ $certificate->student_name }}"
                                           class="w-4 h-4 rounded text-blue-600 focus:ring-blue-500">
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="block font-semibold text-slate-800">{{ $certificate->student_name }}</span>
                                <span class="block text-xs text-slate-400 font-mono mt-0.5">{{ $certificate->validation_code }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ $certificate->course_title }}
                                <span class="block text-xs text-slate-400 mt-0.5">{{ $certificate->issuer_name }} · {{ $certificate->formattedWorkload() }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $badge = match($certificate->status) {
                                        'revoked' => 'bg-rose-50 text-rose-700 border-rose-200',
                                        'superseded' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    };
                                @endphp
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $badge }}">{{ $certificate->statusLabel() }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">{{ $certificate->issued_at?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <a href="{{ $certificate->verificationUrl() }}" target="_blank" rel="noopener"
                                       class="px-3 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold min-h-[36px] inline-flex items-center">Verificar</a>
                                    @if($certificate->isValid())
                                        <button type="button" wire:click="resend({{ $certificate->id }})"
                                                class="px-3 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold min-h-[36px]">Reenviar</button>
                                        <button type="button" wire:click="startReissue({{ $certificate->id }})"
                                                class="px-3 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold min-h-[36px]">Reemitir</button>
                                        <button type="button" wire:click="startRevoke({{ $certificate->id }})"
                                                class="px-3 py-2 rounded-lg bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 text-slate-700 text-xs font-semibold min-h-[36px]">Revogar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div>{{ $certificates->links() }}</div>
    @endif

    @if($revokingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60" role="dialog" aria-modal="true" aria-label="Revogar certificado">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 flex flex-col gap-4">
                <h2 class="text-base font-semibold text-slate-900">Revogar certificado</h2>
                <p class="text-sm text-slate-500">A verificação pública passa a mostrar "revogado" na hora. O histórico e o código são preservados.</p>
                <label class="block">
                    <span class="text-xs font-semibold text-slate-700">Motivo (auditoria)</span>
                    <input type="text" wire:model="revokeReason" placeholder="Ex.: emissão por engano"
                           class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                    @error('revokeReason') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('revokingId', null)" class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 text-xs font-semibold min-h-[44px]">Cancelar</button>
                    <button type="button" wire:click="confirmRevoke" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold min-h-[44px]">Revogar</button>
                </div>
            </div>
        </div>
    @endif

    @if($reissuingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60" role="dialog" aria-modal="true" aria-label="Reemitir certificado">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 flex flex-col gap-4">
                <h2 class="text-base font-semibold text-slate-900">Reemitir certificado</h2>
                <p class="text-sm text-slate-500">Nasce um certificado novo com código novo; o atual fica como substituído no histórico.</p>
                <label class="block">
                    <span class="text-xs font-semibold text-slate-700">Nome correto no certificado</span>
                    <input type="text" wire:model="reissueName"
                           class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                    @error('reissueName') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('reissuingId', null)" class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 text-xs font-semibold min-h-[44px]">Cancelar</button>
                    <button type="button" wire:click="confirmReissue" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold min-h-[44px]">Reemitir</button>
                </div>
            </div>
        </div>
    @endif
</div>
