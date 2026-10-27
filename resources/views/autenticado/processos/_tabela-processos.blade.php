@once
    <link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
@endonce
@php
    /**
     * Lista do acervo em TABELA: uma linha por processo (2026-10-25).
     *
     * O cartão (`_linha-processo`) media ~440 px e cabia dois por tela; os 41 de uma pasta davam
     * 12 mil px de rolagem, com "Sem cliente vinculado" e "Monitorado" repetidos em todos. Aqui a
     * linha diz o que muda a decisão — que processo, entre quem, onde, o que aconteceu e quando — e
     * a única cor é a etiqueta do tipo da movimentação. O resto (foro e vara por extenso, valor,
     * distribuição, teor completo) continua na tela do processo.
     *
     * Só a lista plana do acervo usa este partial; painel, busca e o grupo por cliente seguem com
     * o cartão. Os `data-*` de seleção, cópia, vínculo e monitorar são os mesmos do cartão, então
     * a barra de lote e o `processos.js` funcionam sem mudança.
     *
     * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md#lista-em-tabela--25102026
     */
    $prazos = $prazos ?? collect();
    $verificadoRef = $verificadoRef ?? null;
    $polos = app(\App\Services\Monitoramento\PolosProcesso::class);
    // Atalhos CANÔNICOS da linha (27/10/2026), iguais em toda tela que usa esta tabela: Pasta
    // (sempre; diz em quais pastas o processo já está) e Cliente (quando não tem cliente), ambos
    // visíveis — o "Vincular" de hover sumia no celular. O seletor de pasta vem de
    // `<x-processos.seletor-pasta>`, que a tela inclui. `selecaoTodos`: listas do acervo, onde a
    // seleção serve também para pôr na pasta e inclui monitorados.
    $selecaoTodos = $selecaoTodos ?? false;
    $comPasta = $comPasta ?? true;
    $temNaoMonitorado = collect($processos)->contains(fn ($p) => ! $p->monitorado);
    $temSemCliente = collect($processos)->contains(fn ($p) => ! $p->cliente_id && ! $p->participante_id);
    $comSelecao = $selecaoTodos ? collect($processos)->isNotEmpty() : $temNaoMonitorado;
    // Coluna de ações do tamanho do que ela carrega: o botão de monitorar traz o preço. Em tabela
    // estreita os atalhos ficam só com ícone (`--acervo-col-acoes-compacta`).
    // Busca: relatório em PDF por linha (ícone), como o cartão oferecia.
    $mostrarRelatorioBusca = $mostrarRelatorioBusca ?? false;
    $baseAcoes = ($temNaoMonitorado ? 196 : 40) + ($mostrarRelatorioBusca ? 40 : 0);
    $colunaAcoes = $baseAcoes + ($comPasta ? 100 : 0) + ($temSemCliente ? 108 : 0).'px';
    $colunaAcoesCompacta = $baseAcoes + ($comPasta ? 44 : 0) + ($temSemCliente ? 44 : 0).'px';
    // "Novo" = entrou no acervo por esta busca (`primeira_vez_em` depois que o lote abriu).
    $novosDesde = $novosDesde ?? null;
    // Área só com o filtro de área ativo: o filtro fica conferível na linha sem virar coluna morta.
    $mostrarArea = trim((string) ($area ?? '')) !== '';
    $janelaPrazo = now()->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS)->startOfDay();
    // Dentro do grupo de um cliente (acervo por cliente): "Partes" vira "Contra", a outra parte e
    // o papel do cliente; a linha "Pasta" sairia igual em todas e some. Com 1º e 2º grau no mesmo
    // cliente, cada instância ganha um subtítulo, como no cartão.
    $dentroDeGrupo = $dentroDeGrupo ?? false;
    // A parte do recorte (grupo do cliente ou parte buscada): "Partes" vira "Contra".
    $parteDoGrupo = trim((string) ($parteDoGrupo ?? ''));
    $modoParte = $dentroDeGrupo || $parteDoGrupo !== '';
    $blocos = $dentroDeGrupo && collect($processos)->pluck('grau')->filter()->unique()->count() > 1
        ? collect($processos)->groupBy(fn ($p) => (int) ($p->grau ?: 0))->sortKeys()
        : collect([0 => collect($processos)]);
@endphp

