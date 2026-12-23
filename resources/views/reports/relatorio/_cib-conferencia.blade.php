{{-- CIB × matrícula (22/12/2026): o cadastro da prefeitura, que chega pela Receita, comparado com a matrícula lida.
     Itens e textos: App\Services\Relatorios\ConferenciaCib. Rótulo em cima, valor embaixo. Sem travessão. --}}
@php
    $cibCores = \App\Support\Reports\LaudoImovel::CORES;
    $cibPilula = ['verde' => ['verde', 'Confere'], 'amarelo' => ['amarelo', 'Acertar'], 'cinza' => ['cinza', 'Sem dado']];
@endphp
{{-- O número vem do pai: `++$n` aqui dentro não voltaria para a contagem das seções seguintes. --}}
@include('reports.relatorio._secao', ['numero' => $numero, 'titulo' => 'CIB do imóvel e matrícula', 'icone' => 'casa'])
@if($cib !== null)
<table class="table"><thead><tr><th style="width:25%">CIB</th><th style="width:25%">Inscrição do IPTU</th><th style="width:20%">Situação</th><th style="width:30%">Origem</th></tr></thead><tbody>
    <tr><td class="mono">{{ $cib['cib'] ?? '-' }}</td><td class="mono">{{ $cib['inscricao_imobiliaria'] ?? '-' }}</td><td>{{ $cib['situacao'] ?? '-' }}</td><td>{{ $cib['origem_dados'] ?? 'Prefeitura, via Receita Federal' }}</td></tr>
</tbody></table>
<p class="nota">O CIB é o cadastro do imóvel na Receita Federal, com os dados que a prefeitura enviou. Ele não mostra o dono: quem é o dono vem da matrícula.</p>
@endif
@if(($conferenciaCib['itens'] ?? []) === [])
    <p>A consulta do CIB não respondeu. Consulte de novo mais tarde.</p>
@else
<table class="table"><thead><tr><th style="width:24%">Conferência</th><th style="width:26%">Prefeitura (CIB)</th><th style="width:26%">Cartório (matrícula)</th><th style="width:24%">Resultado</th></tr></thead><tbody>
@foreach($conferenciaCib['itens'] as $c)
    @php [$corPilula, $textoPilula] = $cibPilula[$c['cor']] ?? ['cinza', 'Sem dado']; @endphp
    <tr>
        <td><strong>{{ $c['rotulo'] }}</strong></td>
        <td>{{ $c['cib'] ?? '-' }}</td>
        <td>{{ $c['cartorio'] ?? '-' }}</td>
        <td><span class="pilula" style="background-color: {{ $cibCores[$corPilula]['fundo'] }}; color: {{ $cibCores[$corPilula]['texto'] }};">{{ $textoPilula }}</span></td>
    </tr>
    @if($c['cor'] !== 'verde')
    <tr><td colspan="4" class="nota">{{ $c['texto'] }}@if(! empty($c['acao'])) <strong>O que fazer:</strong> {{ $c['acao']['titulo'] }}. <strong>Onde:</strong> {{ $c['acao']['onde'] }}. <strong>Leve:</strong> {{ implode('; ', $c['acao']['leve']) }}.@endif</td></tr>
    @endif
@endforeach
</tbody></table>
@endif
