@include('reports.relatorio._secao', ['numero' => $numeroTerra, 'titulo' => $modo === 'terra' ? 'A terra' : \App\Services\Relatorios\PedidoRelatorioImovel::rotulo($modo), 'icone' => 'mapa'])
<p><strong>Matrícula {{ $imovel['matricula'] }}</strong> · {{ $imovel['municipio'] }}/{{ $imovel['uf'] }} · {{ $imovel['cartorio'] }}º RI</p>
<p><strong>CAR</strong> {{ $terra['mapa']['car'] ?? data_get($pedido->composicao, 'opcoes.car') }}</p>
@php
    $mapa = $terra['mapa'];
    $desenho = \App\Support\Reports\LaudoImovel::desenhoTerra($mapa);
    $parcelas = $mapa['temas']['sigef']['itens'] ?? [];
@endphp
@if($desenho)
    <img src="{{ $desenho }}" alt="Contorno do CAR com manchas de desmatamento" style="width:132mm;height:62mm;">
    <p class="nota">Contorno do CAR em verde. As manchas em laranja mostram o desmatamento registrado pelo PRODES a partir de 2009.</p>
@elseif($mapa === null)
    <p>O mapa deste CAR não ficou disponível.</p>
@endif
@if(isset($mapa['area_ha']))
    <p>Área do mapa {{ number_format($mapa['area_ha'], 2, ',', '.') }} ha.</p>
@endif
@if(!empty($mapa['parcial']))
    <p class="nota">Parte das camadas do mapa não pôde ser consultada.</p>
@endif

<h3>Pontos de atenção</h3>
@if($semaforo['gatilhos'] === [])
    <p>{{ $semaforo['texto'] }}</p>
@else
    @foreach($semaforo['gatilhos'] as $gatilho)
        <p>{!! $pilula($gatilho['cor'], $gatilho['cor'] === 'vermelho' ? 'Grave' : 'Atenção') !!} {{ $gatilho['texto'] }}</p>
    @endforeach
@endif

@if($parcelas !== [])
    <h3>Parcelas certificadas no SIGEF</h3>
    <table class="table">
        <thead><tr><th style="width:40%">Parcela</th><th style="width:18%">Matrícula</th><th>Cartório</th></tr></thead>
        <tbody>
        @foreach($parcelas as $parcela)
            <tr>
                <td>{{ $parcela['nome'] ?? $parcela['codigo_parcela'] ?? 'Sem identificação' }}</td>
                <td>{{ $parcela['matricula'] ?? 'Não informada' }}</td>
                <td>
                    {{ $parcela['cartorio']['nome'] ?? 'Cartório não identificado' }}
                    @if(isset($parcela['cartorio']['cidade']))
                        <br><span class="nota">
                            {{ $parcela['cartorio']['cidade'] }}/{{ $parcela['cartorio']['uf'] }}
                            @if(isset($parcela['cartorio']['cartorio']))
                                · {{ $parcela['cartorio']['cartorio'] }}º RI
                            @endif
                        </span>
                    @endif
                    @if(!empty($parcela['cns']))<br><span class="nota">CNS {{ $parcela['cartorio']['cns'] ?? $parcela['cns'] }}</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h3>Papéis do imóvel</h3>
<table class="table">
    <thead><tr><th style="width:24%">Documento</th><th>Situação</th></tr></thead>
    <tbody>
    @foreach($terra['papeis'] as $chave => $papelRural)
        <tr><td>{{ $chave === 'ccir' ? 'CCIR' : 'CAFIR / ITR' }}</td><td>{{ $papelRural['texto'] }}</td></tr>
    @endforeach
    </tbody>
</table>

<h3>{{ $modo === 'terra' ? 'Sete perguntas sobre a compra' : 'Perguntas sobre o imóvel' }}</h3>
<table class="table">
    <thead><tr><th style="width:37%">Pergunta</th><th>O que encontramos</th></tr></thead>
    <tbody>
    @foreach($terra['perguntas'] as $pergunta)
        <tr>
            <td><strong>{{ $pergunta['pergunta'] }}</strong></td>
            <td>
                {!! $pilula($pergunta['cor'], \App\Support\Reports\LaudoImovel::CORES[$pergunta['cor']]['rotulo']) !!}
                {{ $pergunta['resposta'] }}
                @if($pergunta['significa'])<br><span class="nota">{{ $pergunta['significa'] }}</span>@endif
                <br><span class="nota">{{ $pergunta['fonte'] }}</span>
                @if($pergunta['trecho'])
                    <br><span class="nota">{{ \App\Support\Reports\LaudoImovel::trechoTerra($pergunta['trecho']) }}</span>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
