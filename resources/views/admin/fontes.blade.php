@extends('admin.layout')

@use('App\Services\Rpa\PainelSessoes')
@use('App\Support\Dinheiro')
@use('App\Support\Duracao')

@section('titulo', 'Fontes')
@section('subtitulo', 'Catálogo, saúde e sessões dos robôs')

@push('estilos')
    <link rel="stylesheet" href="/css/admin-fontes-novo.css?v={{ filemtime(public_path('css/admin-fontes-novo.css')) }}">
@endpush

@section('conteudo')
    <nav class="adm-filtros odPilulas" aria-label="Estado das fontes">
        @foreach ($filtros as $valor => $rotulo)
            <a class="odPilula" @if ((request('estado') ?? '') === $valor) aria-current="true" @endif
                href="{{ route('app.admin.fontes', array_filter(['estado' => $valor, 'q' => request('q')], 'filled')) }}#catalogo">{{ $rotulo }}</a>
        @endforeach
    </nav>

    <div class="grade">
        <div class="col">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'chave', 'tamanho' => 20])</span>
                    <h2>Sessões dos Robôs</h2>
                    @if ($painelSessoes['acoes']->isNotEmpty())
                        <span class="chip rs">{{ count($painelSessoes['acoes']) === 1 ? '1 caiu' : count($painelSessoes['acoes']).' caíram' }}</span>
                    @endif
                </div>
                @forelse ($painelSessoes['sessoes'] as $chave => $sessao)
                    @php
                        $acao = $painelSessoes['acoes']->get($chave);
                        $estado = ['ok' => 'Ativa', 'problema' => 'Atenção', 'sem_sinal' => 'Sem Sinal', 'nao_vigiado' => 'Sem Vigia', 'experimental' => 'Experimental'][$sessao['estado']];
                    @endphp
                    @if ($acao)
                        <div class="ln">
                            <span class="ic">@include('admin.partials.icone', ['nome' => 'cadeado', 'tamanho' => 20])</span>
                            <div class="tx"><span class="dd">{{ $sessao['nome'] }}</span><span class="rt">{{ $sessao['conta'] }}{{ $sessao['religa_sozinho'] ? ', religa sozinho' : '' }}</span></div>
                            <span class="adm-selo"><span class="chip adm-chip-texto rs">{{ $acao['caiu_em'] ? 'Caiu em '.PainelSessoes::hora($acao['caiu_em']) : $estado }}</span></span>
                            <button type="button" class="odBotao" data-abrir="sessao-{{ $chave }}">Como Religar</button>
                        </div>
                    @else
                        {{-- Sessão sem ação: a linha inteira abre a gaveta, sem um botão por linha no celular. --}}
                        <button type="button" class="ln ln-botao" data-abrir="sessao-{{ $chave }}" aria-label="Ver a sessão {{ $sessao['nome'] }}">
                            <span class="ic">@include('admin.partials.icone', ['nome' => 'cadeado', 'tamanho' => 20])</span>
                            <span class="tx"><span class="dd">{{ $sessao['nome'] }}</span><span class="rt">{{ $sessao['conta'] }}{{ $sessao['religa_sozinho'] ? ', religa sozinho' : '' }}</span></span>
                            <span class="adm-selo"><span class="chip adm-chip-texto {{ $sessao['estado'] === 'ok' ? 'ok' : 'ci' }}">{{ $estado }}</span></span>
                            @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                        </button>
                    @endif
                @empty
                    <p class="vazio">Nenhuma sessão registrada.</p>
                @endforelse
                <div class="ln">
                    <a class="odBotao" href="{{ route('app.admin.fontes', ['ver' => 'atencao']) }}">Prova de Vida das Fontes Próprias</a>
                    <a class="odBotao" data-abrir="inventario" href="{{ route('app.admin.fontes', ['ver' => 'inventario']) }}">Inventário e Religador</a>
                </div>
            </section>

            <section class="bloco fontes-catalogo" id="catalogo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <h2>Catálogo</h2>
                    <span class="chip az">{{ $fontesPagina->total() }} fontes</span>
                </div>
                <form class="adm-form ln" method="GET" action="{{ route('app.admin.fontes') }}#catalogo">
                    <div class="adm-campos fontes-busca">
                        <label>Buscar Fonte
                            <input type="search" name="q" value="{{ request('q') }}" placeholder="Nome, chave ou provedor">
                        </label>
                        @if (request()->filled('estado'))
                            <input type="hidden" name="estado" value="{{ request('estado') }}">
                        @endif
                        <button class="odBotao principal" type="submit">Buscar</button>
                    </div>
                </form>
                @forelse ($fontesPagina as $fonte)
                    <div class="ln">
                        <div class="tx"><span class="dd">{{ $fonte['nome'] }}</span><span class="rt">{{ implode(', ', array_filter([
                            $fonte['provider'] ?? 'Sem Execução Registrada',
                            $fonte['restrita'] ? 'Restrita' : null,
                            $fonte['no_catalogo_comercial'] ? ($fonte['publicada'] ? 'Publicada' : 'Fora do Catálogo') : null,
                            $fonte['no_catalogo_comercial'] && ! $fonte['pronta'] && ! $fonte['pausada'] ? 'Não Vendável (em Manutenção)' : null,
                        ])) }}</span></div>
                        @if ($fonte['no_catalogo_comercial'])
                            <div><span class="rt">Preço de Tabela</span><strong>{{ Dinheiro::brl((float) $fonte['preco']) }}</strong></div>
                        @endif
                        <span class="adm-selo"><span class="chip adm-chip-texto {{ $fonte['tem_problema'] ? 'at' : 'ci' }}">{{ $fonte['pausada'] ? 'Pausada' : ($fonte['status']?->label ?? 'Sem Medição') }}</span></span>
                        <a class="odBotao" href="{{ request()->fullUrlWithQuery(['fonte' => $fonte['chave'], 'ver' => null]) }}">Editar</a>
                    </div>
                @empty
                    <p class="vazio">Nenhuma fonte com esses filtros.</p>
                @endforelse
                @include('admin.partials.paginacao', ['lista' => $fontesPagina->fragment('catalogo')])
            </section>
        </div>

        <aside class="lado">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'alerta', 'tamanho' => 20])</span>
                    <h2>Com Problema</h2>
                </div>
                @forelse ($comProblema->take(5) as $fonte)
                    <div class="ln">
                        <div class="tx"><span class="dd">{{ $fonte['nome'] }}</span><span class="rt">{{ $fonte['status']?->mensagem ?? 'Origem sem Medição de Saúde' }}</span></div>
                        <a class="odBotao" href="{{ request()->fullUrlWithQuery(['fonte' => $fonte['chave']]) }}">Ver</a>
                    </div>
                @empty
                    <p class="vazio">Nenhum problema registrado.</p>
                @endforelse
                @if ($comProblema->count() > 5)
                    <div class="ln"><a class="odBotao" href="{{ route('app.admin.fontes', ['estado' => 'problema']) }}#catalogo">Ver Todas com Problema</a></div>
                @endif
            </section>

            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                    <h2>Tempo por Fonte</h2>
                </div>
                @forelse (collect($tempos['entregas'])->take(3) as $entrega)
                    <div class="ln">
                        <div class="tx"><span class="dd">{{ $entrega['rotulo'] }}</span><span class="rt">Mediana da Entrega</span></div>
                        <strong>{{ Duracao::humana($entrega['mediana_s'] === null ? null : $entrega['mediana_s'] * 1000) }}</strong>
                    </div>
                @empty
                    <p class="vazio">Sem entregas medidas em {{ $tempos['dias'] }} dias.</p>
                @endforelse
                <div class="ln"><a class="odBotao" href="{{ route('app.admin.fontes', ['ver' => 'tempos', 'dias' => $tempos['dias']]) }}" data-abrir="tempos-fontes">Ver Tempos</a></div>
            </section>
        </aside>
    </div>
