@once
    <link rel="stylesheet" href="{{ asset('css/processos-acervo.css') }}?v={{ filemtime(public_path('css/processos-acervo.css')) }}">
@endonce

<div class="acervo-clientes acervo-clientes--escolha">
    <aside class="acervo-clientes__nav" aria-label="Clientes do acervo">
        <div class="acervo-clientes__voltar">
            <button type="button" class="acervo-botao" data-voltar-clientes>Todas as partes</button>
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
                <button type="button" class="acervo-cliente" data-abrir-grupo="{{ $grupoChave }}"
                        data-grupo-alvo="{{ $grupoId }}" aria-expanded="false" aria-controls="{{ $grupoId }}">
                    <span class="acervo-cliente__cabecalho">
                        <span class="acervo-cliente__avatar" aria-hidden="true">{{ \App\Support\Iniciais::de($g['nome']) }}</span>
                        <span class="acervo-cliente__identidade">
                            <strong>{{ $g['nome'] }}</strong>
                            <span class="acervo-cliente__documento">
                                @if(($g['tipo'] ?? null) === 'oab')
                                    Carteira da OAB · sem cliente
                                @elseif($docGrupo)
                                    <span>{{ strlen(preg_replace('/\D/', '', (string) $g['documento'])) === 11 ? 'CPF' : 'CNPJ' }}</span>
                                    {{ $docGrupo }}
                                @else
                                    Sem documento
                                @endif
                            </span>
                            @if($g['nao_vistas'] > 0 || $semMonitoramento > 0 || ($g['alteracoes_novas'] ?? 0) > 0)
                                <span class="acervo-cliente__avisos">
                                    @if($g['nao_vistas'] > 0)
                                        <span class="acervo-cliente__novas" style="background-color:var(--ui-tint-action-bg)">
                                            {{ number_format($g['nao_vistas'], 0, ',', '.') }} {{ $g['nao_vistas'] === 1 ? 'nova movimentação' : 'novas movimentações' }}
                                        </span>
                                    @endif
                                    @if($semMonitoramento > 0)
                                        <span class="acervo-cliente__novas acervo-cliente__novas--atencao" style="background-color:var(--ui-tint-amber-bg)">
                                            {{ number_format($semMonitoramento, 0, ',', '.') }} {{ $semMonitoramento === 1 ? 'processo sem monitoramento' : 'processos sem monitoramento' }}
                                        </span>
                                    @endif
                                    @if(($g['alteracoes_novas'] ?? 0) > 0)
                                        <span class="acervo-cliente__novas" style="background-color:var(--ui-tint-action-bg)">Dados alterados</span>
                                    @endif
                                </span>
                            @endif
                        </span>
                        <span class="acervo-cliente__seta" aria-hidden="true">›</span>
                    </span>
                    <span class="acervo-cliente__contagem">
                        <span class="acervo-cliente__metrica">
                            <strong>{{ number_format($g['total'], 0, ',', '.') }}</strong>
                            <span>{{ $g['total'] === 1 ? 'Processo' : 'Processos' }}</span>
                        </span>
                        <span class="acervo-cliente__metrica">
                            <strong>{{ number_format($g['monitorados'], 0, ',', '.') }}</strong>
                            <span>{{ $g['monitorados'] === 1 ? 'Monitorado' : 'Monitorados' }}</span>
                        </span>
                    </span>
                    <span class="acervo-cliente__abrir">Ver processos <span aria-hidden="true">→</span></span>
                </button>
            @endforeach
        </div>
    </aside>

    <div class="acervo-clientes__conteudo">
        @include('autenticado.processos._acervo-cadastro')
        <section data-acervo-resumo class="acervo-resumo">
            <h2>Todas as partes</h2>
            <p>{{ $paginacao['total_processos'] ?? 0 }} processos conhecidos · monitorados ou não.</p>
            @forelse($grupos as $g)
                <button type="button" class="acervo-resumo__parte" data-abrir-grupo="{{ $g['chave'] ?: 'sem-vinculo' }}" data-grupo-alvo="grupo-{{ str_replace(':', '-', $g['chave'] ?: 'sem-vinculo') }}">
                    <strong>{{ $g['nome'] }}</strong><span>{{ number_format($g['total'], 0, ',', '.') }} {{ $g['total'] === 1 ? 'processo' : 'processos' }} · {{ number_format($g['monitorados'], 0, ',', '.') }} {{ $g['monitorados'] === 1 ? 'monitorado' : 'monitorados' }}</span><span>Ver processos →</span>
                </button>
            @empty
                <p>Nenhum processo neste recorte. Ajuste os filtros ou use a busca por CPF/CNPJ ou CNJ.</p>
            @endforelse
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
                        <p class="acervo-grupo__sobretitulo">{{ ($g['tipo'] ?? null) === 'oab' ? 'Processos da OAB sem cliente' : 'Processos do cliente' }}</p>
                        <h2 id="{{ $grupoId }}-titulo" tabindex="-1">{{ $g['nome'] }}</h2>
                        <p>{{ $g['total'] }} processos no recorte · {{ $g['monitorados'] }} monitorados</p>
                        @if($g['total'] > $g['monitorados'])
                            <p>{{ ($g['total'] - $g['monitorados']).' '.($g['total'] - $g['monitorados'] === 1 ? 'processo ainda não monitorado' : 'processos ainda não monitorados') }}</p>
                        @endif
                    </div>
                    @if(! $semCliente)
                        <button type="button" class="acervo-botao acervo-botao--principal" data-monitorar-parte="{{ $g['chave'] }}">Monitorar parte</button>
                    @else
                        {{-- O balde de conserto (e, desde 2026-10-20, um por OAB). Este grupo não
                             abre como parte porque não É uma parte — é a ausência dela. O que ele
                             oferece é a saída: cada processo daqui é consultado sozinho, numa
                             cobrança própria, até ganhar pasta. --}}
                        <p class="text-sm" style="color: var(--ui-tint-amber-text)">
                            Sem pasta, cada um é consultado sozinho. Busque pelo nome da parte e vincule o recorte a um cliente, ou use <strong>Vincular</strong> na linha.
                        </p>
                    @endif
                </div>

                <form action="{{ route('app.processos.grupo') }}" method="GET" data-grupo-filtros class="acervo-grupo__filtros">
                    @foreach($filtrosDoGrupo as $chave => $valor)
                        @unless(in_array($chave, ['busca', 'grau', 'ordem', 'filtro', 'tribunal']))
                            <input type="hidden" name="{{ $chave }}" value="{{ $valor }}">
                        @endunless
                    @endforeach
                    <label class="acervo-grupo__busca">{{ $semCliente ? 'Buscar nestes processos' : 'Buscar neste cliente' }}
                        <input type="search" name="busca" value="{{ $busca ?? '' }}" placeholder="Número, parte, classe ou assunto">
                    </label>
                    <label>Tribunal
                        <select name="tribunal">
                            <option value="">Todos os tribunais</option>
                            @foreach(($tribunaisDisponiveis ?? []) as $codigo => $sigla)
                                <option value="{{ $codigo }}" @selected(($tribunal ?? '') === $codigo)>{{ $sigla }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Instância
                        <select name="grau">
                            <option value="">Todas</option>
                            <option value="1" @selected(($grau ?? '') == '1')>1º grau</option>
                            <option value="2" @selected(($grau ?? '') == '2')>2º grau</option>
                        </select>
                    </label>
                    <label>Situação
                        <select name="filtro">
                            <option value="">Todas</option>
                            <option value="monitorados" @selected(($filtro ?? '') === 'monitorados')>Monitorados</option>
                            <option value="movimentados" @selected(($filtro ?? '') === 'movimentados')>Com novidade</option>
                            <option value="travados" @selected(($filtro ?? '') === 'travados')>Com movimentações sem cobertura</option>
                        </select>
                    </label>
                    <label>Ordenar por
                        <select name="ordem">
                            @foreach(\App\Http\Controllers\Dashboard\ProcessosController::ORDENS as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected(($ordem ?? 'utilidade') === $valor)>{{ $rotulo }}</option>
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
