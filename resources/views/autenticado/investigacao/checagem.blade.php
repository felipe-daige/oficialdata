@php
    $titulo = 'KYC e KYB de '.$quantidade.($quantidade === 1 ? ' Empresa' : ' Empresas');
    $reais = \App\Support\Dinheiro::brl(...);
    $endereco = fn (array $empresa) => route('app.consulta.kyc.resultado', ['lote' => $lote->id, 'empresa' => $empresa['chave']]);
    $contadores = [
        'com' => 'Com Apontamentos',
        'sem' => 'Sem Apontamentos',
        'incompleta' => 'Incompleta, Valor Devolvido',
        'checando' => 'Checando Agora',
    ];
@endphp
@extends('autenticado.investigacao._painel-estudio', [
    'titulo' => $titulo,
    'painel' => 'Relatórios',
    'voltar' => ['href' => route('app.relatorios.historico', ['estudio' => 1]).'#pedidos', 'rotulo' => 'Relatórios'],
])

@push('painel-head')
    <script type="module" src="/js/estudio-checagem.js?v={{ filemtime(public_path('js/estudio-checagem.js')) }}"></script>
@endpush

@section('painel')
    <div class="chkConteudo" data-checando="{{ $contagem['checando'] }}" data-situacao="{{ route('app.consulta.lote.baixar.situacao', ['id' => $lote->id]) }}">
        <header class="chkTopo">
            <div class="chkTitulo">
                <p class="rot">Pedida em {{ $lote->created_at?->setTimezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') }}</p>
                <h2>{{ $titulo }}</h2>
            </div>
            <dl class="chkValores">
                <div><dt>Cobrado</dt><dd>{{ $reais($cobrado) }}</dd></div>
                <div><dt>Devolvido</dt><dd>{{ $reais($devolvido) }}</dd></div>
            </dl>
            @if($laudo)
                <a class="odBotao principal chkLaudo" href="{{ route('app.consulta.lote.baixar', ['id' => $lote->id]) }}" data-laudo>
                    <span data-icon="download"></span>{{ $quantidade === 1 ? 'Baixar o Laudo' : 'Baixar os Laudos' }}
                </a>
            @else
                <button type="button" class="odBotao principal chkLaudo" disabled title="O laudo sai quando todas as empresas estiverem prontas">
                    <span data-icon="download"></span>{{ $aberto ? 'Laudo ao Terminar' : 'Sem Laudo' }}
                </button>
            @endif
        </header>
        <p class="chkAviso" role="status" hidden></p>

        <div class="chkContadores">
            @foreach($contadores as $estado => $rotulo)
                <div class="chkContador" data-tom="{{ $contagem[$estado] > 0 ? \App\Support\Kyc\ChecagemDoLote::ESTADOS[$estado][1] : 'falta' }}">
                    {{-- No celular o rótulo divide a linha com o vizinho: só o estado. --}}
                    <p class="rot" @if($estado === 'incompleta') data-curto="Incompleta" @endif><span>{{ $rotulo }}</span></p>
                    <p class="chkNumero">{{ $contagem[$estado] }}</p>
                </div>
            @endforeach
        </div>

        <div class="chkCorpo">
            <nav class="chkLista" aria-label="Empresas">
                @foreach($empresas as $empresa)
                    @php [$selo, $tom] = \App\Support\Kyc\ChecagemDoLote::ESTADOS[$empresa['estado']]; @endphp
                    <a class="chkItem" href="{{ $endereco($empresa) }}" data-empresa="{{ $empresa['chave'] }}"
                        @if($escolhida && $escolhida['chave'] === $empresa['chave']) aria-current="true" @endif>
                        <span class="chkQuem">
                            <span class="dado" title="{{ $empresa['nome'] }}">{{ $empresa['nome'] }}</span>
                            <span class="rot">{{ $empresa['cnpj'] }}</span>
                        </span>
                        <x-estudio.selo :estado="$tom" :texto="$selo" />
                    </a>
                @endforeach
                @if($aberto && $quantidade > count($empresas))
                    <p class="chkResto rot">Mais {{ $quantidade - count($empresas) }} na Fila</p>
                @endif
            </nav>

            <section class="chkDetalhe" aria-live="polite" aria-label="Empresa Escolhida">
                @if($escolhida)
                    @php [$selo, $tom] = \App\Support\Kyc\ChecagemDoLote::ESTADOS[$escolhida['estado']]; @endphp
                    <div class="chkEmpresa">
                        <div class="chkQuem">
                            <p class="rot">{{ $escolhida['cnpj'] }}</p>
                            <h3 title="{{ $escolhida['nome'] }}">{{ $escolhida['nome'] }}</h3>
                        </div>
                        <x-estudio.selo :estado="$tom" :texto="$selo" />
                    </div>
                    <dl class="chkFatos">
                        <div class="chkFato"><dt>Resultado</dt><dd>{{ $escolhida['fato'] }}</dd></div>
                        @if($escolhida['tempo'])<div><dt>Tempo</dt><dd>{{ $escolhida['tempo'] }}</dd></div>@endif
                        @if($porEmpresa !== null)<div><dt>Cobrado</dt><dd>{{ $reais($porEmpresa) }}</dd></div>@endif
                    </dl>
                    <ul class="chkBlocos">
                        @foreach($escolhida['blocos'] as $bloco)
                            <li>
                                <span class="relIco cinza" data-icon="{{ $bloco['chave'] === 'dividas' ? 'banco' : $bloco['chave'] }}"></span>
                                <div class="chkBloco">
                                    <p class="rot">{{ $bloco['rotulo'] }}</p>
                                    <p class="dado" title="{{ $bloco['dado'] }}">{{ $bloco['dado'] }}</p>
                                    @foreach($bloco['itens'] as [$item, $detalhe])
                                        <div class="chkItemBloco">
                                            <p title="{{ $item }}">{{ $item }}</p>
                                            <p class="rot" title="{{ $detalhe }}">{{ $detalhe }}</p>
                                        </div>
                                    @endforeach
                                </div>
                                <x-estudio.selo :estado="$bloco['tom']" :texto="$bloco['selo']" />
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="empty"><h3>Preparando o Resultado</h3></div>
                @endif
            </section>
        </div>
    </div>
@endsection