@endsection

@push('gavetas')
    @if ($fonteSelecionada)
        @component('admin.partials.gaveta', ['id' => 'editar-fonte', 'parametros' => ['fonte'], 'titulo' => $fonteSelecionada['nome'], 'icone' => 'tela', 'larga' => true])
            @if ($errors->any())
                <p role="alert" class="adm-aviso rs">{{ $errors->first() }}</p>
            @elseif (session('status'))
                <p role="status" class="adm-aviso ok">{{ session('status') }}</p>
            @endif
            <div class="adm-editor fontes-editor">
                @include('admin.partials.fonte-edicao', ['f' => $fonteSelecionada, 'noAdminNovo' => true])
            </div>
        @endcomponent
    @endif

    @foreach ($painelSessoes['sessoes'] as $chave => $sessao)
        @php
            $acao = $painelSessoes['acoes']->get($chave);
        @endphp
        @component('admin.partials.gaveta', ['id' => 'sessao-'.$chave, 'titulo' => $sessao['nome'], 'icone' => 'chave'])
            @if ($acao)
                <div class="bloco adm-item fontes-sessao">
                    <h3>Como Religar</h3>
                    <p>{!! PainelSessoes::passoHtml($acao['passo']) !!}</p>
                    <p class="rt">{{ implode(', ', $acao['alvos']) }}</p>
                </div>
            @endif
            <div class="bloco adm-item fontes-sessao">
                <h3>Como a Sessão se Mantém</h3>
                <p>{!! PainelSessoes::passoHtml($sessao['mantem']) !!}</p>
                @if ($sessao['teto']) <p class="rt">{{ $sessao['teto'] }}</p> @endif
                @if ($sessao['chrome'])
                    <p class="rt">{{ $sessao['chrome']['rotulo'] }}, {{ $sessao['chrome']['vivo'] ? 'Display '.($sessao['chrome']['vivo']['display'] ?? '?') : 'Fora do Inventário' }}</p>
                @endif
                @if ($queda = $sessao['ultima_queda'])
                    <p class="rt">Última queda em {{ PainelSessoes::hora($queda['desde'] ?? null) }} até {{ PainelSessoes::hora($queda['ate'] ?? null) }} ({{ $queda['motivo'] }})</p>
                @endif
                @foreach ($sessao['sinais'] as $sinal)
                    <p class="rt">{{ $sinal['nome'] }}, {{ $sinal['motivo'] ?? ($sinal['estado'] ?: 'Sem Sinal') }}, {{ PainelSessoes::hora($sinal['vivo_em']) }}</p>
                @endforeach
            </div>
            @if ($sessao['fontes'])
                <section class="bloco adm-item fontes-sessao">
                    <h3>Fontes Dependentes</h3>
                    @foreach ($sessao['fontes'] as $afetada)
                        <a class="odBotao" href="{{ route('app.admin.fontes', ['fonte' => $afetada['chave']]) }}">{{ $afetada['chave'] }} ({{ $statusLabels[$afetada['status']] ?? $afetada['status'] }})</a>
                    @endforeach
                </section>
            @endif
            @slot('rodape')
                <a class="odBotao" href="{{ route('app.admin.fontes', ['ver' => 'inventario']) }}">Ver Inventário</a>
            @endslot
        @endcomponent
    @endforeach

    @component('admin.partials.gaveta', ['id' => 'inventario', 'parametros' => ['ver'], 'titulo' => 'Inventário e Religador', 'icone' => 'tela', 'larga' => true])
        @include('admin.partials.fontes-inventario')
    @endcomponent

    @component('admin.partials.gaveta', ['id' => 'tempos-fontes', 'parametros' => ['ver'], 'titulo' => 'Tempo por Fonte', 'icone' => 'relogio', 'larga' => true])
        <nav class="adm-acoes adm-resumo" aria-label="Período de medição">
            @foreach ($tempos['periodos'] as $dias)
                <a class="{{ $dias === $tempos['dias'] ? 'odBotao principal' : 'odBotao' }}" href="{{ route('app.admin.fontes', ['ver' => 'tempos', 'dias' => $dias]) }}">{{ $dias }} dias</a>
            @endforeach
        </nav>
        @foreach (['entregas' => 'Do Pedido à Entrega', 'chamadas' => 'Chamadas à Origem'] as $chave => $titulo)
            <section class="bloco adm-resumo">
                <div class="bt"><h3>{{ $titulo }}</h3></div>
                @forelse ($tempos[$chave] as $linha)
                    <div class="ln">
                        <div class="tx"><span class="dd">{{ $linha['rotulo'] }}</span><span class="rt">{{ $linha['entregues'] ?? $linha['chamadas'] }} registros</span></div>
                        @foreach (['mediana' => 'Mediana', 'media' => 'Média', 'p95' => 'P95', 'max' => 'Máximo'] as $medida => $rotulo)
                            @php($valor = $chave === 'entregas' ? ($linha[$medida.'_s'] === null ? null : $linha[$medida.'_s'] * 1000) : $linha[$medida.'_ms'])
                            <div><span class="rt">{{ $rotulo }}</span><strong>{{ Duracao::humana($valor) }}</strong></div>
                        @endforeach
                        @if (!empty($linha['falhas']))
                            <span class="chip at">{{ $linha['falhas'] }} falhas</span>
                        @endif
                    </div>
                @empty
                    <p class="vazio">Sem medição neste período.</p>
                @endforelse
            </section>
        @endforeach
        <section class="bloco adm-resumo">
            <div class="bt"><h3>Matrículas por UF</h3></div>
            @forelse ($tempos['matriculas_uf'] as $linha)
                @foreach ($tempos['servicos_matricula'] as $servico => $rotulo)
                    @if ($amostra = $linha['servicos'][$servico])
                        <div class="ln">
                            <div class="tx">
                                <span class="dd">{{ $linha['uf'] }}, {{ $rotulo }}</span>
                                <span class="rt">{{ $amostra['entregues'] }} entregas. Última em {{ $amostra['ultimo_em']->timezone('America/Sao_Paulo')->format('d/m/Y') }}.</span>
                                @if ($amostra['mediana_uteis_min'] !== null)
                                    <span class="rt">{{ Duracao::humana($amostra['mediana_uteis_min'] * 60000) }} em horário útil</span>
                                @endif
                            </div>
                            <div><span class="rt">Mediana</span><strong>{{ Duracao::humana($amostra['mediana_s'] * 1000) }}</strong></div>
                            <div><span class="rt">P90</span><strong>{{ Duracao::humana($amostra['p90_s'] * 1000) }}</strong></div>
                        </div>
                    @endif
                @endforeach
            @empty
                <p class="vazio">Sem entregas com amostra suficiente.</p>
            @endforelse
        </section>
    @endcomponent

    @if ($fontesProprias)
        @component('admin.partials.gaveta', ['id' => 'fontes-proprias', 'parametros' => ['ver'], 'titulo' => 'Prova de Vida das Fontes Próprias', 'icone' => 'tela', 'larga' => true])
            @include('admin.partials.fontes-proprias')
        @endcomponent
    @endif
@endpush
