{{-- Admin — criação/edição de pergunta de negócio ($pergunta null = nova) --}}
@php($_novo = ! ($pergunta?->exists))
<div class="min-h-screen bg-gray-100">
    <div class="admin-page max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $_novo ? 'Nova pergunta' : 'Editar pergunta — '.$pergunta->rotulo }}</h1>
<x-admin.ajuda>
O banco vence a pergunta derivada do catálogo quando a chave é a mesma: uma chave como certidoes_tjgo_outras sobrescreve a derivada e corrige rótulo e texto sem deploy. O padrão só aceita fonte que entrega hoje.
</x-admin.ajuda>
        </div>

        @if($_novo && ($pergunta?->chave ?? '') !== '' && in_array($pergunta->chave, $chavesDerivadas, true))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-amber-text)">
                Esta pergunta é derivada do catálogo. Ao salvar com a chave <strong>{{ $pergunta->chave }}</strong> a linha do banco sobrescreve a derivada. Revise o eixo antes de salvar.
            </div>
        @endif

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                <ul class="space-y-1">
                    @foreach($errors->all() as $_erro)
                        <li>{{ $_erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $_novo ? '/app/admin/perguntas' : '/app/admin/perguntas/'.$pergunta->id }}" class="bg-white rounded border border-gray-300 p-4 sm:p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Chave</span>
                    <input type="text" name="chave" list="chaves-derivadas" value="{{ old('chave', $pergunta->chave ?? '') }}" required maxlength="80" pattern="[a-z0-9_]+" @readonly(! $_novo)
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <datalist id="chaves-derivadas">
                        @foreach($chavesDerivadas as $_c)<option value="{{ $_c }}">@endforeach
                    </datalist>
                    <span class="text-sm text-gray-500 mt-1 block">Minúsculas, números e sublinhado. Chave igual à de uma pergunta DERIVADA do catálogo (processos_*, certidoes_*, compostas) sobrescreve a derivada; chave igual à de outra pergunta do banco é recusada.</span>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Eixo</span>
                    @php($_eixo = old('eixo', $pergunta->eixo ?? ''))
                    <select name="eixo" required class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                        <option value="" @selected($_eixo === '')>Escolha o eixo</option>
                        @foreach($eixos as $_e)
                            <option value="{{ $_e }}" @selected($_eixo === $_e)>{{ $_e }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Rótulo</span>
                <input type="text" name="rotulo" value="{{ old('rotulo', $pergunta->rotulo ?? '') }}" required maxlength="120"
                       class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </label>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Texto da pergunta</span>
                <input type="text" name="texto" value="{{ old('texto', $pergunta->texto ?? '') }}" required maxlength="255"
                       class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </label>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Cobertura</span>
                    <select name="cobertura" required class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                        @foreach($coberturas as $_cob)
                            <option value="{{ $_cob }}" @selected(old('cobertura', $pergunta->cobertura ?? 'nacional') === $_cob)>{{ $_cob }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Tipo de pessoa</span>
                    <select name="tipo_pessoa" class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                        @php($_tp = old('tipo_pessoa', $pergunta->tipo_pessoa ?? ''))
                        <option value="" @selected($_tp === '')>Todas</option>
                        <option value="PF" @selected($_tp === 'PF')>PF</option>
                        <option value="PJ" @selected($_tp === 'PJ')>PJ</option>
                    </select>
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">UF</span>
                    <select name="uf" class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                        @php($_uf = old('uf', $pergunta->uf ?? ''))
                        <option value="" @selected($_uf === '')>Nacional</option>
                        @foreach(\App\Support\Uf::TODAS as $_sigla)
                            <option value="{{ $_sigla }}" @selected($_uf === $_sigla)>{{ $_sigla }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Resposta quando não entregamos</span>
                <textarea name="resposta" rows="3" maxlength="2000"
                          class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">{{ old('resposta', $pergunta->resposta ?? '') }}</textarea>
                <span class="text-sm text-gray-500 mt-1 block">Texto falado ao cliente pelo assistente. Sem emoji.</span>
            </label>

            @if(count($padraoCaiu))
                <div class="rounded border border-gray-300 border-l-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-amber-text)">
                    <p class="font-semibold">Fonte que saiu do padrão</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach($padraoCaiu as $_c)
                            <li>{{ $_c['nome'] }} ({{ $_c['chave'] }}) saiu do padrão: {{ $_c['motivo'] }}. O padrão só aceita fonte que entrega hoje.</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(count($fontesOrfas))
                <div class="rounded border border-gray-300 border-l-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-amber-text)">
                    <p class="font-semibold">Fontes fora do catálogo (somente leitura)</p>
                    <p class="mt-1">Estas fontes fazem parte da pergunta, mas o catálogo não as lista; não é editável aqui. Elas são preservadas ao salvar.</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach($fontesOrfas as $_o)<li>{{ $_o }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <div>
                <span class="text-sm font-semibold text-gray-500">Fontes e padrão</span>
                <span class="text-sm text-gray-500 block">Marque em "Fonte" tudo o que responde a pergunta; em "Padrão", o que vem marcado de início. Só fonte que entrega hoje pode ir no padrão.</span>
                @php($_fontesSel = (array) old('fontes', (array) ($pergunta->fontes ?? [])))
                @php($_padraoSel = (array) old('padrao', (array) ($pergunta->padrao ?? [])))
                @php($_porGrupo = collect($fontesCatalogo)->groupBy('grupo'))
                <div class="mt-2 space-y-3">
                    @foreach($_porGrupo as $_grupo => $_fontes)
                        <div>
                            <p class="text-sm font-semibold text-gray-600 mb-1.5">{{ $_grupo }}</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach($_fontes as $_f)
                                    <div class="flex items-center gap-2 rounded border border-gray-200 px-2.5 py-1.5 text-sm text-gray-800">
                                        <input type="checkbox" name="fontes[]" value="{{ $_f['chave'] }}" @checked(in_array($_f['chave'], $_fontesSel, true)) aria-label="Fonte {{ $_f['nome'] }}"
                                               class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                                        <span class="min-w-0 flex-1 truncate">{{ $_f['nome'] }}</span>
                                        @unless($_f['entrega'])
                                            <span class="text-sm text-gray-500 flex-shrink-0">{{ \App\Services\Advocacia\CatalogoFontesAvulsas::ESTADO_LABEL[$_f['estado']] ?? $_f['estado'] }}</span>
                                        @endunless
                                        <label class="flex items-center gap-1 flex-shrink-0 text-sm text-gray-600 {{ $_f['entrega'] ? 'cursor-pointer' : 'opacity-50' }}">
                                            <input type="checkbox" name="padrao[]" value="{{ $_f['chave'] }}" @checked(in_array($_f['chave'], $_padraoSel, true)) @disabled(! $_f['entrega'])
                                                   class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                                            padrão
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Ordem</span>
                    <input type="number" name="ordem" value="{{ old('ordem', $pergunta->ordem ?? 0) }}" min="0"
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
                <label class="flex items-end gap-2 pb-2">
                    <input type="hidden" name="ativo" value="0">
                    <input type="checkbox" name="ativo" value="1" @checked(old('ativo', $pergunta->ativo ?? true))
                           class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                    <span class="text-sm text-gray-800">Pergunta ativa</span>
                </label>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 pt-4">
                <a href="/app/admin/perguntas" data-link class="text-sm text-gray-500 underline hover:text-gray-800">Cancelar</a>
                <button data-admin-button="primary" type="submit" class="inline-flex items-center justify-center text-sm transition">Salvar pergunta</button>
            </div>
        </form>

        @unless($_novo)
            <form method="POST" action="/app/admin/perguntas/{{ $pergunta->id }}/excluir" class="mt-4 text-right"
                  onsubmit="return confirm('Excluir a pergunta “{{ e($pergunta->chave) }}”? Se existir uma derivada com a mesma chave, ela volta a valer.');">
                @csrf
                <button data-admin-button="danger" type="submit" class="text-sm underline">Excluir pergunta</button>
            </form>
        @endunless
    </div>
</div>
