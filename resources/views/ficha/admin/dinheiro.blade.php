@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminDinheiroFicha;
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Ficha\AreaFicha;
    use Carbon\CarbonImmutable;

    $escala = max(1, $dias->max(fn ($dia) => abs($dia['nosso']) + $dia['cartorio']));
    $indicadores = [
        ['Recebido', $totais['recebido'], AreaFicha::brl($totais['pix']).' em Pix e '.AreaFicha::brl($totais['planos']).' em planos'],
        ['Emolumento', $totais['cartorio'], 'Dos pedidos pagos, repassado aos cartórios'],
        ['Devolvido', $totais['devolvido'], 'Devoluções ao saldo'],
        ['Fica com a gente', $totais['nosso'], 'Estimado após cartório e devoluções'],
    ];
@endphp

@section('conteudo')
    <header class="a-cab">
        <h1>Dinheiro</h1>
        <a class="a-btn a-btn--linha" href="{{ route('ficha.admin.margens') }}">Simular margens</a>
        <form class="a-admin-periodo" method="get" action="{{ route('ficha.admin.dinheiro') }}">
            <label class="a-campo">Período
                <select name="periodo">
                    @foreach (AdminDinheiroFicha::PERIODOS as $chave => $texto)
                        <option value="{{ $chave }}" @selected($periodo === (string) $chave)>{{ $texto }}</option>
                    @endforeach
                </select>
            </label>
            <button class="a-btn" type="submit">Aplicar</button>
        </form>
    </header>

    <dl class="a-admin-indicadores" aria-label="Totais do período">
        @foreach ($indicadores as [$titulo, $valor, $descricao])
            <div class="a-admin-caixa">
                <dt>{{ $titulo }}</dt>
                <dd><strong>{{ AreaFicha::brl($valor) }}</strong><span>{{ $descricao }}</span></dd>
            </div>
        @endforeach
    </dl>

    <section class="a-admin-bloco" aria-labelledby="dinheiro-dias">
        <h2 id="dinheiro-dias">Por dia</h2>
        <div class="a-admin-caixa">
            <p class="a-fina">{{ $inicio->format('d/m/Y') }} a {{ $fim->subDay()->format('d/m/Y') }}, horário de São Paulo</p>
            @if ($dias->isEmpty())
                <p>Nenhum movimento no período.</p>
            @else
                <div class="a-dinheiro-legenda">
                    <span><i class="a-dinheiro-nosso" aria-hidden="true"></i> Nosso estimado</span>
                    <span><i class="a-dinheiro-cartorio" aria-hidden="true"></i> Emolumento</span>
                    @if ($dias->contains(fn ($dia) => $dia['nosso'] < 0))
                        <span><i class="a-dinheiro-negativo" aria-hidden="true"></i> Nosso negativo</span>
                    @endif
                </div>
                <ul class="a-dinheiro-barras">
                    @foreach ($dias as $data => $dia)
                        <li>
                            <time datetime="{{ $data }}">{{ CarbonImmutable::parse($data)->format('d/m') }}</time>
                            <div class="a-dinheiro-barra" aria-hidden="true">
                                <span class="{{ $dia['nosso'] < 0 ? 'a-dinheiro-negativo' : 'a-dinheiro-nosso' }}" style="width: {{ 100 * abs($dia['nosso']) / $escala }}%"></span>
                                <span class="a-dinheiro-cartorio" style="width: {{ 100 * $dia['cartorio'] / $escala }}%"></span>
                            </div>
                            <span class="a-sr">Nosso estimado</span><strong>{{ AreaFicha::brl($dia['nosso']) }}</strong>
                            <span class="a-sr">Cartório {{ AreaFicha::brl($dia['cartorio']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="a-admin-bloco" aria-labelledby="dinheiro-produtos">
        <h2 id="dinheiro-produtos">Por produto</h2>
        @if ($produtos->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum movimento de pedidos no período.</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela">
                <table>
                    <thead><tr>
                        <th scope="col">Produto</th>
                        <th scope="col">Pedidos pagos</th>
                        <th scope="col">Recebido em Pix</th>
                        <th scope="col">Emolumento</th>
                        <th scope="col">Nosso estimado</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($produtos as $produto => $linha)
                            <tr>
                                <th scope="row">{{ AdminPedidosFicha::produto($produto) }}</th>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pedidos pagos</span>{{ $linha['pedidos'] }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Recebido em Pix</span>{{ AreaFicha::brl($linha['pix']) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Emolumento</span>{{ AreaFicha::brl($linha['cartorio']) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Nosso estimado</span>{{ AreaFicha::brl($linha['nosso']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="a-fina a-origem-criterio">Por produto, o estimado usa os Pix dos pedidos e desconta cartório e devoluções. A receita dos planos aparece no total do período.</p>
        @endif
    </section>

    <section class="a-admin-bloco a-admin-caixa" aria-labelledby="dinheiro-saldo">
        <h2 id="dinheiro-saldo">Saldo parado nos clientes</h2>
        <p><strong>{{ AreaFicha::brl((float) $saldo->total) }}</strong></p>
        <p class="a-fina">Dinheiro {{ AreaFicha::brl((float) $saldo->total - (float) $saldo->plano) }} · Crédito de plano {{ AreaFicha::brl((float) $saldo->plano) }}</p>
    </section>
@endsection
