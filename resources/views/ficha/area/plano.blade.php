@extends('ficha.layout', ['area' => 'plano'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $brl = fn (float $v) => AreaFicha::brl($v);
    $data = fn ($d) => $d?->timezone(AreaFicha::FUSO)->format('d/m/Y');
    $resumo = $p['resumo'];
    $plano = $p['plano'];
    // Plano e crédito (desenho de 10/12/2026): o crédito grande numa faixa escura, a barra do que sobra e o que
    // ele ainda paga em fichas; desconto, usuários e renovação em selos; o extrato em lista com ícone.
    $mensal = $plano ? (float) $plano->creditos_inclusos : 0.0;
    $barra = $mensal > 0 ? (int) round(min(1, max(0, $resumo['credito']) / $mensal) * 100) : 0;
    $dar = array_values(array_filter([['casa', $p['comprar'], 'Posso comprar?'], ['chave', $p['anunciar'], 'Pronto para anunciar']], fn (array $d) => $d[1] > 0));
    $usuarios = $plano ? (int) $plano->assentos_inclusos : 0;
@endphp

@section('conteudo')
    <div class="a-cab"><h1>Plano e crédito</h1></div>
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    @if ($dono)
        <p class="a-aviso">O plano é do dono da conta, {{ $dono->email }}. Os seus pedidos usam o crédito e o saldo da conta. Assinar, trocar e cancelar o plano fica com o dono.</p>
    @endif

    @if ($plano || $resumo['credito'] > 0)
        <section class="a-plano-hero" aria-labelledby="a-plano-titulo">
            <div class="a-plano-hero__principal">
                <h2 class="a-rotulo a-rotulo--limao" id="a-plano-titulo">{{ $plano ? 'Plano '.$plano->nome : 'Crédito' }}</h2>
                <p class="a-plano-hero__valor"><strong>{{ $brl($resumo['credito']) }}</strong><span>de crédito para usar</span></p>
                @if ($plano)
                    <span class="a-plano-hero__barra" role="img" aria-label="Restam {{ $barra }}% do crédito do mês"><span style="width: {{ $barra }}%"></span></span>
                @endif
                @if ($resumo['credito'] > 0 && $resumo['credito_vence'])
                    <p class="a-plano-hero__nota">@if ($p['inicioRegua'])O mês começou com {{ $brl($p['inicioRegua']) }}. @endif O que restar vence em {{ $data($resumo['credito_vence']) }}.</p>
                @elseif ($plano && $resumo['credito'] <= 0)
                    <p class="a-plano-hero__nota">O crédito do mês acabou. Seus pedidos continuam com o desconto do plano.</p>
                @endif
                @if ($plano)
                    <ul class="a-plano-hero__selos">
                        <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ $p['desconto'] }}% em todo pedido</li>
                        <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</li>
                        @if ($resumo['renova_em'])<li>@include('ficha.partials.icone', ['nome' => 'relogio']){{ $resumo['cancelando'] ? 'Termina em' : 'Renova em' }} {{ $data($resumo['renova_em']) }}</li>@endif
                    </ul>
                @endif
            </div>
            @if ($dar !== [])
                <div class="a-plano-hero__dar">
                    <p>O crédito dá para</p>
                    <ul>
                        @foreach ($dar as [$icone, $n, $nome])
                            <li><span>@include('ficha.partials.icone', ['nome' => $icone])</span><strong>{{ $n }}×</strong><em>{{ $nome }}</em></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @if (! $plano && ! $dono)
        <section class="a-sem-plano" aria-labelledby="a-sem-plano-titulo">
            <div class="a-sem-plano__faixa">
                <h2 id="a-sem-plano-titulo">Pague menos por relatório</h2>
                <p>Receba mais crédito do que paga. O desconto em cada pedido continua mesmo quando o crédito acaba.</p>
            </div>
            @if ($planos->isNotEmpty())
                @php
                    $tipos = ['pronto-para-anunciar' => 'Pronto para anunciar', 'posso-comprar' => 'Posso comprar?', 'imoveis-da-pessoa' => 'Imóveis da pessoa'];
                @endphp
                <fieldset class="a-simulador">
                    <legend>Quantos relatórios o crédito do mês cobre?</legend>
                    @foreach ($tipos as $slug => $nome)
                        <label><input type="radio" name="relatorio" value="{{ $slug }}" @checked($loop->first)> {{ $nome }}</label>
                    @endforeach
                </fieldset>
                <ul class="a-planos-area">
                    @foreach ($planos as $opcao)
                        @php
                            $preco = $opcao->preco_mensal_centavos / 100;
                            $credito = (float) $opcao->creditos_inclusos;
                            $vagas = (int) $opcao->assentos_inclusos;
                            $desconto = (int) ($opcao->margemRelatorios()['valor'] ?? 0);
                            $equivalente = $credito / max(0.01, 1 - $desconto / 100);
                            $economia = $equivalente > 0 ? floor(100 * (1 - $preco / $equivalente)) : 0;
                            $destaque = $opcao->codigo === 'ficha_corretor';
                        @endphp
                        <li @class(['a-recomendado' => $destaque])>
                            @if ($economia > 0)
                                <strong class="a-economia">Economize até {{ $economia }}%</strong>
                            @endif
                            <h3>{{ $opcao->nome }}</h3>
                            <p class="a-preco"><strong>{{ PrecosVitrine::brl($preco) }}</strong> /mês</p>
                            <p class="a-fina">Equivale a {{ PrecosVitrine::brl($equivalente) }} no avulso</p>
                            <div class="a-credito-mes">
                                <strong>{{ PrecosVitrine::brl($credito) }} em crédito</strong>
                                @if ($credito > $preco)<span>+{{ PrecosVitrine::brl($credito - $preco) }} extras por mês</span>@endif
                            </div>
                            @foreach ($tipos as $slug => $nome)
                                @php($n = PrecosVitrine::quantidade($credito, $p['bases'][$slug], $desconto))
                                <p data-rende="{{ $slug }}"><strong>{{ $n }} {{ $n === 1 ? 'relatório' : 'relatórios' }}</strong> {{ $nome }}</p>
                            @endforeach
                            <ul>
                                <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ $desconto }}% de desconto</li>
                                <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $vagas }} {{ $vagas === 1 ? 'usuário' : 'usuários' }}</li>
                            </ul>
                            <a class="a-btn" href="{{ MarcaFicha::url('/app/planos?plano='.$opcao->codigo) }}">Assinar {{ $opcao->nome }}</a>
                        </li>
                    @endforeach
                </ul>
                <p class="a-fina">Economia estimada com uso integral do crédito em relatórios com desconto. A simulação considera apenas o tipo escolhido. Cartório e adicionais à parte.</p>
                <p class="a-fina">O crédito que sobrar vale até o fim do próximo ciclo. Cancele quando quiser.</p>
            @else
                <a class="a-btn" href="{{ MarcaFicha::url('/app/planos') }}">Ver os planos</a>
            @endif
        </section>
    @endif

    <div class="a-plano-linha">
        <section class="a-saldo-cartao">
            <span class="a-saldo-cartao__icone">@include('ficha.partials.icone', ['nome' => 'dinheiro'])</span>
            <div><h2>Saldo da conta</h2><p class="a-quantia">{{ $brl($resumo['saldo']) }}</p><p class="a-fina">Paga o emolumento do cartório. Se faltar, a diferença vai no Pix do pedido.</p></div>
        </section>
        @if ($plano && ! $dono)
            <section class="a-plano-acoes">
                @unless ($resumo['cancelando'])
                    <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/planos') }}">@include('ficha.partials.icone', ['nome' => 'cartao'])Trocar de plano</a>
                    <details class="a-mais">
                        <summary>Cancelar a assinatura</summary>
                        <p>Nada mais é cobrado. O plano e o crédito seguem até {{ $data($resumo['renova_em']) ?? 'o fim do mês já pago' }}.</p>
                        <form method="POST" action="{{ MarcaFicha::url('/app/plano/cancelar') }}">@csrf<button class="a-btn a-btn--linha" type="submit">Confirmar o cancelamento</button></form>
                    </details>
                @else
                    <p class="a-fina">Assinatura cancelada. O plano e o crédito seguem até {{ $data($resumo['renova_em']) }}.</p>
                @endunless
            </section>
        @endif
    </div>

    @if ($p['pedacos']->isNotEmpty())
        <section class="a-regua">
            <h2>Uso do crédito neste mês</h2>
            <div class="a-regua__barra" role="group" aria-label="Como o crédito do mês foi usado">
                @foreach ($p['pedacos'] as $m)
                    <button type="button" style="flex-grow: {{ -$m['credito'] }}" aria-pressed="false" data-mov="{{ $m['id'] }}"><strong>{{ $m['curto'] ?? $m['oque'] }}</strong><span>{{ $brl(-$m['credito']) }}</span></button>
                @endforeach
                @if ($resumo['credito'] > 0)<p style="flex-grow: {{ $resumo['credito'] }}"><strong>Restam</strong><span>{{ $brl($resumo['credito']) }}</span></p>@endif
            </div>
        </section>
    @endif

    <section class="a-extrato">
        <h2 class="a-rotulo">Extrato da conta</h2>
        @if ($p['movimentos']->isEmpty())
            <p class="a-extrato__vazio">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum movimento ainda. Cada pedido, crédito e Pix aparece aqui.</p>
        @else
            <ul class="a-extrato__lista">
                @foreach ($p['movimentos'] as $m)
                    @php($entra = ($m['credito'] + $m['saldo']) > 0)
                    <li data-mov="{{ $m['id'] }}" data-sel="false">
                        <span class="a-extrato__icone" data-entra="{{ $entra ? 'sim' : 'nao' }}">@include('ficha.partials.icone', ['nome' => $entra ? 'mais' : 'recibo'])</span>
                        <span class="a-extrato__oque"><strong>{{ $m['oque'] }}</strong><span>{{ $m['data'] }}</span></span>
                        <span class="a-extrato__valores">
                            @if (AreaFicha::sinal($m['credito']) !== '')<span data-entra="{{ $m['credito'] > 0 ? 'sim' : 'nao' }}"><small>Crédito</small>{{ AreaFicha::sinal($m['credito']) }}</span>@endif
                            @if (AreaFicha::sinal($m['saldo']) !== '')<span data-entra="{{ $m['saldo'] > 0 ? 'sim' : 'nao' }}"><small>Saldo</small>{{ AreaFicha::sinal($m['saldo']) }}</span>@endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
