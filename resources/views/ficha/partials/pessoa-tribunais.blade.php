{{--
    Onde procuramos processos, uma casa por tribunal (App\Support\Ficha\TribunaisDaPessoa). A conta em cima, as casas por
    Justiça, quem não respondeu com o botão de repetir, e a lista por grau recolhida.
--}}
@php
    $palavra = ['consta' => 'com processo', 'ok' => 'sem processo', 'parcial' => 'respondeu em parte', 'sem' => 'não respondeu'];
    $marca = ['consta' => '✕', 'ok' => '✓', 'parcial' => '!', 'sem' => '!'];
    $n = $tr['conta'];
    $calados = count($tr['calados']);
@endphp
<div class="pp-trib">
    <p class="pp-trib__conta">
        <strong>{{ $tr['total'] === 1 ? '1 tribunal consultado' : $tr['total'].' tribunais consultados' }}</strong>
        @if ($n['consta'] > 0)<span class="pp-trib__pilula pp-trib--consta">{{ $n['consta'] }} com processo</span>@endif
        @if ($n['ok'] > 0)<span class="pp-trib__pilula pp-trib--ok">{{ $n['ok'] }} sem processo</span>@endif
        @if ($n['parcial'] > 0)<span class="pp-trib__pilula pp-trib--parcial">{{ $n['parcial'] }} em parte</span>@endif
        @if ($n['sem'] > 0)<span class="pp-trib__pilula pp-trib--sem">{{ $n['sem'] }} sem resposta</span>@endif
    </p>
    @if ($tr['total'] > 3)
        <div class="pp-trib__grupos">
            @foreach ($tr['grupos'] as $g)
                <section>
                    <h3>{{ $g['nome'] }} <span>{{ count($g['tribunais']) }}</span></h3>
                    <ul>
                        @foreach ($g['tribunais'] as $x)
                            <li class="pp-trib__casa pp-trib--{{ $x['estado'] }}" title="{{ $x['sigla'] }}, {{ $x['nome'] }}: {{ $palavra[$x['estado']] }}"><span aria-hidden="true">{{ $x['curto'] }}</span>@if ($x['n'] > 0)<b aria-hidden="true">{{ $x['n'] }}</b>@endif<span class="a-sr">{{ $x['sigla'] }}: {{ $palavra[$x['estado']] }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
    @if ($calados > 0)
        <div class="pp-trib__calados">
            <p><strong>{{ $calados === 1 ? '1 tribunal não respondeu' : $calados.' tribunais não responderam' }} por inteiro.</strong> {{ implode(', ', $tr['calados']) }}. Não quer dizer que há processo.</p>
            @if ($deNovo)<a class="pp-acao" href="{{ $deNovo['url'] }}" data-relatorio data-titulo="{{ $deNovo['nome'] }}">Consultar de novo</a>@endif
        </div>
    @endif
    <details class="pp-recolhe" @if ($tr['total'] <= 3) open @endif>
        <summary>Ver tribunal por tribunal</summary>
        <div class="pp-trib__lista">
            @foreach ($tr['grupos'] as $g)
                <table>
                    <caption>{{ $g['nome'] }}</caption>
                    <thead><tr><th scope="col">Tribunal</th><th scope="col">1º grau</th><th scope="col">2º grau</th></tr></thead>
                    <tbody>
                        @foreach ($g['tribunais'] as $x)
                            <tr><th scope="row"><div class="pp-fonte__nome">
                                @include('ficha.partials.orgaos', ['logos' => \App\Support\Ficha\OrgaosFicha::logos([strtolower($x['sigla'])]), 'tam' => 'p'])
                                <div>{{ $x['sigla'] }}@if (! str_contains($x['nome'], 'Região') && $x['nome'] !== $x['sigla'])<span>{{ $x['nome'] }}</span>@endif</div>
                            </div></th>@foreach (['grau1', 'grau2'] as $grau)<td class="pp-trib--{{ $x[$grau] ?? 'nada' }}">@if ($x[$grau] !== null)<span aria-hidden="true">{{ $marca[$x[$grau]] }}</span><span class="a-sr">{{ $palavra[$x[$grau]] }}</span>@else<span class="a-sr">não consultado</span><span aria-hidden="true">–</span>@endif</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            @endforeach
        </div>
        <p class="a-fina">✓ sem processo · ! não respondeu ou respondeu em parte · ✕ com processo · – não consultado neste grau</p>
    </details>
</div>
