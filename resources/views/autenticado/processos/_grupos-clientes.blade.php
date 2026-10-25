@once
    <link rel="stylesheet" href="{{ asset('css/processos-acervo.css') }}?v={{ filemtime(public_path('css/processos-acervo.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
@endonce
@php
    /**
     * Carteira em tabela (2026-10-25): sem cliente aberto, uma linha por cliente com o que mudou
     * por último; com cliente aberto, a lista lateral fica curta (nome, processos, quando mexeu).
     * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md#por-cliente-em-tabela--25102026
     */
    $quandoGrupo = function (array $g): array {
        if (empty($g['ultima_data'])) {
            return ['texto' => 'sem movimentação', 'parado' => true, 'recente' => false];
        }
        $data = \Carbon\CarbonImmutable::parse($g['ultima_data']);
        $dias = \App\Support\Monitoramento\RecenciaMovimentacao::dias($data);
        $relativo = \App\Support\Monitoramento\RecenciaMovimentacao::relativo($data);

        return [
            'texto' => $dias > \App\Support\Monitoramento\RecenciaMovimentacao::DIAS_PARADO ? 'parado '.$relativo : 'mexeu '.$relativo,
            'relativo' => $relativo,
            'parado' => $dias > \App\Support\Monitoramento\RecenciaMovimentacao::DIAS_PARADO,
            'recente' => $dias <= \App\Support\Monitoramento\RecenciaMovimentacao::DIAS_DESTAQUE,
        ];
    };
    $tribunaisTexto = function (array $g): string {
        $t = $g['tribunais'] ?? [];

        return count($t) > 3 ? implode(', ', array_slice($t, 0, 3)).' e mais '.(count($t) - 3) : implode(', ', $t);
    };
@endphp

