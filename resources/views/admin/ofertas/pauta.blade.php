{{--
    Gaveta larga da pauta (`?pauta=nova` ou `?pauta={id}`): os mesmos campos de
    /app/admin/perguntas/pautas/nova e /pautas/{id}/editar, postando nas mesmas rotas. Com
    `_gaveta=editar-pauta` o controller volta para a lista de perguntas em Ofertas.
    Recebe o retorno de AdminPerguntasController::dadosEditorPauta().
--}}
@php
    $g = 'editar-pauta';
    $novo = $pauta === null;
    $tipoPessoa = $velho($g, 'tipo_pessoa', $pauta->tipo_pessoa ?? '');
    $linhas = array_values((array) $velho($g, 'perguntas', $perguntasPauta));
    $linhas = array_pad($linhas, count($linhas) + 3, '');
@endphp
@component('admin.partials.gaveta', ['id' => $g, 'parametros' => ['pauta'], 'titulo' => $novo ? 'Nova Pauta' : $pauta->rotulo, 'icone' => 'balao', 'larga' => true])
    @include('admin.ofertas.erros', ['gaveta' => $g])
    <p class="adm-nota">Pauta é uma lista ordenada de chaves de pergunta, nunca de fonte. O token {uf} faz a pergunta mudar com o estado do processo, como em processos_{uf} e certidoes_{uf}_civel. Qualquer outra chave precisa existir no universo de perguntas.</p>
    <form class="adm-form" id="form-pauta" method="POST" action="{{ $novo ? route('app.admin.perguntas.pautas.store') : route('app.admin.perguntas.pautas.update', $pauta->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="{{ $g }}">

        <div class="adm-dois">
            <label>Chave
                <input type="text" name="chave" value="{{ $velho($g, 'chave', $pauta->chave ?? '') }}" required maxlength="60" pattern="[a-z0-9_]+">
            </label>
            <label>Rótulo
                <input type="text" name="rotulo" value="{{ $velho($g, 'rotulo', $pauta->rotulo ?? '') }}" required maxlength="120">
            </label>
        </div>
        <label>Texto (Opcional)
            <input type="text" name="texto" value="{{ $velho($g, 'texto', $pauta->texto ?? '') }}" maxlength="255">
        </label>
        <label>Tipo de Pessoa
            <select name="tipo_pessoa">
                <option value="" @selected($tipoPessoa === '')>Todas</option>
                <option value="PF" @selected($tipoPessoa === 'PF')>PF</option>
                <option value="PJ" @selected($tipoPessoa === 'PJ')>PJ</option>
            </select>
        </label>

        <fieldset>
            <legend>Perguntas, na Ordem</legend>
            <datalist id="chaves-universo">
                <option value="processos_{uf}">
                <option value="certidoes_{uf}_civel">
                @foreach ($chavesUniverso as $c)<option value="{{ $c }}">@endforeach
            </datalist>
            <div id="pauta-linhas" class="adm-linhas">
                @foreach ($linhas as $i => $chave)
                    <input type="text" name="perguntas[]" list="chaves-universo" value="{{ $chave }}" maxlength="80" aria-label="Pergunta {{ $i + 1 }}">
                @endforeach
            </div>
            <div class="adm-acoes">
                <button type="button" class="odBotao" onclick="var l=document.getElementById('pauta-linhas');l.appendChild(l.lastElementChild.cloneNode()).value=''">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Adicionar Linha</button>
            </div>
            <span class="adm-ajuda">Linhas em branco são ignoradas.</span>
        </fieldset>

        <div class="adm-dois">
            <label>Ordem
                <input type="number" name="ordem" value="{{ $velho($g, 'ordem', $pauta->ordem ?? 0) }}" min="0">
            </label>
            <div>
                <input type="hidden" name="ativo" value="0">
                <label class="adm-caixa">
                    <input type="checkbox" name="ativo" value="1" @checked((bool) $velho($g, 'ativo', $pauta->ativo ?? true))>
                    <span>Pauta Ativa</span>
                </label>
            </div>
        </div>
    </form>

    @unless ($novo)
        <div class="adm-zona-perigo">
            <form method="POST" action="{{ route('app.admin.perguntas.pautas.destroy', $pauta->id) }}" data-confirmar="Excluir a pauta {{ $pauta->rotulo }}?">
                @csrf
                <input type="hidden" name="_gaveta" value="{{ $g }}">
                <button type="submit" class="odBotao perigo">Excluir Pauta</button>
            </form>
        </div>
    @endunless
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.ofertas', ['gaveta' => 'perguntas']) }}">Cancelar</a>
        <button type="submit" class="odBotao principal" form="form-pauta">Salvar Pauta</button>
    @endslot
@endcomponent
