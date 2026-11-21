{{-- Admin — criação/edição de kit da consulta por fontes ($kit null = novo) --}}
@php($_novo = $kit === null)
<div class="min-h-screen bg-gray-100">
    <div class="admin-page max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $_novo ? 'Novo kit' : 'Editar kit — '.$kit->nome }}</h1>
<x-admin.ajuda>
O kit preenche a seleção na tela de Consulta por Fontes; o desconto só vale quando a seleção final bate exatamente com as fontes marcadas aqui.
</x-admin.ajuda>
        </div>

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ $_novo ? '/app/admin/kits' : '/app/admin/kits/'.$kit->id }}" class="bg-white rounded border border-gray-300 p-4 sm:p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Nome</span>
                    <input type="text" name="nome" value="{{ old('nome', $kit->nome ?? '') }}" required maxlength="120"
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Desconto (%)</span>
                    <input type="number" name="desconto_percentual" value="{{ old('desconto_percentual', $kit->desconto_percentual ?? 0) }}" min="0" max="100" step="0.01" required
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Preço fixo (R$) — opcional</span>
                <input type="number" name="preco_fixo" value="{{ old('preco_fixo', isset($kit->preco_fixo) ? $kit->preco_fixo : '') }}" min="0" max="999999.99" step="0.01" placeholder="deixe vazio para usar o desconto"
                       class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <span class="text-sm text-gray-500 mt-1 block">Se preenchido, o kit cobra este valor por alvo (rateado entre as fontes) e o desconto (%) é ignorado.</span>
            </label>

            <div>
                <span class="text-sm font-semibold text-gray-500">Quem vê e paga por este kit</span>
                @php($_publico = old('publico', $kit->publico ?? 'todos'))
                <div class="mt-2 flex flex-col gap-1.5">
                    <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                        <input type="radio" name="publico" value="todos" @checked($_publico === 'todos') class="h-4 w-4 border-gray-300 text-gray-800 focus:ring-gray-500" onchange="document.getElementById('kit-usuarios').classList.add('hidden')">
                        <span>Todos os usuários</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                        <input type="radio" name="publico" value="selecionados" @checked($_publico === 'selecionados') class="h-4 w-4 border-gray-300 text-gray-800 focus:ring-gray-500" onchange="document.getElementById('kit-usuarios').classList.remove('hidden')">
                        <span>Somente usuários selecionados</span>
                    </label>
                </div>
                @php($_usuariosSel = array_map('intval', (array) old('usuarios', $usuariosSelecionados ?? [])))
                <div id="kit-usuarios" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-1.5 {{ $_publico === 'selecionados' ? '' : 'hidden' }}">
                    @foreach($usuarios as $u)
                        <label class="flex items-center gap-2 rounded border border-gray-200 px-2.5 py-1.5 text-sm text-gray-800 cursor-pointer hover:bg-gray-50">
                            <input type="checkbox" name="usuarios[]" value="{{ $u->id }}" @checked(in_array((int) $u->id, $_usuariosSel, true))
                                   class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                            <span class="min-w-0 flex-1 truncate">{{ $u->name }}<span class="text-sm text-gray-500"> · {{ $u->email }}</span></span>
                        </label>
                    @endforeach
                </div>
            </div>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Descrição (opcional)</span>
                <input type="text" name="descricao" value="{{ old('descricao', $kit->descricao ?? '') }}" maxlength="255"
                       class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </label>

            @php($_pautaSel = (int) old('pauta_id', $kit->pauta_id ?? 0))
            @php($_pautaTipo = collect($pautas)->firstWhere('id', $_pautaSel)?->tipo_pessoa)
            <div>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Pauta de origem — opcional</span>
                    {{-- Inline, e não em <script>: o SPA troca o #app por innerHTML, e script
                         inserido assim não executa — por isso toda a tela usa onchange. A troca é
                         por style.display, não pela classe `hidden`, que perde para o display da
                         utilitária (mesma armadilha corrigida na tela de perguntas). --}}
                    <select name="pauta_id" id="kit-pauta" class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2"
                            onchange="var _t=this.value!=='';var _s=this.options[this.selectedIndex].dataset.tipo;document.getElementById('kit-grade').disabled=_t;document.getElementById('kit-grade-aviso').style.display=_t?'block':'none';document.getElementById('kit-pauta-tipo').style.display=(_t&&!_s)?'block':'none';">
                        <option value="" data-tipo="">Nenhuma (fontes escolhidas à mão)</option>
                        @foreach($pautas as $_p)
                            <option value="{{ $_p->id }}" data-tipo="{{ $_p->tipo_pessoa }}" @selected($_pautaSel === $_p->id)>{{ $_p->rotulo }}{{ $_p->ativo ? '' : ' — inativa' }}</option>
                        @endforeach
                    </select>
                </label>
                <span class="text-sm text-gray-500 mt-1 block">Com pauta, as fontes são congeladas na hora de salvar (só as que entregam) e o preço do kit não muda sozinho. O comando pauta:drift avisa quando a pauta andou.
                    @if($kit?->fontes_em) Congelado em {{ $kit->fontes_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}. @endif</span>
                {{-- Pauta que serve aos dois alvos: o kit congela o conjunto de UM tipo, senão a
                     seleção nunca bate por igualdade exata e o desconto anunciado nunca é cobrado. --}}
                <label id="kit-pauta-tipo" class="mt-2" style="display: {{ $_pautaSel > 0 && ! $_pautaTipo ? 'block' : 'none' }}">
                    <span class="text-sm font-semibold text-gray-500">Tipo de alvo deste kit</span>
                    <select name="pauta_tipo_pessoa" class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                        <option value="">Escolha PF ou PJ</option>
                        <option value="PF" @selected(old('pauta_tipo_pessoa') === 'PF')>Pessoa física (CPF)</option>
                        <option value="PJ" @selected(old('pauta_tipo_pessoa') === 'PJ')>Pessoa jurídica (CNPJ)</option>
                    </select>
                    <span class="text-sm text-gray-500 mt-1 block">A pauta serve aos dois alvos; o kit, a um só — um kit por tipo de alvo.</span>
                </label>
                @if($kit?->pauta_id)
                    <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="recongelar" value="1"> Recongelar as fontes a partir da pauta de hoje
                    </label>
                @endif
            </div>

            <div data-grade-fontes>
                <span class="text-sm font-semibold text-gray-500">Fontes do kit</span>
                {{-- Silêncio é o defeito: com pauta, o `save` IGNORA `fontes[]` do formulário, e
                     cada clique na grade sumia sem aviso nenhum. --}}
                <p id="kit-grade-aviso" class="mt-1 bg-white rounded border border-gray-300 border-l-4 p-3 text-sm text-gray-700"
                   style="border-left-color: var(--ui-tint-amber-text); display: {{ $_pautaSel > 0 ? 'block' : 'none' }}">
                    Com pauta de origem, as fontes vêm da pauta e a grade abaixo é ignorada ao salvar. Para escolher à mão, deixe a pauta em “Nenhuma”.
                </p>
                <fieldset id="kit-grade" @disabled($_pautaSel > 0) class="mt-2 space-y-3 border-0 p-0">
                    @php($_fontesKit = old('fontes', (array) ($kit->fontes ?? [])))
                    @foreach($gruposFontes as $grupo)
                        <div>
                            <p class="text-sm font-semibold text-gray-600 mb-1.5">{{ $grupo['label'] }}</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach($grupo['fontes'] as $fonte)
                                    <label class="flex items-center gap-2 rounded border border-gray-200 px-2.5 py-1.5 text-sm text-gray-800 cursor-pointer hover:bg-gray-50">
                                        <input type="checkbox" name="fontes[]" value="{{ $fonte['chave'] }}" @checked(in_array($fonte['chave'], $_fontesKit, true))
                                               class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                                        <span class="min-w-0 flex-1 truncate">{{ $fonte['nome'] }}</span>
                                        <span class="text-sm text-gray-500 flex-shrink-0">{{ \App\Support\Dinheiro::brl($fonte['preco']) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </fieldset>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Ordem</span>
                    <input type="number" name="ordem" value="{{ old('ordem', $kit->ordem ?? 0) }}" min="0" required
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
                <label class="flex items-end gap-2 pb-2">
                    <input type="hidden" name="ativo" value="0">
                    <input type="checkbox" name="ativo" value="1" @checked(old('ativo', $kit->ativo ?? true))
                           class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                    <span class="text-sm text-gray-800">Kit ativo (visível na tela de consulta)</span>
                </label>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 pt-4">
                <a href="/app/admin/kits" data-link class="text-sm text-gray-500 underline hover:text-gray-800">Cancelar</a>
                <button data-admin-button="primary" type="submit" class="inline-flex items-center justify-center text-sm transition">Salvar kit</button>
            </div>
        </form>

        @unless($_novo)
            <form method="POST" action="/app/admin/kits/{{ $kit->id }}/excluir" class="mt-4 text-right"
                  onsubmit="return confirm('Excluir o kit “{{ $kit->nome }}”? A tela de consulta deixa de exibi-lo na hora.');">
                @csrf
                <button data-admin-button="danger" type="submit" class="text-sm underline" >Excluir kit</button>
            </form>
        @endunless
    </div>
</div>
