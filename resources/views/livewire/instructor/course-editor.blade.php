<div x-data="{ showPublicPreviewModal: false, previewDevice: 'desktop' }" class="px-4 py-6 sm:px-6 lg:px-8 flex flex-col gap-6 max-w-[1600px] mx-auto w-full min-w-0">
    <!-- SUB-NAV / BREADCRUMBS & STATUS TOP BAR -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('instructor.courses.index') }}" 
               class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-blue-600 transition-colors bg-white px-2.5 py-1.5 rounded-lg border border-slate-200 shadow-2xs">
                <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                <span>Voltar aos Cursos</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="text-xs text-slate-500 font-medium">Home</span>
            <span class="text-slate-300">/</span>
            <span class="text-xs text-slate-500 font-medium">Cursos</span>
            <span class="text-slate-300">/</span>
            <span class="text-xs text-slate-800 font-semibold">{{ $courseId ? 'Atualizar Curso' : 'Novo Curso' }}</span>
        </div>

        <div class="flex items-center gap-2">
            @if($courseId)
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-mono font-medium bg-slate-100 text-slate-600 border border-slate-200/80">
                    ID: #{{ $courseId }}
                </span>
                @if($status === 'published')
                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700">
                        Publicado
                    </span>
                @elseif($status === 'draft')
                    <span class="inline-flex items-center rounded-md bg-amber-500 px-2.5 py-0.5 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-amber-600">
                        Rascunho
                    </span>
                @else
                    <span class="inline-flex items-center rounded-md bg-slate-600 px-2.5 py-0.5 text-xs font-semibold text-white shadow-sm">
                        Arquivado
                    </span>
                @endif
            @else
                <span class="inline-flex items-center rounded-md bg-blue-600 px-2.5 py-0.5 text-xs font-semibold text-white shadow-sm">
                    Novo Cadastro
                </span>
            @endif
        </div>
    </div>

    <!-- FORM HEADER COM AÇÕES NO CANTO DIREITO -->
    <header class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-2 border-b border-slate-200/70">
        <div class="flex flex-col gap-1 max-w-3xl">
            <h1 class="font-headline-lg text-headline-lg text-slate-900 font-bold tracking-tight">
                {{ $courseId ? 'Atualizar: ' . ($title ?: 'Curso') : ($ownership_context === 'independent' ? 'Criar Novo Curso Independente' : 'Criar Novo Treinamento Corporativo') }}
            </h1>
            <p class="text-xs text-slate-500">
                {{ $courseId ? 'Atualize as informações gerais, grade curricular e avaliações deste curso.' : ($ownership_context === 'independent' ? 'Preencha os dados essenciais do seu curso. A publicação passa pela revisão da Alvora.' : 'Preencha os dados essenciais para cadastrar um novo programa de capacitação no catálogo da empresa.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('instructor.courses.index') }}" 
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors text-xs font-semibold">
                Descartar Alterações
            </a>

            @if($courseId && $slug)
                <button type="button" 
                        @click="showPublicPreviewModal = true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 transition-colors text-xs font-semibold border border-slate-200 shadow-2xs cursor-pointer"
                        title="Simular visualização da página pública com troca de tela (Desktop/Tablet/Mobile)">
                    <x-icon name="eye" class="w-3.5 h-3.5 text-slate-600 shrink-0" />
                    <span>Prévia da Página</span>
                </button>

                <a href="{{ route('courses.public.show', $slug) }}?preview=1" 
                   target="_blank"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition-colors text-xs font-semibold border border-indigo-200/80 shadow-2xs"
                   title="Abrir a página pública deste curso em uma nova aba do navegador">
                    <x-icon name="box-arrow-up-right" class="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                    <span>Ver Página Pública</span>
                </a>
            @endif

            @if($courseId)
                <a href="{{ route('instructor.courses.curriculum', $courseId) }}" 
                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white text-slate-700 hover:bg-slate-50 transition-colors text-xs font-semibold border border-slate-200 shadow-2xs">
                    <x-icon name="collection-play" class="w-4 h-4 text-slate-500 shrink-0" />
                    <span>Grade Curricular</span>
                </a>
            @endif

            <button type="button" 
                    wire:click="save" 
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-blue-600 text-white hover:bg-blue-700 transition-all text-xs font-semibold shadow-sm cursor-pointer disabled:opacity-50">
                <span wire:loading.remove wire:target="save" class="flex items-center gap-1.5">
                    <x-icon name="check-lg" class="w-4 h-4 shrink-0" />
                    <span>{{ $courseId ? 'Salvar Alterações' : 'Criar Curso' }}</span>
                </span>
                <span wire:loading wire:target="save" class="flex items-center gap-1.5">
                    <svg class="animate-spin h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span>Salvando...</span>
                </span>
            </button>
        </div>
    </header>

    <!-- NAVEGAÇÃO DE ABAS NO PADRÃO STITCH -->
    <div class="flex items-center gap-2 border-b border-slate-200 overflow-x-auto select-none">
        <!-- Aba 1: Informações Básicas -->
        <button type="button" 
                wire:click="setTab('basic')" 
                class="flex items-center gap-2 px-4 py-3 text-sm shrink-0 transition-colors {{ $activeTab === 'basic' ? 'font-semibold text-blue-600 border-b-2 border-blue-600' : 'font-medium text-slate-500 hover:text-slate-800 border-b-2 border-transparent' }}">
            <span class="flex items-center justify-center w-5 h-5 rounded-full {{ $activeTab === 'basic' ? 'bg-blue-50 text-blue-600' : 'bg-slate-100 text-slate-500' }} text-xs font-bold">1</span>
            <span>Informações Básicas</span>
        </button>

        <!-- Aba 2: Grade Curricular -->
        @if($courseId)
            <a href="{{ route('instructor.courses.curriculum', $courseId) }}" 
               class="flex items-center gap-2 px-4 py-3 text-sm font-medium text-slate-500 hover:text-slate-800 border-b-2 border-transparent transition-colors shrink-0">
                <span class="flex items-center justify-center w-5 h-5 rounded-full bg-slate-100 text-slate-500 text-xs font-bold">2</span>
                <span>Grade Curricular</span>
                @if($course)
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600 border border-slate-200/60">
                        {{ $course->modules_count }} Módulos / {{ $course->lessons_count }} Aulas
                    </span>
                @endif
            </a>
        @else
            <div class="flex items-center gap-2 px-4 py-3 text-sm font-medium text-slate-400 border-b-2 border-transparent shrink-0 opacity-60 cursor-not-allowed" title="Disponível após criar o curso">
                <span class="flex items-center justify-center w-5 h-5 rounded-full bg-slate-100 text-slate-400 text-xs font-bold">2</span>
                <span>Grade Curricular</span>
            </div>
        @endif

        <!-- Aba 3: Avaliações & Quizzes -->
        @if($courseId)
            <button type="button" 
                    wire:click="setTab('quizzes')" 
                    class="flex items-center gap-2 px-4 py-3 text-sm shrink-0 transition-colors {{ $activeTab === 'quizzes' ? 'font-semibold text-blue-600 border-b-2 border-blue-600' : 'font-medium text-slate-500 hover:text-slate-800 border-b-2 border-transparent' }}">
                <span class="flex items-center justify-center w-5 h-5 rounded-full {{ $activeTab === 'quizzes' ? 'bg-blue-50 text-blue-600' : 'bg-slate-100 text-slate-500' }} text-xs font-bold">3</span>
                <span>Avaliações & Quizzes</span>
                @if($course && $course->quizzes_count > 0)
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600 border border-slate-200/60">
                        {{ $course->quizzes_count }} Quizzes
                    </span>
                @endif
            </button>
        @else
            <div class="flex items-center gap-2 px-4 py-3 text-sm font-medium text-slate-400 border-b-2 border-transparent shrink-0 opacity-60 cursor-not-allowed" title="Disponível após criar o curso">
                <span class="flex items-center justify-center w-5 h-5 rounded-full bg-slate-100 text-slate-400 text-xs font-bold">3</span>
                <span>Avaliações & Quizzes</span>
            </div>
        @endif

        <!-- Aba 4: Mídia & Publicação -->
        @if($courseId)
            <button type="button" 
                    wire:click="setTab('publish')" 
                    class="flex items-center gap-2 px-4 py-3 text-sm shrink-0 transition-colors {{ $activeTab === 'publish' ? 'font-semibold text-blue-600 border-b-2 border-blue-600' : 'font-medium text-slate-500 hover:text-slate-800 border-b-2 border-transparent' }}">
                <span class="flex items-center justify-center w-5 h-5 rounded-full {{ $activeTab === 'publish' ? 'bg-blue-50 text-blue-600' : 'bg-slate-100 text-slate-500' }} text-xs font-bold">4</span>
                <span>Mídia & Publicação</span>
                @if($status === 'published')
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-600 text-white shadow-sm">
                        Publicado
                    </span>
                @else
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-500 text-white shadow-sm">
                        Rascunho
                    </span>
                @endif
            </button>
        @endif
    </div>

    <!-- ======================================================== -->
    <!-- ABA 1: INFORMAÇÕES BÁSICAS (LAYOUT 2 COLUNAS DO STITCH) -->
    <!-- ======================================================== -->
    @if($activeTab === 'basic')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- COLUNA ESQUERDA: DADOS GERAIS (8 COLUNAS) -->
            <div class="lg:col-span-8 flex flex-col gap-6">
                <!-- CARD 1: FORMULÁRIO GERAL -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col gap-5">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center font-bold text-sm">
                                <x-icon name="file-earmark-text" class="w-4 h-4" />
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-slate-800">Dados Gerais do Treinamento</h2>
                                <p class="text-xs text-slate-400">Informações fundamentais visíveis no catálogo corporativo</p>
                            </div>
                        </div>
                        <span class="text-[11px] text-slate-400">Campos obrigatórios com *</span>
                    </div>

                    <!-- Título do Curso -->
                    <div class="flex flex-col gap-1.5">
                        <label class="text-xs font-semibold text-slate-700" for="course-title">
                            Título do Curso *
                        </label>
                        <input id="course-title" 
                               wire:model.live.debounce.300ms="title" 
                               type="text" 
                               placeholder="Ex: Desenvolvimento de temas WordPress com Bootstrap"
                               class="w-full h-10 px-3.5 rounded-xl bg-white border @error('title') border-rose-500 @else border-slate-200 @enderror text-slate-800 text-sm font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 shadow-2xs transition-all">
                        @error('title')
                            <span class="text-rose-500 text-xs">{{ $message }}</span>
                        @enderror
                    </div>

                    <!-- Grid: Categoria Principal & Instrutor Responsável -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-xs font-semibold text-slate-700" for="course-category">
                                Categoria do Treinamento
                            </label>
                            <div class="relative">
                                <select id="course-category" 
                                        wire:model="category_id"
                                        class="w-full h-10 pl-3.5 pr-8 rounded-xl bg-white border @error('category_id') border-rose-500 @else border-slate-200 @enderror text-slate-800 text-xs font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 appearance-none cursor-pointer shadow-2xs">
                                    <option value="">Selecione uma categoria...</option>
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat->id }}" class="font-bold">{{ $cat->name }} (Principal)</option>
                                        @foreach($cat->subcategories as $sub)
                                            <option value="{{ $sub->id }}">&nbsp;&nbsp;↳ {{ $sub->name }}</option>
                                        @endforeach
                                    @endforeach
                                </select>
                                <x-icon name="chevron-down" class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            </div>
                            @error('category_id')
                                <span class="text-rose-500 text-xs">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label class="text-xs font-semibold text-slate-700" for="course-instructor">
                                Instrutor Responsável *
                            </label>
                            <div class="relative">
                                <select id="course-instructor" 
                                        wire:model="instructor_id"
                                        class="w-full h-10 pl-3.5 pr-8 rounded-xl bg-white border @error('instructor_id') border-rose-500 @else border-slate-200 @enderror text-slate-800 text-xs font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 appearance-none cursor-pointer shadow-2xs">
                                    <option value="">Selecione o instrutor titular...</option>
                                    @foreach($instructors as $inst)
                                        <option value="{{ $inst->id }}">{{ $inst->name }} ({{ $inst->email }})</option>
                                    @endforeach
                                </select>
                                <x-icon name="chevron-down" class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            </div>
                            @error('instructor_id')
                                <span class="text-rose-500 text-xs">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>


                    <!-- Contexto de propriedade e comercialização -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-xs font-semibold text-slate-700" for="course-context">Contexto do curso *</label>
                            <select id="course-context" wire:model.live="ownership_context" @disabled($courseId)
                                    class="w-full h-10 px-3.5 rounded-xl bg-white border border-slate-200 text-slate-800 text-xs font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-500">
                                @if($canTeachCorporate || $ownership_context === 'corporate')
                                    <option value="corporate">Corporativo{{ $companyName ? ' — '.$companyName : '' }}</option>
                                @endif
                                @if($canTeachIndependent || $ownership_context === 'independent')
                                    <option value="independent">Instrutor independente</option>
                                @endif
                            </select>
                            <span class="text-[11px] leading-relaxed text-slate-500">
                                {{ $ownership_context === 'independent' ? 'Curso seu, sem vínculo com empresa. Publicação sujeita à revisão da Alvora.' : 'Curso vinculado à empresa ativa e ao isolamento corporativo.' }}
                            </span>
                            @error('ownership_context')<span class="text-rose-500 text-xs">{{ $message }}</span>@enderror
                        </div>

                        @if($ownership_context === 'independent')
                            <div class="flex flex-col gap-1.5">
                                <label class="text-xs font-semibold text-slate-700" for="course-price">Preço para o aluno (R$)</label>
                                <input id="course-price" wire:model="price" type="text" inputmode="decimal" placeholder="149,90"
                                       class="w-full h-10 px-3.5 rounded-xl bg-white border @error('price') border-rose-500 @else border-slate-200 @enderror text-slate-800 text-sm font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 shadow-2xs">
                                <span class="text-[11px] leading-relaxed text-slate-500">Use 0,00 para gratuito. Comissão da plataforma conforme seu perfil; checkout entra na próxima fase.</span>
                                @error('price')<span class="text-rose-500 text-xs">{{ $message }}</span>@enderror
                            </div>
                        @endif

                        @if($courseId && $ownership_context === 'independent')
                            <div class="md:col-span-2 flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold text-slate-700">Revisão Alvora:</span>
                                @if($review_status === 'approved')
                                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-0.5 font-semibold text-white">Aprovado</span>
                                @elseif($review_status === 'rejected')
                                    <span class="inline-flex items-center rounded-md bg-rose-600 px-2.5 py-0.5 font-semibold text-white">Rejeitado</span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-amber-500 px-2.5 py-0.5 font-semibold text-white">Aguardando revisão</span>
                                @endif
                                @if($course?->review_notes)
                                    <span class="text-slate-500">{{ $course->review_notes }}</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <!-- Descrição Completa com Editor WYSIWYG Estilo Stitch -->
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-semibold text-slate-700" for="course-description">
                                Descrição Completa e Objetivos Pedagógicos
                            </label>
                            <span class="inline-flex items-center gap-1 text-[11px] text-blue-600 font-medium">
                                <x-icon name="stars" class="w-3.5 h-3.5 text-blue-600" />
                                <span>Assistente Alvora IA Habilitado</span>
                            </span>
                        </div>

                        <x-wysiwyg 
                            id="course-description" 
                            wire:model="description" 
                            placeholder="Descreva a ementa do treinamento, competências desenvolvidas, metodologia e metas de aprendizagem para os colaboradores..."
                            minHeight="180px"
                        />
                        @error('description')
                            <span class="text-rose-500 text-xs">{{ $message }}</span>
                        @enderror
                    </div>

                    <!-- URL da Capa / Thumbnail (Campo Real do Eloquent) -->
                    <div class="flex flex-col gap-1.5 pt-2 border-t border-slate-100">
                        <label class="text-xs font-semibold text-slate-700" for="course-thumbnail">
                            URL da Imagem de Capa (Banner 16:9)
                        </label>
                        <input id="course-thumbnail" 
                               wire:model.live.debounce.300ms="thumbnail" 
                               type="url" 
                               placeholder="https://exemplo.com/imagem-do-curso.jpg"
                               class="w-full h-10 px-3.5 rounded-xl bg-white border border-slate-200 text-slate-800 text-xs font-medium focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 shadow-2xs transition-all">
                        <span class="text-[11px] text-slate-400">Recomendado formato horizontal widescreen (ex: 1280x720).</span>
                    </div>
                </div>

                <!-- CARD 2: OBJETIVOS & COMPETÊNCIAS PEDAGÓGICAS (ESTILO STITCH) -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col gap-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-sm">
                                <x-icon name="check2-circle" class="w-4 h-4" />
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-slate-800">Objetivos de Aprendizagem & Competências</h2>
                                <p class="text-xs text-slate-400">Critérios validados e monitorados pelo Score de Retenção de IA</p>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2.5">
                        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div class="flex items-center gap-3">
                                <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold shrink-0">1</div>
                                <span class="text-xs font-medium text-slate-700">Domínio técnico e aplicação prática nas demandas corporativas da empresa</span>
                            </div>
                            <span class="text-xs text-emerald-600 font-semibold">Monitorado</span>
                        </div>

                        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div class="flex items-center gap-3">
                                <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold shrink-0">2</div>
                                <span class="text-xs font-medium text-slate-700">Participação ativa nas aulas e fixação contínua do conteúdo através de avaliações</span>
                            </div>
                            <span class="text-xs text-emerald-600 font-semibold">Monitorado</span>
                        </div>

                        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div class="flex items-center gap-3">
                                <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold shrink-0">3</div>
                                <span class="text-xs font-medium text-slate-700">Geração e emissão automática de certificado após cumprimento integral da ementa</span>
                            </div>
                            <span class="text-xs text-emerald-600 font-semibold">Automático</span>
                        </div>
                    </div>
                </div>

                <!-- ALERTAS DE VALIDAÇÃO & BARRA DE AÇÃO INFERIOR -->
                @if($errors->any())
                    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex flex-col gap-1 shadow-xs">
                        <span class="font-bold flex items-center gap-1.5 text-rose-700">
                            <x-icon name="exclamation-triangle" class="w-4 h-4 shrink-0" />
                            Não foi possível salvar o treinamento. Verifique as pendências:
                        </span>
                        <ul class="list-disc list-inside space-y-0.5 mt-1 text-rose-700 font-medium">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <span class="text-xs text-slate-500">
                        {{ $courseId ? 'Todas as alterações são salvas e auditadas no sistema.' : 'Após criar, você será direcionado para adicionar módulos e aulas.' }}
                    </span>
                    <button type="button" 
                            wire:click="save" 
                            wire:loading.attr="disabled"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 text-white hover:bg-blue-700 transition-all text-xs font-semibold shadow-sm cursor-pointer disabled:opacity-50 shrink-0">
                        <span wire:loading.remove wire:target="save" class="flex items-center gap-1.5">
                            <x-icon name="check-lg" class="w-4 h-4 shrink-0" />
                            <span>{{ $courseId ? 'Salvar Alterações' : 'Criar Curso' }}</span>
                        </span>
                        <span wire:loading wire:target="save" class="flex items-center gap-1.5">
                            <svg class="animate-spin h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>Salvando...</span>
                        </span>
                    </button>
                </div>
            </div>

            <!-- COLUNA DIREITA: RESUMO, SAÚDE & PARÂMETROS (4 COLUNAS) -->
            <div class="lg:col-span-4 flex flex-col gap-6">
                <!-- CARD RESUMO & SAÚDE DO CURSO -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col gap-4">
                    <h2 class="text-sm font-semibold text-slate-800 border-b border-slate-100 pb-2.5">
                        Resumo Rápido & Saúde do Curso
                    </h2>

                    <!-- Thumbnail Preview (Compact h-36) -->
                    <div class="relative rounded-xl overflow-hidden border border-slate-200 shadow-2xs group h-36 bg-slate-100 flex items-center justify-center">
                        @if($thumbnail)
                            <img alt="Capa do Curso" class="w-full h-full object-cover" src="{{ $thumbnail }}">
                            <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                <a href="#course-thumbnail" class="px-3 py-1.5 rounded-lg bg-white/90 text-slate-800 text-xs font-semibold shadow hover:bg-white transition-colors">
                                    Alterar Capa
                                </a>
                            </div>
                        @else
                            <div class="flex flex-col items-center justify-center text-slate-400 gap-1">
                                <x-icon name="image" class="w-8 h-8 text-slate-400" />
                                <span class="text-xs font-semibold">Sem Imagem de Capa</span>
                            </div>
                        @endif
                    </div>

                    <!-- 4 Métricas em Grid 2x2 -->
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/60">
                            <span class="text-[11px] text-slate-400 font-medium block">Matrículas Ativas</span>
                            <span class="text-base font-bold text-slate-800">{{ $course?->enrollments_count ?? 0 }} {{ ($course?->enrollments_count ?? 0) === 1 ? 'Aluno' : 'Alunos' }}</span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/60">
                            <span class="text-[11px] text-slate-400 font-medium block">Total de Aulas</span>
                            <span class="text-base font-bold text-slate-800">{{ $course?->lessons_count ?? 0 }} Lições</span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/60">
                            <span class="text-[11px] text-slate-400 font-medium block">Módulos</span>
                            <span class="text-base font-bold text-slate-800">{{ $course?->modules_count ?? 0 }} Seções</span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/60">
                            <span class="text-[11px] text-slate-400 font-medium block">Quizzes Ativos</span>
                            <span class="text-base font-bold text-slate-800">{{ $course?->quizzes_count ?? 0 }} Provas</span>
                        </div>
                    </div>

                    <!-- Box IA Copilot Insights do Stitch -->
                    <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200/80 flex flex-col gap-2">
                        <div class="flex items-center gap-1.5 text-blue-700 text-xs font-semibold">
                            <x-icon name="stars" class="w-4 h-4 text-blue-600 shrink-0" />
                            <span>Alvora Copilot Insights</span>
                        </div>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            O cálculo preditivo do Score de Evasão analisa a frequência com que os colaboradores acessam as lições deste curso para acionar suporte preventivo.
                        </p>
                    </div>
                </div>

                <!-- CARD PARÂMETROS DE ACESSO & PUBLICAÇÃO -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col gap-4">
                    <h2 class="text-sm font-semibold text-slate-800 border-b border-slate-100 pb-2.5">
                        Parâmetros de Acesso & Publicação
                    </h2>

                    <div class="flex flex-col gap-3">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 font-medium">Modalidade</span>
                            <span class="px-2 py-0.5 rounded bg-slate-100 font-semibold text-slate-700 border border-slate-200/60">
                                Corporativo Ilimitado
                            </span>
                        </div>

                        <!-- Seletor de Status -->
                        <div class="flex flex-col gap-1.5 pt-2 border-t border-slate-100">
                            <label class="text-xs font-semibold text-slate-700">Status de Disponibilidade</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="p-2.5 rounded-xl border cursor-pointer transition-all flex items-center justify-between {{ $status === 'published' ? 'bg-emerald-50 border-emerald-300 text-emerald-800 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-600' }}">
                                    <span class="text-xs">Publicado</span>
                                    <input type="radio" wire:model.live="status" value="published" class="text-emerald-600 focus:ring-emerald-500">
                                </label>

                                <label class="p-2.5 rounded-xl border cursor-pointer transition-all flex items-center justify-between {{ $status === 'draft' ? 'bg-amber-50 border-amber-300 text-amber-800 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-600' }}">
                                    <span class="text-xs">Rascunho</span>
                                    <input type="radio" wire:model.live="status" value="draft" class="text-amber-600 focus:ring-amber-500">
                                </label>
                            </div>
                        </div>

                        <label class="pt-2 border-t border-slate-100 flex items-center justify-between cursor-pointer">
                            <span class="flex flex-col">
                                <span class="text-xs font-semibold text-slate-700">Certificado automático {{ $certificate_enabled ? 'ativado' : 'desativado' }}</span>
                                <span class="text-[11px] text-slate-400">Emitir ao concluir 100% das aulas e quizzes obrigatórios. Configure o modelo na aba Publicação.</span>
                            </span>
                            <input type="checkbox" wire:model.live="certificate_enabled" class="w-5 h-5 rounded text-blue-600 focus:ring-blue-500 shrink-0">
                        </label>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ======================================================== -->
    <!-- ABA 3: AVALIAÇÕES & QUIZZES (SE O CURSO ESTIVER SALVO)  -->
    <!-- ======================================================== -->
    @if($activeTab === 'quizzes' && $courseId)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col gap-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
                        Avaliações e Quizzes de Retenção
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Testes de fixação aplicados aos colaboradores para medir aproveitamento e calibrar o Score de Risco de Evasão.
                    </p>
                </div>

                <a href="{{ route('instructor.courses.quizzes.create', $courseId) }}" 
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 text-white font-semibold text-xs hover:bg-blue-700 transition-colors shadow-sm self-start sm:self-auto">
                    <x-icon name="plus-lg" class="w-4 h-4" />
                    <span>Nova Avaliação</span>
                </a>
            </div>

            @if(!$course || $course->quizzes->isEmpty())
                <div class="p-12 text-center rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                    <div class="w-12 h-12 mx-auto rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                        <x-icon name="journal-text" class="w-6 h-6 text-blue-600" />
                    </div>
                    <h3 class="text-sm font-semibold text-slate-800">Nenhuma avaliação cadastrada</h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        Crie quizzes ao final de cada módulo para certificar a retenção dos colaboradores.
                    </p>
                    <a href="{{ route('instructor.courses.quizzes.create', $courseId) }}" 
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 text-white font-medium text-xs hover:bg-blue-700 transition-colors">
                        + Criar Primeira Avaliação
                    </a>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($course->quizzes as $quiz)
                        <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-slate-50 transition-colors flex flex-col justify-between gap-3 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-semibold text-slate-800">{{ $quiz->title }}</h3>
                                    <div class="flex items-center gap-2 text-xs text-slate-400 mt-1">
                                        <span>{{ $quiz->questions->count() }} questões</span>
                                        @if($quiz->module)
                                            <span>&bull;</span>
                                            <span>Módulo: {{ $quiz->module->title }}</span>
                                        @endif
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700">
                                    Corte: {{ $quiz->passing_score }}%
                                </span>
                            </div>

                            <div class="flex items-center justify-between pt-3 border-t border-slate-200/70">
                                <span class="text-[11px] font-mono text-slate-400">ID #{{ $quiz->id }}</span>
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ route('instructor.quizzes.edit', $quiz) }}" 
                                       class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 transition-colors">
                                        Editar Questões
                                    </a>
                                    <button x-on:click="AlvoraSwal.fire({ icon: 'warning', title: 'Tem certeza?', text: 'Tem certeza de que deseja excluir a avaliação \'{{ $quiz->title }}\'?', showCancelButton: true, confirmButtonColor: '#EF4444', confirmButtonText: 'Sim, excluir', cancelButtonText: 'Cancelar' }).then(r => { if (r.isConfirmed) $wire.deleteQuiz({{ $quiz->id }}) })" 
                                            type="button" 
                                            class="p-1 rounded-lg text-rose-500 hover:bg-rose-50 transition-colors">
                                        <x-icon name="trash3" class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <!-- ======================================================== -->
    <!-- ABA 4: MÍDIA & PUBLICAÇÃO (SE O CURSO ESTIVER SALVO)     -->
    <!-- ======================================================== -->
    @if($activeTab === 'publish' && $courseId)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col gap-6">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
                    Configurações de Publicação & URL Amigável
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">
                    Ajuste o identificador permanente (slug) do curso e o status de catálogo.
                </p>
            </div>

            <!-- Slug da URL -->
            <div class="flex flex-col gap-1.5">
                <label class="text-xs font-semibold text-slate-700" for="course-slug">
                    Identificador de URL (Slug Permanente)
                </label>
                <div class="flex items-center rounded-xl border border-slate-200 bg-slate-50 overflow-hidden focus-within:border-blue-500 focus-within:ring-1 focus-within:ring-blue-500">
                    <span class="px-3.5 py-2.5 text-xs text-slate-400 bg-slate-100 border-r border-slate-200 font-mono select-none">
                        /aluno/cursos/
                    </span>
                    <input id="course-slug" 
                           wire:model="slug" 
                           type="text" 
                           class="w-full bg-transparent px-3 py-2 text-xs text-slate-800 font-mono focus:outline-none">
                </div>
            </div>


            <!-- Fase 11: Certificado fácil — ligado por padrão, modelo pronto, prévia ao vivo -->
            <div class="border-t border-slate-100 pt-5 flex flex-col gap-4">
                <div>
                    <h3 class="text-sm font-semibold text-slate-800">Certificado</h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Já vem ativado com modelo pronto. Emitir quando concluir 100% das aulas e passar nos quizzes obrigatórios — personalizar é opcional.
                    </p>
                </div>

                <label class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                    <span>
                        <span class="block text-xs font-semibold text-slate-700">Certificado automático {{ $certificate_enabled ? 'ativado' : 'desativado' }}</span>
                        <span class="block text-[11px] text-slate-400 mt-0.5">
                            @if($certificate_enabled)
                                Alunos recebem sozinhos ao concluir. Certificados já emitidos continuam válidos se você desligar.
                            @else
                                Alunos novos não recebem certificado deste curso. Os já emitidos continuam válidos.
                            @endif
                        </span>
                    </span>
                    <input type="checkbox" wire:model.live="certificate_enabled" class="w-5 h-5 rounded text-blue-600 focus:ring-blue-500 shrink-0">
                </label>

                @if($certificate_enabled)
                    <div>
                        <span class="text-xs font-semibold text-slate-700">Modelo pronto (1 clique)</span>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mt-2">
                            @foreach($certificatePresets as $key => $preset)
                                <button type="button" wire:click="$set('certificate_preset', '{{ $key }}')"
                                        class="text-left p-3.5 rounded-xl border transition-colors min-h-[44px] {{ $certificate_preset === $key ? 'border-blue-500 bg-blue-50 ring-1 ring-blue-500' : 'border-slate-200 bg-white hover:border-blue-300' }}">
                                    <span class="block text-xs font-semibold text-slate-800">{{ $preset['label'] }}</span>
                                    <span class="block text-[11px] text-slate-400 mt-1 leading-relaxed">{{ $preset['description'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if($ownCertificateTemplates->isNotEmpty())
                            <label class="block mt-3">
                                <span class="text-xs font-semibold text-slate-700">Ou use um modelo seu já publicado</span>
                                <select wire:model.live="certificate_template_id"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                                    <option value="">Modelo padrão (Alvora)</option>
                                    @foreach($ownCertificateTemplates as $template)
                                        <option value="{{ $template->id }}">{{ $template->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <p class="text-[11px] text-slate-400 mt-2">Trocar o modelo vale para novos certificados; os já emitidos não mudam.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="block">
                            <span class="text-xs font-semibold text-slate-700">Nome do emissor (opcional)</span>
                            <input type="text" wire:model.live.debounce.400ms="certificate_issuer_name"
                                   placeholder="{{ $ownership_context === 'independent' ? auth()->user()->name : ($companyName ?? 'Sua empresa') }}"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-slate-700">Carga horária em horas (opcional)</span>
                            <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="certificate_workload_hours"
                                   placeholder="Automática: {{ number_format(($certificateWorkloadMinutes ?? 0) / 60, 1, ',', '.') }}h pela soma das aulas"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                        </label>
                    </div>

                    <!-- Prévia ao vivo -->
                    <div>
                        <span class="text-xs font-semibold text-slate-700">Prévia ao vivo</span>
                        @php
                            $previewDark = $certificate_preset !== 'instrutor-destaque' && $certificate_preset !== 'corporativo-limpo';
                        @endphp
                        <div class="mt-2 rounded-2xl border {{ $previewDark ? 'bg-[#0b0f19] border-indigo-500/60 text-white' : 'bg-white border-blue-200 text-slate-900' }} p-5 sm:p-7 text-center shadow-sm overflow-hidden">
                            <div class="text-[11px] font-extrabold tracking-[0.3em] {{ $previewDark ? 'text-indigo-400' : 'text-blue-600' }}">ALVORA</div>
                            <div class="text-[10px] uppercase tracking-widest {{ $previewDark ? 'text-slate-400' : 'text-slate-500' }} mt-1">
                                {{ $certificate_issuer_name ?: ($ownership_context === 'independent' ? auth()->user()->name : ($companyName ?? 'Sua empresa')) }} • Plataforma Alvora
                            </div>
                            <div class="text-lg sm:text-xl font-bold uppercase tracking-widest mt-4">Certificado de Conclusão</div>
                            <div class="text-xs {{ $previewDark ? 'text-slate-400' : 'text-slate-500' }} mt-3">Certificamos que</div>
                            <div class="text-xl sm:text-2xl font-bold {{ $previewDark ? 'text-sky-400' : 'text-blue-600' }} mt-1 break-words">Maria Silva Santos</div>
                            <p class="text-xs sm:text-sm {{ $previewDark ? 'text-slate-300' : 'text-slate-600' }} mt-3 leading-relaxed max-w-xl mx-auto">
                                concluiu o curso <strong>"{{ $title ?: 'Nome do seu curso' }}"</strong>,
                                com carga horária de {{ $certificate_workload_hours !== '' ? $certificate_workload_hours.'h' : number_format(($certificateWorkloadMinutes ?? 0) / 60, 1, ',', '.').'h' }}.
                            </p>
                            <div class="text-[10px] font-mono {{ $previewDark ? 'text-slate-500' : 'text-slate-400' }} mt-4">
                                Código ALV-{{ date('Y') }}-XXXXXX • Verificação com QR Code
                            </div>
                        </div>
                    </div>

                    <a href="{{ route('instructor.certificate-templates.index') }}"
                       class="text-xs font-semibold text-blue-600 hover:text-blue-700 underline self-start">
                        Personalizar avançado (editor visual) — opcional
                    </a>
                @endif
            </div>

            <!-- Botão Salvar -->
            <div class="flex justify-end pt-4 border-t border-slate-100">
                <button type="button" 
                        wire:click="save" 
                        wire:loading.attr="disabled"
                        class="px-5 py-2 rounded-xl bg-blue-600 text-white font-semibold text-xs hover:bg-blue-700 transition-all shadow-sm">
                    Salvar Publicação
                </button>
            </div>
        </div>
    @endif

    <!-- ======================================================== -->
    <!-- MODAL DE PRÉ-VISUALIZAÇÃO COMPLETA DA PÁGINA DO CURSO    -->
    <!-- ======================================================== -->
    @if($courseId && $slug)
        <div x-show="showPublicPreviewModal" 
             x-cloak
             style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-5 bg-slate-900/80 backdrop-blur-sm"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0">

            <div class="relative w-full h-[95vh] max-w-7xl bg-white rounded-2xl shadow-2xl flex flex-col overflow-hidden border border-slate-700"
                 @click.outside="showPublicPreviewModal = false">
                
                <!-- Barra de Navegador do Simulador -->
                <div class="px-4 py-2.5 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800 shrink-0 select-none">
                    <div class="flex items-center gap-3">
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="showPublicPreviewModal = false" class="w-3 h-3 rounded-full bg-rose-500 hover:opacity-80 transition-opacity cursor-pointer" title="Fechar"></button>
                            <span class="w-3 h-3 rounded-full bg-amber-500 inline-block"></span>
                            <span class="w-3 h-3 rounded-full bg-emerald-500 inline-block"></span>
                        </div>
                        <div class="h-4 w-px bg-slate-700 mx-1"></div>
                        <div class="flex items-center gap-2 text-xs font-medium text-slate-300">
                            <x-icon name="globe" class="w-3.5 h-3.5 text-blue-400" />
                            <span class="font-mono text-slate-300 text-[11px] truncate max-w-xs sm:max-w-md">{{ url('/cursos/' . $slug) }}</span>
                        </div>
                    </div>

                    <!-- Controles: Dispositivos, Nova Aba e Fechar -->
                    <div class="flex items-center gap-2">
                        <!-- Alternar Desktop / Tablet / Mobile -->
                        <div class="hidden sm:flex items-center gap-1 bg-slate-800 p-0.5 rounded-lg border border-slate-700 text-xs">
                            <button type="button" 
                                    @click="previewDevice = 'desktop'"
                                    :class="previewDevice === 'desktop' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-400 hover:text-white'"
                                    class="flex items-center gap-1 px-2 py-1 rounded transition-colors text-[11px] cursor-pointer" title="Visão Desktop Completa">
                                <x-icon name="laptop" class="w-3.5 h-3.5" />
                                <span>Desktop</span>
                            </button>
                            <button type="button" 
                                    @click="previewDevice = 'tablet'"
                                    :class="previewDevice === 'tablet' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-400 hover:text-white'"
                                    class="flex items-center gap-1 px-2 py-1 rounded transition-colors text-[11px] cursor-pointer" title="Visão Tablet (768px)">
                                <x-icon name="tablet" class="w-3.5 h-3.5" />
                                <span>Tablet</span>
                            </button>
                            <button type="button" 
                                    @click="previewDevice = 'mobile'"
                                    :class="previewDevice === 'mobile' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-400 hover:text-white'"
                                    class="flex items-center gap-1 px-2 py-1 rounded transition-colors text-[11px] cursor-pointer" title="Visão Mobile (390px)">
                                <x-icon name="phone" class="w-3.5 h-3.5" />
                                <span>Mobile</span>
                            </button>
                        </div>

                        <!-- Abrir em Nova Aba Real -->
                        <a href="{{ route('courses.public.show', $slug) }}?preview=1" 
                           target="_blank" 
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold shadow-xs transition-colors"
                           title="Abrir em aba real do navegador">
                            <x-icon name="box-arrow-up-right" class="w-3 h-3" />
                            <span>Abrir em Nova Aba</span>
                        </a>

                        <!-- Fechar -->
                        <button type="button" 
                                @click="showPublicPreviewModal = false"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                                title="Fechar Prévia (ESC)">
                            <x-icon name="x-lg" class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- Janela do Iframe -->
                <div class="flex-1 w-full bg-slate-200/70 flex items-center justify-center overflow-auto p-2 sm:p-4">
                    <div :class="{
                        'w-full h-full rounded-lg shadow-sm': previewDevice === 'desktop',
                        'w-[768px] h-full shadow-2xl rounded-2xl border-4 border-slate-800': previewDevice === 'tablet',
                        'w-[390px] h-full shadow-2xl rounded-3xl border-8 border-slate-800': previewDevice === 'mobile'
                    }" class="transition-all duration-300 bg-white overflow-hidden flex flex-col">
                        <iframe x-ref="previewFrame" 
                                :src="showPublicPreviewModal ? '{{ route('courses.public.show', $slug) }}?preview=1' : 'about:blank'" 
                                class="w-full flex-1 border-0"
                                title="Prévia Real da Página Pública do Curso"></iframe>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
