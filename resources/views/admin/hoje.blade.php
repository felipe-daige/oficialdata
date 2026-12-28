{{--
    Hoje (docs/produtos/admin/README.md): "Precisa de você" com uma linha por fila que tem item
    (FilaHoje::linhas()), números do dia, clientes novos e fontes. Cada linha abre a gaveta
    fila-<chave>; sem JS o botão vai para a tela da fila. ?fila=<chave> abre a gaveta ao carregar.
--}}
@extends('admin.layout')

@php
    $iconeDaFila = [
        'qualificacoes' => 'estrela', 'pendencias-fontes' => 'alerta', 'fontes' => 'tela',
        'certidoes-quarentena' => 'doc', 'pendencias' => 'tarefa', 'movimentacao-rotulos' => 'lista',
        'assistido' => 'equipe', 'credito' => 'carteira', 'lgpd' => 'escudo', 'atendimentos' => 'balao',
    ];
    $temBloqueante = collect($linhas)->contains('bloqueante', true);
@endphp

@if ($temAtendimentos)
    @push('estilos')
        <link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
        <link rel="stylesheet" href="/css/estudio-conta.css?v={{ filemtime(public_path('css/estudio-conta.css')) }}">
        <script defer src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}"></script>
        <script defer src="/js/suporte-atendimentos.js?v={{ filemtime(public_path('js/suporte-atendimentos.js')) }}"></script>
    @endpush
@endif

@section('titulo', 'Hoje')
@section('subtitulo', $data)

@section('conteudo')
    <div class="grade">
        <div class="col">
            <section class="bloco" aria-labelledby="hoje-fila">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                    <h2 id="hoje-fila">Precisa de você</h2>
                    @if ($linhas !== [])
                        <span class="chip {{ $temBloqueante ? 'rs' : 'at' }}">{{ count($linhas) }} {{ count($linhas) === 1 ? 'assunto' : 'assuntos' }}</span>
                    @endif
                </div>
                @forelse ($linhas as $linha)
                    <div class="ln" data-fila="{{ $linha['chave'] }}">
                        <span class="ic">@include('admin.partials.icone', ['nome' => $iconeDaFila[$linha['chave']] ?? 'alerta', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $linha['rotulo'] }}</span>
                            <span class="rt">{{ $linha['detalhe'] }}</span>
                        </div>
                        <span class="chip {{ $linha['bloqueante'] ? 'rs' : 'at' }}">{{ $linha['quantidade'] }}</span>
                        <a class="odBotao" href="{{ $linha['rota'] }}" data-abrir="fila-{{ $linha['chave'] }}">{{ $linha['chave'] === 'atendimentos' ? 'Responder' : 'Abrir' }}</a>
                    </div>
                @empty
                    <p class="vazio">Nada esperando você agora.</p>
                @endforelse
                <div class="adm-acoes adm-item">
                    @if ($temAtendimentos)
                        <a class="odBotao" data-abrir="fila-atendimentos" data-todos data-admin-atendimentos href="{{ route('app.admin.index', ['fila' => 'atendimentos', 'todos' => 1]) }}">Todos os atendimentos</a>
                    @endif
                    <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'pendencias', 'detalhes' => 1]) }}">Tarefas da equipe</a>
                    <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'lgpd', 'detalhes' => 1]) }}">Remoções LGPD</a>
                    <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'cartorio', 'detalhes' => 1]) }}">Bloqueios de cartório</a>
                </div>
            </section>

            <section class="bloco" aria-label="Números do dia">
                <div class="nums">
                    <div><span class="rt">Consultas hoje</span><span class="big">{{ number_format($numeros['consultas'], 0, ',', '.') }}</span></div>
                    <div><span class="rt">Contas novas, 7 dias</span><span class="big">{{ number_format($numeros['contas'], 0, ',', '.') }}</span></div>
                    <div><span class="rt">Entrou hoje</span><span class="big">{{ \App\Support\Dinheiro::brl($numeros['entrou']) }}</span></div>
                    <div><span class="rt">Gasto com provedores hoje</span><span class="big">{{ \App\Support\Dinheiro::brl($numeros['gasto']) }}</span></div>
                </div>
                {{-- A auditoria de receita segue na Central antiga até a Entrega 4 levá-la para Dinheiro. --}}
                <div class="nums-rodape">
                    <a class="adm-link" href="{{ route('app.admin.dinheiro', ['gaveta' => 'receita']) }}">Auditoria de receita</a>
                </div>
            </section>

            <section class="bloco" aria-labelledby="hoje-clientes">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'equipe', 'tamanho' => 20])</span>
                    <h2 id="hoje-clientes">Clientes novos</h2>
                    <a class="odBotao" href="{{ \App\Support\Admin\MenuAdmin::href('clientes') }}">Ver todos</a>
                </div>
                @forelse ($clientes as $cliente)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'predio', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $cliente['nome'] }}</span>
                            <span class="rt">{{ $cliente['plano'] }} · {{ $cliente['criada'] }}</span>
                        </div>
                        <a class="odBotao" href="{{ $cliente['ficha'] }}">Abrir ficha</a>
                    </div>
                @empty
                    <p class="vazio">Nenhuma conta de cliente ainda.</p>
                @endforelse
            </section>
        </div>

        <div class="lado">
            <section class="bloco" aria-labelledby="hoje-fontes">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'tela', 'tamanho' => 20])</span>
                    <h2 id="hoje-fontes">Fontes</h2>
                    <a class="odBotao" href="{{ route('app.admin.fontes') }}">Ver fontes</a>
                </div>
                @if ($fontes)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'alerta', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $fontes['rotulo'] }}</span>
                            <span class="rt">{{ $fontes['detalhe'] }}</span>
                        </div>
                        <span class="chip {{ $fontes['bloqueante'] ? 'rs' : 'at' }}">{{ $fontes['quantidade'] }}</span>
                    </div>
                @else
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'okc', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">Respondendo</span>
                            <span class="rt">Robôs próprios e provedores</span>
                        </div>
                        <span class="chip ok">Em dia</span>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection

