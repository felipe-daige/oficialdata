{{--
    Gaveta larga do kit (`?kit=novo` ou `?kit={id}`): os mesmos campos de /app/admin/kits/novo e
    /app/admin/kits/{id}/editar, postando nas mesmas rotas. Com `_gaveta=editar-kit` o controller
    volta para a lista de kits em Ofertas. Recebe o retorno de AdminKitsController::dadosEditor().
--}}
@use('App\Support\Dinheiro')
@php
    $g = 'editar-kit';
    $novo = $kit === null;
    $publico = $velho($g, 'publico', $kit->publico ?? 'todos');
    $usuariosSel = array_map('intval', (array) $velho($g, 'usuarios', $usuariosSelecionados ?? []));
    $pautaSel = (int) $velho($g, 'pauta_id', $kit->pauta_id ?? 0);
    $pautaTipo = collect($pautas)->firstWhere('id', $pautaSel)?->tipo_pessoa;
    $fontesKit = (array) $velho($g, 'fontes', (array) ($kit->fontes ?? []));
@endphp
@component('admin.partials.gaveta', ['id' => $g, 'parametros' => ['kit'], 'titulo' => $novo ? 'Novo kit' : $kit->nome, 'icone' => 'lista', 'larga' => true])
    @include('admin.ofertas.erros', ['gaveta' => $g])
    <form class="adm-form" id="form-kit" method="POST" action="{{ $novo ? route('app.admin.kits.store') : route('app.admin.kits.update', $kit->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="{{ $g }}">

        <div class="adm-dois">
            <label>Nome
                <input type="text" name="nome" value="{{ $velho($g, 'nome', $kit->nome ?? '') }}" required maxlength="120">
            </label>
            <label>Desconto, em %
                <input type="number" name="desconto_percentual" value="{{ $velho($g, 'desconto_percentual', $kit->desconto_percentual ?? 0) }}" min="0" max="100" step="0.01" required>
            </label>
        </div>
        <label>Preço fixo, em R$ (opcional)
            <input type="number" name="preco_fixo" value="{{ $velho($g, 'preco_fixo', $kit->preco_fixo ?? '') }}" min="0" max="999999.99" step="0.01" placeholder="Vazio usa o desconto">
            <span class="adm-ajuda">Preenchido, o kit cobra este valor por alvo, rateado entre as fontes, e o desconto é ignorado.</span>
        </label>

        <fieldset>
            <legend>Quem vê e paga por este kit</legend>
            <label class="adm-caixa">
                <input type="radio" name="publico" value="todos" @checked($publico === 'todos') onchange="document.getElementById('kit-usuarios').style.display='none'">
                <span>Todos os usuários</span>
            </label>
            <label class="adm-caixa">
                <input type="radio" name="publico" value="selecionados" @checked($publico === 'selecionados') onchange="document.getElementById('kit-usuarios').style.display=''">
                <span>Somente usuários selecionados</span>
            </label>
            <div id="kit-usuarios" class="adm-caixas colunas" style="{{ $publico === 'selecionados' ? '' : 'display: none' }}">
                @foreach ($usuarios as $u)
                    <label class="adm-caixa">
                        <input type="checkbox" name="usuarios[]" value="{{ $u->id }}" @checked(in_array((int) $u->id, $usuariosSel, true))>
                        <span>{{ $u->name }}<span class="adm-ajuda">{{ $u->email }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <label>Descrição (opcional)
            <input type="text" name="descricao" value="{{ $velho($g, 'descricao', $kit->descricao ?? '') }}" maxlength="255">
        </label>

        <fieldset>
            <legend>Pauta de origem</legend>
            <label>Pauta (opcional)
                <select name="pauta_id" id="kit-pauta"
                        onchange="var t=this.value!=='';var s=this.options[this.selectedIndex].dataset.tipo;document.getElementById('kit-grade').disabled=t;document.getElementById('kit-grade-aviso').style.display=t?'':'none';document.getElementById('kit-pauta-tipo').style.display=(t&&!s)?'':'none';">
                    <option value="" data-tipo="">Nenhuma, fontes escolhidas à mão</option>
                    @foreach ($pautas as $p)
                        <option value="{{ $p->id }}" data-tipo="{{ $p->tipo_pessoa }}" @selected($pautaSel === $p->id)>{{ $p->rotulo }}{{ $p->ativo ? '' : ', inativa' }}</option>
                    @endforeach
                </select>
                <span class="adm-ajuda">
                    Com pauta, as fontes são congeladas ao salvar, só as que entregam, e o preço do kit não muda sozinho. O comando pauta:drift avisa quando a pauta andou.
                    @if ($kit?->fontes_em)
                        Congelado em {{ $kit->fontes_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}.
                    @endif
                </span>
            </label>
            <label id="kit-pauta-tipo" style="{{ $pautaSel > 0 && ! $pautaTipo ? '' : 'display: none' }}">Tipo de alvo deste kit
                <select name="pauta_tipo_pessoa">
                    <option value="">Escolha PF ou PJ</option>
                    <option value="PF" @selected($velho($g, 'pauta_tipo_pessoa') === 'PF')>Pessoa física (CPF)</option>
                    <option value="PJ" @selected($velho($g, 'pauta_tipo_pessoa') === 'PJ')>Pessoa jurídica (CNPJ)</option>
                </select>
                <span class="adm-ajuda">A pauta serve aos dois alvos; o kit serve a um só. Faça um kit por tipo de alvo.</span>
            </label>
            @if ($kit?->pauta_id)
                <label class="adm-caixa">
                    <input type="checkbox" name="recongelar" value="1">
                    <span>Recongelar as fontes a partir da pauta de hoje</span>
                </label>
            @endif
        </fieldset>

        <fieldset>
            <legend>Fontes do kit</legend>
            <p id="kit-grade-aviso" class="adm-aviso at" style="{{ $pautaSel > 0 ? '' : 'display: none' }}">Com pauta de origem, as fontes vêm da pauta e a grade abaixo é ignorada ao salvar. Para escolher à mão, deixe a pauta em Nenhuma.</p>
            {{-- Grade num div: grid direto no fieldset sobrepõe as linhas que quebram no Chromium. --}}
            <fieldset id="kit-grade" class="adm-grade-fontes" @disabled($pautaSel > 0)>
                <div class="adm-caixas colunas">
                @foreach ($gruposFontes as $grupo)
                    <p class="adm-grupo">{{ $grupo['label'] }}</p>
                    @foreach ($grupo['fontes'] as $fonte)
                        <label class="adm-caixa">
                            <input type="checkbox" name="fontes[]" value="{{ $fonte['chave'] }}" @checked(in_array($fonte['chave'], $fontesKit, true))>
                            <span>{{ $fonte['nome'] }}<span class="adm-ajuda">{{ Dinheiro::brl($fonte['preco']) }}</span></span>
                        </label>
                    @endforeach
                @endforeach
                </div>
            </fieldset>
        </fieldset>

        <div class="adm-dois">
            <label>Ordem
                <input type="number" name="ordem" value="{{ $velho($g, 'ordem', $kit->ordem ?? 0) }}" min="0" required>
            </label>
            <div>
                <input type="hidden" name="ativo" value="0">
                <label class="adm-caixa">
                    <input type="checkbox" name="ativo" value="1" @checked((bool) $velho($g, 'ativo', $kit->ativo ?? true))>
                    <span>Kit ativo<span class="adm-ajuda">Visível na tela de consulta.</span></span>
                </label>
            </div>
        </div>
    </form>

    @unless ($novo)
        <div class="adm-zona-perigo">
            <form method="POST" action="{{ route('app.admin.kits.destroy', $kit->id) }}" data-confirmar="Excluir o kit {{ $kit->nome }}? A tela de consulta deixa de exibi-lo na hora.">
                @csrf
                <input type="hidden" name="_gaveta" value="{{ $g }}">
                <button type="submit" class="odBotao perigo">Excluir kit</button>
            </form>
        </div>
    @endunless
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.ofertas', ['gaveta' => 'kits']) }}">Cancelar</a>
        <button type="submit" class="odBotao principal" form="form-kit">Salvar kit</button>
    @endslot
@endcomponent
