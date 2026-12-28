{{--
    Gaveta larga da pergunta (`?pergunta=novo`, `?pergunta={id}` ou `?pergunta=novo&corrigir={chave}`):
    os mesmos campos de /app/admin/perguntas/novo e /{id}/editar, postando nas mesmas rotas. Com
    `_gaveta=editar-pergunta` o controller volta para a lista de perguntas em Ofertas.
    Recebe o retorno de AdminPerguntasController::dadosEditor().
--}}
@php
    $g = 'editar-pergunta';
    $novo = ! ($pergunta?->exists);
    $eixo = $velho($g, 'eixo', $pergunta->eixo ?? '');
    $tipoPessoa = $velho($g, 'tipo_pessoa', $pergunta->tipo_pessoa ?? '');
    $uf = $velho($g, 'uf', $pergunta->uf ?? '');
    $fontesSel = (array) $velho($g, 'fontes', (array) ($pergunta->fontes ?? []));
    $padraoSel = (array) $velho($g, 'padrao', (array) ($pergunta->padrao ?? []));
    $porGrupo = collect($fontesCatalogo)->groupBy('grupo');
@endphp
@component('admin.partials.gaveta', ['id' => $g, 'parametros' => ['pergunta', 'corrigir'], 'titulo' => $novo ? 'Nova pergunta' : $pergunta->rotulo, 'icone' => 'balao', 'larga' => true])
    @include('admin.ofertas.erros', ['gaveta' => $g])
    @if ($novo && ($pergunta?->chave ?? '') !== '' && in_array($pergunta->chave, $chavesDerivadas, true))
        <p class="adm-aviso at">Esta pergunta é derivada do catálogo. Salvar com a chave {{ $pergunta->chave }} sobrescreve a derivada com a linha do banco. Revise o eixo antes de salvar.</p>
    @endif
    <form class="adm-form" id="form-pergunta" method="POST" action="{{ $novo ? route('app.admin.perguntas.store') : route('app.admin.perguntas.update', $pergunta->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="{{ $g }}">

        <div class="adm-dois">
            <label>Chave
                <input type="text" name="chave" list="chaves-derivadas" value="{{ $velho($g, 'chave', $pergunta->chave ?? '') }}" required maxlength="80" pattern="[a-z0-9_]+" @readonly(! $novo)>
                <datalist id="chaves-derivadas">
                    @foreach ($chavesDerivadas as $c)<option value="{{ $c }}">@endforeach
                </datalist>
                <span class="adm-ajuda">Minúsculas, números e sublinhado. Chave igual à de uma derivada do catálogo sobrescreve a derivada; igual à de outra pergunta do banco é recusada.</span>
            </label>
            <label>Eixo
                <select name="eixo" required>
                    <option value="" @selected($eixo === '')>Escolha o eixo</option>
                    @foreach ($eixos as $e)
                        <option value="{{ $e }}" @selected($eixo === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label>Rótulo
            <input type="text" name="rotulo" value="{{ $velho($g, 'rotulo', $pergunta->rotulo ?? '') }}" required maxlength="120">
        </label>
        <label>Texto da pergunta
            <input type="text" name="texto" value="{{ $velho($g, 'texto', $pergunta->texto ?? '') }}" required maxlength="255">
        </label>
        <div class="adm-dois">
            <label>Cobertura
                <select name="cobertura" required>
                    @foreach ($coberturas as $cob)
                        <option value="{{ $cob }}" @selected($velho($g, 'cobertura', $pergunta->cobertura ?? 'nacional') === $cob)>{{ $cob }}</option>
                    @endforeach
                </select>
            </label>
            <label>Tipo de pessoa
                <select name="tipo_pessoa">
                    <option value="" @selected($tipoPessoa === '')>Todas</option>
                    <option value="PF" @selected($tipoPessoa === 'PF')>PF</option>
                    <option value="PJ" @selected($tipoPessoa === 'PJ')>PJ</option>
                </select>
            </label>
            <label>UF
                <select name="uf">
                    <option value="" @selected($uf === '')>Nacional</option>
                    @foreach (\App\Support\Uf::TODAS as $sigla)
                        <option value="{{ $sigla }}" @selected($uf === $sigla)>{{ $sigla }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label>Resposta quando não entregamos
            <textarea name="resposta" rows="3" maxlength="2000">{{ $velho($g, 'resposta', $pergunta->resposta ?? '') }}</textarea>
            <span class="adm-ajuda">Texto falado ao cliente pela Clara. Sem emoji.</span>
        </label>

        @if (count($padraoCaiu))
            <div class="adm-aviso at">
                <p>Fonte que saiu do padrão</p>
                <ul>
                    @foreach ($padraoCaiu as $c)
                        <li>{{ $c['nome'] }} ({{ $c['chave'] }}) saiu do padrão: {{ $c['motivo'] }}. O padrão só aceita fonte que entrega hoje.</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (count($fontesOrfas))
            <div class="adm-aviso at">
                <p>Fontes fora do catálogo, somente leitura. Fazem parte da pergunta e são preservadas ao salvar.</p>
                <ul>
                    @foreach ($fontesOrfas as $o)<li>{{ $o }}</li>@endforeach
                </ul>
            </div>
        @endif

        <fieldset>
            <legend>Fontes e padrão</legend>
            <span class="adm-ajuda">Marque a fonte de tudo o que responde a pergunta e o padrão no que vem marcado de início. Só fonte que entrega hoje entra no padrão.</span>
            <div class="adm-caixas colunas">
                @foreach ($porGrupo as $grupo => $fontes)
                    <p class="adm-grupo">{{ $grupo }}</p>
                    @foreach ($fontes as $f)
                        <div class="adm-caixa">
                            <input type="checkbox" name="fontes[]" value="{{ $f['chave'] }}" @checked(in_array($f['chave'], $fontesSel, true)) aria-label="Fonte {{ $f['nome'] }}">
                            <span>
                                {{ $f['nome'] }}
                                @unless ($f['entrega'])
                                    <span class="adm-ajuda">{{ \App\Services\Advocacia\CatalogoFontesAvulsas::ESTADO_LABEL[$f['estado']] ?? $f['estado'] }}</span>
                                @endunless
                                <label class="adm-ajuda">
                                    <input type="checkbox" name="padrao[]" value="{{ $f['chave'] }}" @checked(in_array($f['chave'], $padraoSel, true)) @disabled(! $f['entrega'])>
                                    padrão
                                </label>
                            </span>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </fieldset>

        <div class="adm-dois">
            <label>Ordem
                <input type="number" name="ordem" value="{{ $velho($g, 'ordem', $pergunta->ordem ?? 0) }}" min="0">
            </label>
            <div>
                <input type="hidden" name="ativo" value="0">
                <label class="adm-caixa">
                    <input type="checkbox" name="ativo" value="1" @checked((bool) $velho($g, 'ativo', $pergunta->ativo ?? true))>
                    <span>Pergunta ativa</span>
                </label>
            </div>
        </div>
    </form>

    @unless ($novo)
        <div class="adm-zona-perigo">
            <form method="POST" action="{{ route('app.admin.perguntas.destroy', $pergunta->id) }}" data-confirmar="Excluir a pergunta {{ $pergunta->chave }}? Se existir uma derivada com a mesma chave, ela volta a valer.">
                @csrf
                <input type="hidden" name="_gaveta" value="{{ $g }}">
                <button type="submit" class="odBotao perigo">Excluir pergunta</button>
            </form>
        </div>
    @endunless
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.ofertas', ['gaveta' => 'perguntas']) }}">Cancelar</a>
        <button type="submit" class="odBotao principal" form="form-pergunta">Salvar pergunta</button>
    @endslot
@endcomponent