<div class="acervo-tabela {{ $comSelecao ? '' : 'acervo-tabela--sem-selecao' }}" style="--acervo-col-acoes: {{ $colunaAcoes }}; --acervo-col-acoes-compacta: {{ $colunaAcoesCompacta }}" role="table" aria-label="Processos do acervo">
    <div class="acervo-tabela__cabecalho" role="row">
        @if($comSelecao)<span role="columnheader"><span class="acervo-sr">Seleção</span></span>@endif
        <span role="columnheader">Processo</span>
        <span role="columnheader">{{ $parteDoGrupo !== '' ? 'Contra' : 'Partes' }}</span>
        <span role="columnheader">Tribunal</span>
        <span role="columnheader">Última movimentação</span>
        <span role="columnheader"><span class="acervo-sr">Ações</span></span>
    </div>

    @foreach($blocos as $grauDoBloco => $doGrau)
    @if($grauDoBloco > 0 && $blocos->count() > 1)
        <div class="acervo-tabela__bloco" role="row"><span role="cell">{{ $grauDoBloco }}º grau <span>{{ count($doGrau) }} {{ count($doGrau) === 1 ? 'processo' : 'processos' }}</span></span></div>
    @endif
    @foreach($doGrau as $p)
        @php
            $ultima = $ultimas[$p->id] ?? null;
            $prazo = $prazos[$p->id] ?? null;
            $travadas = $p->monitorado ? 0 : (int) ($p->travadas_count ?? 0);
            $numero = $p->numero_formatado ?: $p->numero_cnj;
            $classe = \App\Support\Monitoramento\TextoProcessual::classe($p->classe) ?: 'Classe não informada';
            $assunto = \App\Support\Monitoramento\TextoProcessual::assunto($p->assunto);
            $autora = $polos->autora($p);
            $re = $polos->re($p);
            $nomeParte = $p->nomeDaParte();
            $cadastro = $p->cliente ?? $p->participante;
            $nomeCadastro = $p->cliente ? $p->cliente->nomeExibicao() : ($p->participante?->razao_social ?: $p->participante?->documento);
            $comarca = \App\Support\Monitoramento\TextoProcessual::comarca($p->foro);
            $tipo = $ultima ? \App\Support\Monitoramento\TipoMovimentacao::de($ultima->texto) : null;
            $dias = $ultima ? \App\Support\Monitoramento\RecenciaMovimentacao::dias($ultima->data) : null;
            $prazoRel = ($prazo !== null && $travadas === 0 && $prazo->copy()->startOfDay()->greaterThanOrEqualTo($janelaPrazo))
                ? \App\Support\PrazoRelativo::de($prazo) : null;
            $verificadoDiverge = $verificadoRef !== null
                && $p->ultima_verificacao_em?->toDateString() !== $verificadoRef->toDateString();
        @endphp
        <article class="acervo-linha" role="row" aria-label="Processo {{ $numero }}">
            @if($comSelecao)
                <div class="acervo-linha__sel" role="cell">
                    @if(! $p->monitorado || $selecaoTodos)
                        <input type="checkbox" class="cursor-pointer"
                               data-selecionar-processo="{{ $p->numero_cnj }}"
                               data-processo-id="{{ $p->id }}"
                               data-monitorado="{{ $p->monitorado ? '1' : '' }}"
                               data-parte-tipo="{{ $p->participante_id ? 'participante' : ($p->cliente_id ? 'cliente' : '') }}"
                               data-parte-id="{{ $p->participante_id ?: ($p->cliente_id ?: '') }}"
                               data-travadas="{{ $travadas }}"
                               aria-label="Selecionar {{ $numero }}">
                    @endif
                </div>
            @endif

            <div class="acervo-linha__proc" role="cell">
                <a href="{{ route('app.processos.show', $p->id) }}" data-link data-no-active class="acervo-linha__classe"
                   title="{{ trim(($p->classe ?: '').($p->assunto ? ' · '.$p->assunto : '')) }}">
                    @if($novosDesde && $p->primeira_vez_em?->gte($novosDesde))<span class="acervo-novo" title="Entrou no acervo por esta busca">Novo</span> @endif{{ $classe }}@if($assunto !== '' && mb_strtolower($assunto) !== mb_strtolower($classe))<span class="acervo-linha__assunto"> · {{ $assunto }}</span>@endif
                </a>
                <div class="acervo-linha__cnj">
                    <span class="acervo-mono">{{ $numero }}</span>
                    <button type="button" class="acervo-copiar" data-copiar-cnj="{{ $numero }}" title="Copiar número">
                        <svg class="acervo-copiar__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>
                        <svg class="acervo-copiar__ok" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                        <span class="acervo-sr" data-copiar-rotulo aria-live="polite">Copiar</span>
                    </button>
                    @if($p->monitoramento_pausado_motivo === 'saldo')
                        <span class="acervo-selo" style="background-color: #b45309">Pausado — sem saldo</span>
                    @elseif($p->monitoramento_pausado_motivo === 'cobertura')
                        <span class="acervo-selo" style="background-color: #6b7280">Tribunal indisponível</span>
                    @elseif($p->monitoramento_pausado_motivo === 'migrado')
                        <span class="acervo-selo" style="background-color: #6b7280"
                              title="O tribunal migrou este processo para outro sistema, que ainda não acompanhamos. Nada é cobrado enquanto isso.">Pausado — migrou para o {{ (($p->extras['migrado_para'] ?? '') === 'pje') ? 'PJe' : 'eproc' }}</span>
                    @endif
                </div>
            </div>

            @php
                $lado = $parteDoGrupo !== '' ? $polos->ladoDoCliente($p, $parteDoGrupo) : null;
                $autoraTela = \App\Support\Monitoramento\TextoProcessual::nome($autora);
                $reTela = \App\Support\Monitoramento\TextoProcessual::nome($re);
            @endphp
            {{-- No grupo (ou na busca de uma parte) o nome da parte é ela mesma: sem polos, nada a mostrar. --}}
            <div class="acervo-linha__partes {{ ($autora || $re || (! $modoParte && ($nomeParte !== '' || $cadastro))) ? '' : 'acervo-linha__partes--vazio' }}" role="cell">
                @if($lado && $lado['contra'])
                    @php $contraTela = \App\Support\Monitoramento\TextoProcessual::nome($lado['contra']).($lado['outros'] > 0 ? ' e mais '.$lado['outros'] : ''); @endphp
                    <span class="acervo-trunc" title="{{ $contraTela }}"><span class="acervo-sr">Contra </span>{{ $contraTela }}</span>
                    <span class="acervo-trunc acervo-linha__pasta">{{ $lado['frase'] }}</span>
                @elseif($autora || $re)
                    @if($autora)<span class="acervo-trunc" title="{{ $autoraTela }}">{{ $autoraTela }}</span>@endif
                    @if($re)<span class="acervo-trunc" title="{{ $reTela }}">@if($autora)<span class="acervo-versus" aria-label="contra">×</span> @endif{{ $reTela }}</span>@endif
                @elseif($nomeParte !== '' && ! $modoParte)
                    <span class="acervo-trunc" title="{{ $nomeParte }}">{{ $nomeParte }}</span>
                @else
                    <span class="acervo-apagado">Partes não informadas</span>
                @endif
                @if($cadastro && ! $modoParte)
                    <span class="acervo-trunc acervo-linha__pasta" title="{{ $p->cliente ? 'Cliente' : 'Participante' }}: {{ $nomeCadastro }}">{{ $p->cliente ? 'Cliente' : 'Participante' }}: {{ $nomeCadastro ?: 'Cadastro #'.$cadastro->id }}</span>
                @endif
            </div>

            <div class="acervo-linha__trib" role="cell">
                <strong>{{ $p->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal) : '—' }}@if($p->grau)<span> · {{ (int) $p->grau }}º</span>@endif</strong>
                {{-- Sistema do tribunal onde o processo é lido. Some no celular com os demais `span`. --}}
                <x-sistema-processual :codigo="\App\Support\Monitoramento\SistemaProcessual::doProcesso($p)" compacto />
                @if($comarca !== '')<span class="acervo-trunc" title="{{ trim(collect([$p->foro, $p->vara])->filter()->implode(' · ')) }}">{{ $comarca }}</span>@endif
                @if($mostrarArea && $p->area)<span class="acervo-trunc" title="{{ $p->area }}">{{ $p->area }}</span>@endif
            </div>

            <div class="acervo-linha__mov" role="cell">
                <div class="acervo-linha__mov-topo">
                    @if($travadas > 0)
                        <span class="acervo-selo" style="background-color: #b91c1c"
                              title="Este processo movimentou depois que o encontramos. Assine o monitoramento para ver.">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="width:9px;height:9px"><path d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5Zm-3 8V6a3 3 0 1 1 6 0v3H9Z"/></svg>
                            {{ $travadas }} nova{{ $travadas > 1 ? 's' : '' }}
                        </span>
                    @elseif($tipo)
                        <span class="acervo-tag acervo-tag--{{ $tipo['cor'] }}">{{ $tipo['rotulo'] }}</span>
                    @endif
                    @if($ultima && $travadas === 0)
                        <time class="acervo-quando {{ $dias <= \App\Support\Monitoramento\RecenciaMovimentacao::DIAS_DESTAQUE ? 'acervo-quando--destaque' : '' }}"
                              datetime="{{ $ultima->data->toDateString() }}" title="{{ $ultima->data->format('d/m/Y') }}">{{ \App\Support\Monitoramento\RecenciaMovimentacao::relativo($ultima->data) }}<span class="acervo-quando__data"> · {{ $ultima->data->format('d/m/y') }}</span></time>
                    @elseif(! $ultima)
                        <span class="acervo-apagado">Sem movimentação</span>
                    @endif
                    @if($travadas === 0 && ($p->nao_vistas_count ?? 0) > 0)
                        <span class="acervo-selo" style="background-color: #b45309">{{ $p->nao_vistas_count }} nova{{ $p->nao_vistas_count > 1 ? 's' : '' }}</span>
                    @endif
                    @if($travadas === 0 && ($p->alteracoes_novas_count ?? 0) > 0)
                        <span class="acervo-selo" style="background-color: #0f766e">Dados alterados</span>
                    @endif
                    @if($prazoRel)
                        <span class="acervo-selo" style="background-color: {{ $prazoRel['cor'] }}"
                              title="{{ ($prazoRel['em_curso'] ? 'Prazo em curso' : 'Prazo ainda não começou').' · '.$prazo->format('d/m/Y') }}">{{ 'Prazo '.$prazoRel['rotulo'] }}</span>
                    @endif
                    @if($p->possivel_lacuna && $p->lacuna_de && $p->lacuna_ate)
                        <span class="acervo-alerta" title="Pode ter havido movimentação entre {{ $p->lacuna_de->format('d/m/Y') }} e {{ $p->lacuna_ate->format('d/m/Y') }} que não conseguimos listar — esta fonte devolve apenas as 5 últimas.">Pode faltar movimentação</span>
                    @endif
                    @if($verificadoDiverge)
                        <span class="acervo-apagado" title="Ficou de fora da última varredura deste acervo">verificado {{ $p->ultima_verificacao_em?->format('d/m') ?? '—' }}</span>
                    @endif
                </div>
                @if($travadas > 0)
                    <p class="acervo-linha__mov-texto">Movimentou depois que o encontramos. Monitore para ver o que aconteceu.</p>
                @elseif($ultima)
                    <p class="acervo-linha__mov-texto" title="{{ $ultima->texto }}">{{ $ultima->texto }}</p>
                @endif
            </div>

            <div class="acervo-linha__acoes" role="cell">
                @if($comPasta)
                    @php $pastasDoProcesso = $p->relationLoaded('pastas') ? $p->pastas->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : []; @endphp
                    <button type="button" class="acervo-linha__atalho acervo-linha__pasta" data-pasta-adicionar="{{ $p->id }}"
                            data-pastas-do-processo="{{ json_encode($pastasDoProcesso) }}" aria-haspopup="dialog" aria-expanded="false"
                            aria-label="Adicionar {{ $numero }} a uma pasta" title="{{ $pastasDoProcesso ? 'Adicionar a outra pasta' : 'Adicionar a uma pasta' }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/><path d="M12 10v6M9 13h6"/></svg><span>Pasta</span>
                    </button>
                @endif
                @if(! $cadastro)
                    <button type="button" class="acervo-linha__atalho acervo-linha__cliente" data-vincular-parte="{{ $p->id }}"
                            aria-label="Vincular {{ $numero }} a um cliente" title="Vincular a um cliente">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="8" r="4"/><path d="M3 20a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg><span>Cliente</span>
                    </button>
                @endif
                @if(! $p->monitorado)
                    <x-processos.botao-monitorar :numero="$p->numero_cnj" :grau="$p->grau" :curto="true" />
                @endif
                @if($mostrarRelatorioBusca)
                    <a href="{{ route('app.processos.relatorio', ['id' => $p->id]) }}" class="acervo-seta" title="Gerar relatório (PDF)" aria-label="Gerar relatório (PDF) de {{ $numero }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                    </a>
                @endif
                <a href="{{ route('app.processos.show', $p->id) }}" data-link data-no-active class="acervo-seta" aria-label="Abrir processo {{ $numero }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                </a>
            </div>
        </article>
    @endforeach
    @endforeach
</div>
