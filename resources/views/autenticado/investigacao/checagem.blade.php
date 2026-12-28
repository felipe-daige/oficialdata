@php
    $titulo = 'Checagem de '.$quantidade.($quantidade === 1 ? ' Empresa' : ' Empresas');
    $reais = fn (float $valor) => 'R$ '.number_format($valor, 2, ',', '.');
    // Lucide, num só traço. Ícone de bloco é detalhe: quadrado cinza.
    $icones = [
        'cadastro' => 'M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18ZM6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M10 6h4M10 10h4M10 14h4',
        'dividas' => 'M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2l8 5H4Z',
        'cobrancas' => 'M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1ZM16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11',
        'trabalhista' => 'M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2',
        'processos' => 'm16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM2 16l3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM7 21h10M12 3v18M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2',
    ];
    $svg = fn (string $chave) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.$icones[$chave].'"/></svg>';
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
                <div class="chkContador" data-tom="{{ $contagem[$estado] > 0 ? \App\Support\Kyc\ChecagemDoLote::ESTADOS[$estado][1] : 'cz' }}">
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
                        <span class="selo {{ $tom }}">{{ $selo }}</span>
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
                        <span class="selo grande {{ $tom }}">{{ $selo }}</span>
                    </div>
                    <dl class="chkFatos">
                        <div class="chkFato"><dt>Resultado</dt><dd>{{ $escolhida['fato'] }}</dd></div>
                        @if($escolhida['tempo'])<div><dt>Tempo</dt><dd>{{ $escolhida['tempo'] }}</dd></div>@endif
                        @if($porEmpresa !== null)<div><dt>Cobrado</dt><dd>{{ $reais($porEmpresa) }}</dd></div>@endif
                    </dl>
                    <ul class="chkBlocos">
                        @foreach($escolhida['blocos'] as $bloco)
                            <li>
                                <span class="relIco cinza">{!! $svg($bloco['chave']) !!}</span>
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
                                <span class="selo {{ $bloco['tom'] }}">{{ $bloco['selo'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="empty"><h3>Preparando a Checagem</h3></div>
                @endif
            </section>
        </div>
    </div>
@endsection
