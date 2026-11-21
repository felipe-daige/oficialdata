{{-- Admin — criação/edição de pauta por intenção ($pauta null = nova) --}}
@php($_novo = $pauta === null)
<div class="min-h-screen bg-gray-100">
    <div class="admin-page max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $_novo ? 'Nova pauta' : 'Editar pauta — '.$pauta->rotulo }}</h1>
<x-admin.ajuda>
Pauta é uma lista ordenada de CHAVES DE PERGUNTA, nunca de fonte. Use o token {uf} para a pergunta mudar com o estado do processo (ex.: processos_{uf}, certidoes_{uf}_civel). Qualquer outra chave precisa existir no universo de perguntas.
</x-admin.ajuda>
        </div>

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                <ul class="space-y-1">
                    @foreach($errors->all() as $_erro)
                        <li>{{ $_erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $_novo ? '/app/admin/perguntas/pautas' : '/app/admin/perguntas/pautas/'.$pauta->id }}" class="bg-white rounded border border-gray-300 p-4 sm:p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Chave</span>
                    <input type="text" name="chave" value="{{ old('chave', $pauta->chave ?? '') }}" required maxlength="60" pattern="[a-z0-9_]+"
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Rótulo</span>
                    <input type="text" name="rotulo" value="{{ old('rotulo', $pauta->rotulo ?? '') }}" required maxlength="120"
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-semibold text-gray-500">Texto (opcional)</span>
                <input type="text" name="texto" value="{{ old('texto', $pauta->texto ?? '') }}" maxlength="255"
                       class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </label>

            <label class="block sm:w-1/3">
                <span class="text-sm font-semibold text-gray-500">Tipo de pessoa</span>
                @php($_tp = old('tipo_pessoa', $pauta->tipo_pessoa ?? ''))
                <select name="tipo_pessoa" class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2">
                    <option value="" @selected($_tp === '')>Todas</option>
                    <option value="PF" @selected($_tp === 'PF')>PF</option>
                    <option value="PJ" @selected($_tp === 'PJ')>PJ</option>
                </select>
            </label>

            <div>
                <span class="text-sm font-semibold text-gray-500">Perguntas, na ordem</span>
                @php($_linhas = array_values((array) old('perguntas', $perguntasPauta)))
                @php($_linhas = array_pad($_linhas, count($_linhas) + 3, ''))
                <datalist id="chaves-universo">
                    <option value="processos_{uf}">
                    <option value="certidoes_{uf}_civel">
                    @foreach($chavesUniverso as $_c)<option value="{{ $_c }}">@endforeach
                </datalist>
                <div id="pauta-linhas" class="mt-2 space-y-1.5">
                    @foreach($_linhas as $_i => $_chave)
                        <input type="text" name="perguntas[]" list="chaves-universo" value="{{ $_chave }}" maxlength="80" aria-label="Pergunta {{ $_i + 1 }}"
                               class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    @endforeach
                </div>
                <button type="button" class="mt-2 text-sm text-gray-600 underline hover:text-gray-900"
                        onclick="var l=document.getElementById('pauta-linhas');l.appendChild(l.lastElementChild.cloneNode()).value=''">Adicionar linha</button>
                <span class="text-sm text-gray-500 mt-1 block">Linhas em branco são ignoradas.</span>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-sm font-semibold text-gray-500">Ordem</span>
                    <input type="number" name="ordem" value="{{ old('ordem', $pauta->ordem ?? 0) }}" min="0"
                           class="mt-1 w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                </label>
                <label class="flex items-end gap-2 pb-2">
                    <input type="hidden" name="ativo" value="0">
                    <input type="checkbox" name="ativo" value="1" @checked(old('ativo', $pauta->ativo ?? true))
                           class="h-4 w-4 rounded border-gray-300 text-gray-800 focus:ring-gray-500">
                    <span class="text-sm text-gray-800">Pauta ativa</span>
                </label>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 pt-4">
                <a href="/app/admin/perguntas" data-link class="text-sm text-gray-500 underline hover:text-gray-800">Cancelar</a>
                <button data-admin-button="primary" type="submit" class="inline-flex items-center justify-center text-sm transition">Salvar pauta</button>
            </div>
        </form>

        @unless($_novo)
            <form method="POST" action="/app/admin/perguntas/pautas/{{ $pauta->id }}/excluir" class="mt-4 text-right"
                  onsubmit="return confirm('Excluir a pauta “{{ e($pauta->rotulo) }}”?');">
                @csrf
                <button data-admin-button="danger" type="submit" class="text-sm underline">Excluir pauta</button>
            </form>
        @endunless
    </div>
</div>