@if ($detalhesFila)
    @push('estilos')
        @vite('resources/css/app.css')
    @endpush
@endif

@push('gavetas')
    @if ($detalhesFila)
        @component('admin.partials.gaveta', ['id' => 'detalhes-fila', 'parametros' => ['fila', 'detalhes', 'page', 'status', 'fonte', 'q', 'pedido'], 'titulo' => $detalhesFila[0], 'icone' => 'lista', 'larga' => true])
            @include('admin.filas.'.$chaveDetalhesFila.'.conteudo', $detalhesFila[1])
        @endcomponent
    @endif

    {{-- Atendimentos abre na gaveta do Estúdio, montada pelo suporte-atendimentos.js. --}}
    @foreach (array_filter($linhas, fn ($l) => $l['chave'] !== 'atendimentos') as $linha)
        @php $idGaveta = 'fila-'.$linha['chave']; @endphp
        @if ($linha['chave'] === 'qualificacoes')
            @component('admin.partials.gaveta', ['id' => $idGaveta, 'parametros' => ['fila'], 'titulo' => $linha['rotulo'], 'icone' => 'estrela', 'larga' => true])
                @php
                    $ofertasTrial = collect(\App\Support\TrialOferta::concessiveis())
                        ->map(fn ($oferta, $tipo) => ['nome' => \App\Support\TrialOferta::planoNomeDe($tipo), 'dias' => $oferta['dias']]);
                @endphp
                <p class="adm-nota">{{ $linha['detalhe'] }}.</p>
                @foreach ($trials as $q)
                    @include('admin.partials.fila-trial', ['q' => $q, 'ofertas' => $ofertasTrial, 'gaveta' => $idGaveta, 'duplicados' => $duplicados[$q->id] ?? collect()])
                @endforeach
                @slot('rodape')
                    <a class="odBotao" href="{{ $linha['rota'] }}">Ver todos os pedidos</a>
                @endslot
            @endcomponent
        @elseif (in_array($linha['chave'], ['pendencias-fontes', 'certidoes-quarentena'], true))
            @include('admin.partials.fila-consultas', ['tipoFila' => $linha['chave']])
        @elseif ($linha['chave'] === 'fontes')
            @component('admin.partials.gaveta', ['id' => $idGaveta, 'parametros' => ['fila'], 'titulo' => $linha['rotulo'], 'icone' => 'tela'])
                <p class="adm-nota">{{ $linha['detalhe'] }}.</p>
                <div class="bloco">
                    @foreach ($integracoes as $integracao)
                        <div class="ln">
                            <div class="tx">
                                <span class="dd">{{ $integracao->nome }}</span>
                                <span class="rt">{{ \App\Models\IntegracaoStatus::statusLabels()[$integracao->status] ?? $integracao->status }}@if ($integracao->mensagem) · {{ $integracao->mensagem }}@endif</span>
                            </div>
                            <span class="chip {{ $integracao->status === \App\Models\IntegracaoStatus::STATUS_DEGRADADO ? 'at' : 'rs' }}">{{ $integracao->status === \App\Models\IntegracaoStatus::STATUS_DEGRADADO ? 'Instável' : 'Fora' }}</span>
                        </div>
                    @endforeach
                </div>
                @slot('rodape')
                    <a class="odBotao principal" href="{{ $linha['rota'] }}">Resolver</a>
                @endslot
            @endcomponent
        @else
            @php $fila = $itens[$linha['chave']] ?? ['lista' => [], 'total' => 0]; @endphp
            @component('admin.partials.gaveta', ['id' => $idGaveta, 'parametros' => ['fila'], 'titulo' => $linha['rotulo'], 'icone' => $iconeDaFila[$linha['chave']] ?? 'alerta'])
                <p class="adm-nota">{{ $linha['detalhe'] }}.</p>
                <div class="bloco">
                    @forelse ($fila['lista'] as $item)
                        <div class="ln">
                            <div class="tx">
                                <span class="dd">{{ in_array($item->tipo, ['consulta', 'assistido'], true) ? \App\Support\NomeFonte::de($item->titulo) : ($item->titulo ?: 'Sem título informado') }}</span>
                                <span class="rt">{{ $item->titular_nome ?? 'Sem titular vinculado' }} · recebido {{ \App\Support\HoraBr::de($item->recebido) ?? 'sem data' }}@if ($item->retido !== null) · {{ \App\Support\Dinheiro::brl((float) $item->retido) }} retidos @endif</span>
                            </div>
                        </div>
                    @empty
                        <p class="vazio">Nenhum item aberto nesta fila.</p>
                    @endforelse
                </div>
                @if ($fila['total'] > count($fila['lista']))
                    <p class="adm-nota">Mostrando {{ count($fila['lista']) }} de {{ $fila['total'] }}. O resto está na tela da fila.</p>
                @endif
                @slot('rodape')
                    <a class="odBotao principal" href="{{ $linha['rota'] }}">Resolver</a>
                @endslot
            @endcomponent
        @endif
    @endforeach
@endpush