<div class="acervo-clientes acervo-clientes--escolha">
    <aside class="acervo-clientes__nav" aria-label="Clientes do acervo">
        <div class="acervo-clientes__voltar">
            <button type="button" class="acervo-botao" data-voltar-clientes>← Todos os clientes</button>
        </div>
        <div class="acervo-clientes__intro">
            <h2>Clientes e partes</h2>
            <label>Buscar nesta página da carteira<input type="search" data-carteira-busca placeholder="Nome ou documento"></label>
            <label class="acervo-carteira-mobile">Selecionar parte<select data-carteira-seletor><option value="">Todas as partes</option>@foreach($grupos as $g)<option value="{{ $g['chave'] ?: 'sem-vinculo' }}">{{ $g['nome'] }}</option>@endforeach</select></label>
        </div>
        <div class="acervo-clientes__opcoes">
            @foreach($grupos as $g)
                @php
                    $grupoChave = $g['chave'] ?: 'sem-vinculo';
                    $grupoId = 'grupo-'.str_replace(':', '-', $grupoChave);
                    $semMonitoramento = $g['total'] - $g['monitorados'];
                    $docGrupo = \App\Support\Documento::formatar((string) $g['documento']);
                @endphp
                @php $q = $quandoGrupo($g); @endphp
                <button type="button" class="acervo-cliente acervo-cliente--compacto {{ $q['parado'] ? 'acervo-cliente--parado' : '' }}" data-abrir-grupo="{{ $grupoChave }}"
                        data-grupo-alvo="{{ $grupoId }}" aria-expanded="false" aria-controls="{{ $grupoId }}">
                    <span class="acervo-cliente__nome">{{ $g['nome'] }}</span>
                    <span class="acervo-cliente__meta">{{ number_format($g['total'], 0, ',', '.') }} {{ $g['total'] === 1 ? 'processo' : 'processos' }} · {{ $q['texto'] }}</span>
                    @if($g['nao_vistas'] > 0)
                        <span class="acervo-cliente__meta acervo-cliente__meta--novas">{{ number_format($g['nao_vistas'], 0, ',', '.') }} {{ $g['nao_vistas'] === 1 ? 'novidade' : 'novidades' }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </aside>

    <div class="acervo-clientes__conteudo">
        @include('autenticado.processos._acervo-cadastro')
        <section data-acervo-resumo class="acervo-carteira" aria-labelledby="acervo-carteira-titulo">
            <div class="acervo-carteira__topo">
                <h2 id="acervo-carteira-titulo">Clientes e partes</h2>
                <p>{{ number_format($paginacao['total'] ?? count($grupos), 0, ',', '.') }} {{ ($paginacao['total'] ?? count($grupos)) === 1 ? 'grupo' : 'grupos' }} · {{ number_format($paginacao['total_processos'] ?? 0, 0, ',', '.') }} processos · quem mexeu por último primeiro</p>
            </div>
            @if($grupos === [])
                <p class="acervo-carteira__vazio">Nenhum processo neste recorte. Ajuste os filtros ou use a busca por CPF/CNPJ ou CNJ.</p>
            @else
                <div class="acervo-carteira__cabecalho" aria-hidden="true">
                    <span>Cliente</span><span>Processos</span><span>Mexeram em 30 dias</span><span>Última movimentação</span><span></span>
                </div>
                @foreach($grupos as $g)
                    @php
                        $q = $quandoGrupo($g);
                        $grupoChave = $g['chave'] ?: 'sem-vinculo';
                        $semMonitoramento = $g['total'] - $g['monitorados'];
                        $conserto = $g['sem_cliente'] ?? $g['chave'] === '';
                    @endphp
                    <button type="button" class="acervo-carteira__linha {{ $conserto ? 'acervo-carteira__linha--conserto' : '' }} {{ $q['parado'] && ! $conserto ? 'acervo-carteira__linha--parado' : '' }}"
                            data-abrir-grupo="{{ $grupoChave }}" data-grupo-alvo="grupo-{{ str_replace(':', '-', $grupoChave) }}">
                        <span class="acervo-carteira__cliente">
                            <span class="acervo-carteira__avatar" aria-hidden="true">{{ $conserto ? '—' : \App\Support\Iniciais::de($g['nome']) }}</span>
                            <span class="acervo-carteira__nome">
                                <strong>{{ $g['nome'] }}</strong>
                                @if($g['nao_vistas'] > 0 || $semMonitoramento > 0)
                                    <small>
                                        @if($g['nao_vistas'] > 0){{ number_format($g['nao_vistas'], 0, ',', '.') }} {{ $g['nao_vistas'] === 1 ? 'novidade' : 'novidades' }}@endif
                                        @if($g['nao_vistas'] > 0 && $semMonitoramento > 0) · @endif
                                        @if($semMonitoramento > 0){{ number_format($semMonitoramento, 0, ',', '.') }} sem monitoramento @endif
                                    </small>
                                @endif
                            </span>
                        </span>
                        <span class="acervo-carteira__processos"><strong>{{ number_format($g['total'], 0, ',', '.') }}<span class="acervo-sr"> {{ $g['total'] === 1 ? 'processo' : 'processos' }}</span></strong><small>{{ $tribunaisTexto($g) }}</small></span>
                        <span class="acervo-carteira__recentes {{ $g['recentes'] > 0 ? '' : 'acervo-carteira__recentes--zero' }}">{{ $g['recentes'] > 0 ? number_format($g['recentes'], 0, ',', '.') : '—' }}<span class="acervo-sr"> mexeram em 30 dias</span></span>
                        <span class="acervo-carteira__mov">
                            @if($g['ultima'])
                                <span class="acervo-carteira__mov-topo">
                                    <span class="acervo-tag acervo-tag--{{ $g['ultima']['tipo']['cor'] }}">{{ $g['ultima']['tipo']['rotulo'] }}</span>
                                    <span class="acervo-quando {{ $q['recente'] ? 'acervo-quando--destaque' : '' }}">{{ $q['relativo'] ?? '' }}</span>
                                </span>
                                <small>{{ $g['ultima']['texto'] }}{{ $g['ultima']['classe'] !== '' ? ' · '.$g['ultima']['classe'] : '' }}{{ $g['ultima']['tribunal'] !== '' ? ' ('.$g['ultima']['tribunal'].')' : '' }}</small>
                            @else
                                <span class="acervo-apagado">Sem movimentação</span>
                            @endif
                        </span>
                        <span class="acervo-carteira__seta" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></span>
                    </button>
                @endforeach
                @php $semVinculo = collect($grupos)->firstWhere('chave', ''); @endphp
                @if($semVinculo)
                    <p class="acervo-carteira__vincular">
                        {{ number_format($semVinculo['total'], 0, ',', '.') }} {{ $semVinculo['total'] === 1 ? 'processo' : 'processos' }} sem cliente vinculado ·
                        <button type="button"
                                data-vincular-recorte="{{ json_encode(['grupo' => 'sem-vinculo'] + \Illuminate\Support\Arr::only(array_filter($queryFiltros ?? []), ['busca', 'filtro', 'area', 'grau', 'tribunal', 'gaveta'])) }}"
                                data-vincular-total="{{ $semVinculo['total'] }}">Vincular em lote</button>
                    </p>
                @endif
            @endif
        </section>
        @foreach($grupos as $g)
            @php
                $grupoChave = $g['chave'] ?: 'sem-vinculo';
                $grupoId = 'grupo-'.str_replace(':', '-', $grupoChave);
                // Grupo sem cliente abre pela sentinela `grupo=` (`sem-vinculo` ou `oab:{id}`), nunca
                // por `alvo=`: não é uma parte, e `alvo` de tipo desconhecido seria ignorado.
                $semCliente = $g['sem_cliente'] ?? $g['chave'] === '';
                $filtrosDoGrupo = array_filter(array_merge($queryFiltros ?? [], [
                    'alvo' => $semCliente ? '' : $g['chave'], 'grupo' => $semCliente ? $grupoChave : '', 'modo' => '',
                ]), fn ($v) => $v !== '' && $v !== null);
            @endphp
            <section id="{{ $grupoId }}" class="hidden acervo-grupo" data-grupo-corpo data-grupo="{{ $grupoChave }}"
                     aria-labelledby="{{ $grupoId }}-titulo">
                <div class="acervo-grupo__cabecalho">
                    <div>
                        @if(($g['tipo'] ?? null) === 'oab')
                            <p class="acervo-grupo__sobretitulo">Processos da OAB sem cliente</p>
                        @endif
                        <h2 id="{{ $grupoId }}-titulo" tabindex="-1">{{ $g['nome'] }}</h2>
                        <p>{{ number_format($g['total'], 0, ',', '.') }} {{ $g['total'] === 1 ? 'processo' : 'processos' }}
                            · {{ $g['monitorados'] === $g['total'] ? ($g['total'] === 1 ? 'monitorado' : 'todos monitorados') : number_format($g['total'] - $g['monitorados'], 0, ',', '.').' sem monitoramento' }}@if(($g['tribunais'] ?? []) !== []) · {{ $tribunaisTexto($g) }}@endif</p>
                    </div>
                    @if(! $semCliente)
                        <button type="button" class="acervo-botao acervo-botao--principal" data-monitorar-parte="{{ $g['chave'] }}">Monitorar parte</button>
                    @else
                        {{-- O balde de conserto (e, desde 2026-10-20, um por OAB). Este grupo não
                             abre como parte porque não É uma parte — é a ausência dela. O que ele
                             oferece é a saída: cada processo daqui é consultado sozinho, numa
                             cobrança própria, até ganhar pasta. --}}
                        <p class="text-sm" style="color: var(--ui-text-muted)">
                            Sem pasta, cada processo é consultado sozinho. Busque pelo nome da parte e vincule o recorte a um cliente.
                        </p>
                    @endif
                </div>

                <form action="{{ route('app.processos.grupo') }}" method="GET" data-grupo-filtros class="acervo-grupo__filtros acervo-grupo__filtros--linha">
                    @foreach($filtrosDoGrupo as $chave => $valor)
                        @unless(in_array($chave, ['busca', 'grau', 'ordem', 'filtro', 'tribunal']))
                            <input type="hidden" name="{{ $chave }}" value="{{ $valor }}">
                        @endunless
                    @endforeach
                    <label class="acervo-grupo__busca"><span class="acervo-sr">{{ $semCliente ? 'Buscar nestes processos' : 'Buscar neste cliente' }}</span>
                        <input type="search" name="busca" value="{{ $busca ?? '' }}" placeholder="Número, parte, classe ou assunto">
                    </label>
                    <label><span class="acervo-sr">Tribunal</span>
                        <select name="tribunal">
                            <option value="">Tribunal: todos</option>
                            @foreach(($tribunaisDisponiveis ?? []) as $codigo => $sigla)
                                <option value="{{ $codigo }}" @selected(($tribunal ?? '') === $codigo)>{{ $sigla }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span class="acervo-sr">Instância</span>
                        <select name="grau">
                            <option value="">Instância: todas</option>
                            <option value="1" @selected(($grau ?? '') == '1')>1º grau</option>
                            <option value="2" @selected(($grau ?? '') == '2')>2º grau</option>
                        </select>
                    </label>
                    <label><span class="acervo-sr">Situação</span>
                        <select name="filtro">
                            <option value="">Situação: todas</option>
                            <option value="monitorados" @selected(($filtro ?? '') === 'monitorados')>Monitorados</option>
                            <option value="movimentados" @selected(($filtro ?? '') === 'movimentados')>Com novidade</option>
                            <option value="travados" @selected(($filtro ?? '') === 'travados')>Com movimentações sem cobertura</option>
                        </select>
                    </label>
                    <label><span class="acervo-sr">Ordenar por</span>
                        <select name="ordem" title="Ordenar por">
                            @foreach(\App\Http\Controllers\Dashboard\ProcessosController::ORDENS as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected(($ordem ?? 'utilidade') === $valor)>{{ ['utilidade' => 'Novidade primeiro', 'prazo' => 'Prazo mais próximo', 'movimentacao' => 'Mais recentes', 'valor' => 'Maior valor'][$valor] ?? $rotulo }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="acervo-botao acervo-botao--principal">Buscar</button>
                </form>
                @if(!empty($g['expansao']))
                    <details class="acervo-grupo__expansao">
                        <summary>{{ $g['expansao']['em_andamento'] ? 'Buscando mais processos deste cliente…' : 'Há mais resultados disponíveis no tribunal' }}</summary>
                        @if($g['expansao']['em_andamento'])
                            <p>Os processos aparecem aqui assim que a origem responder.</p>
                        @else
                            @include('autenticado.consulta.partials._expansao-paginas-oferta', [
                                'exp' => $g['expansao'], 'expId' => 'exp-'.$grupoId,
                                'expFonte' => $g['expansao']['fonte_nome'],
                                'expIntro' => 'O tribunal informou que esta parte tem resultados adicionais.',
                            ])
                        @endif
                    </details>
                @endif
                <div data-grupo-slot class="acervo-grupo__resultados" aria-live="polite" aria-busy="false" tabindex="-1">
                    <p class="acervo-grupo__estado">Carregando os processos…</p>
                </div>
            </section>
        @endforeach
    </div>
</div>
