{{--
    Gaveta larga do comparativo de economia por plano (`?gaveta=comparativo&dias=&user=`). Só é
    calculada quando pedida, porque percorre as consultas do período. Mesmo conteúdo da tela
    /app/admin/comparativo-planos. Recebe o retorno de AdminComparativoPlanosController::dados().
--}}
@use('App\Support\Dinheiro')
@php
    $sel = $selecionado;
@endphp
@component('admin.partials.gaveta', ['id' => 'comparativo', 'parametros' => ['dias', 'user'], 'titulo' => 'Comparar Planos', 'icone' => 'estrela', 'larga' => true])
    <p class="adm-nota">Quanto cada cliente pagaria em cada plano pelas consultas que realmente fez, com os preços de hoje. O cartão é o que o cliente veria.</p>
    <nav class="adm-filtros odPilulas" aria-label="Período">
        @foreach ($periodos as $p)
            <a class="odPilula" href="{{ route('app.admin.ofertas', ['gaveta' => 'comparativo', 'dias' => $p]) }}" @if ($p === $dias) aria-current="page" @endif>{{ $p }} dias</a>
        @endforeach
    </nav>

    @if ($sel)
        @php
            $r = $sel['r'];
            $m = $r['melhor'];
        @endphp
        <section class="bloco">
            <div class="bt">
                <h2>Como {{ $sel['user']->name }} veria</h2>
                <span class="chip {{ $sel['mostraria'] ? 'ok' : 'at' }}">{{ $sel['mostraria'] ? 'O cartão apareceria' : 'O cartão não apareceria' }}</span>
            </div>
            <div class="ln">
                <div class="tx">
                    <span class="rt">Plano Atual: {{ $r['plano_atual'] }}.
                        @unless ($sel['mostraria'])
                            Só aparece para quem não assina e economiza ao menos {{ Dinheiro::brl($minimoReais) }} e {{ (int) $minimoPct }}%.
                        @endunless
                    </span>
                </div>
            </div>
            @if ($m)
                <div class="ln">
                    <div class="tx">
                        <span class="rt">Nos últimos {{ $r['dias'] }} dias, {{ $r['consultas'] }} consultas. No Gratuito custam {{ Dinheiro::brl($r['gasto_gratuito']) }}; no {{ $m['nome'] }}, {{ Dinheiro::brl($m['total']) }} já com a mensalidade.</span>
                    </div>
                    <span class="adm-valor">Economia de {{ Dinheiro::brl($m['economia']) }}</span>
                </div>
                <div class="adm-tabela-rolagem">
                    <table class="adm-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Plano</th>
                                <th scope="col">Mensalidade</th>
                                <th scope="col">Consultas Além da Cota</th>
                                <th scope="col">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Gratuito, hoje</td>
                                <td>{{ Dinheiro::brl(0) }}</td>
                                <td>{{ Dinheiro::brl($r['gasto_gratuito']) }}</td>
                                <td>{{ Dinheiro::brl($r['gasto_gratuito']) }}</td>
                            </tr>
                            @foreach ($r['planos'] as $p)
                                <tr>
                                    <td>
                                        {{ $p['nome'] }}
                                        @if ($p['codigo'] === $m['codigo'])
                                            <span class="chip ok">Mais Barato</span>
                                        @endif
                                    </td>
                                    <td>{{ Dinheiro::brl($p['mensalidade']) }}</td>
                                    <td>{{ Dinheiro::brl($p['consultas']) }}</td>
                                    <td>{{ Dinheiro::brl($p['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="ln">
                    <span class="rt">Para o uso deste cliente, continuar no plano atual é o mais barato. Nenhum cartão seria mostrado.</span>
                </div>
            @endif
            <div class="ln">
                <span class="rt">Ele pagou de fato {{ Dinheiro::brl($r['pago_no_periodo']) }} no período, com preços antigos e saldo de bônus. A conta acima usa os preços de hoje e deixa de fora certidões de cartório.</span>
            </div>
        </section>
    @endif

    <section class="bloco">
        <div class="bt">
            <h2>Clientes por Economia Possível</h2>
        </div>
        @forelse ($clientes as $c)
            @php
                $mm = $c['r']['melhor'];
            @endphp
            <a class="ln ln-botao" href="{{ route('app.admin.ofertas', ['gaveta' => 'comparativo', 'dias' => $dias, 'user' => $c['user']->id]) }}" @if ($sel && $sel['user']->id === $c['user']->id) aria-current="true" @endif>
                <span class="tx">
                    <span class="dd">{{ $c['user']->name }}</span>
                    <span class="rt">{{ $c['r']['plano_atual'] }}, {{ $c['r']['consultas'] }} consultas, {{ Dinheiro::brl($c['r']['gasto_gratuito']) }} no Gratuito{{ $mm ? ', melhor no '.$mm['nome'] : '' }}</span>
                </span>
                <span class="adm-selo">
                    @if ($c['mostraria'])
                        <span class="chip ok">Apareceria</span>
                    @endif
                </span>
                <span class="adm-valor">{{ $mm ? Dinheiro::brl($mm['economia']) : '-' }}</span>
            </a>
        @empty
            <p class="vazio">Nenhum cliente fez consultas nos últimos {{ $dias }} dias.</p>
        @endforelse
    </section>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Fechar</button>
    @endslot
@endcomponent
