@php
    $corResumo = $parecer['hex'];
@endphp
@extends('reports.relatorio.layout')
@section('titulo', 'Relatório do inquilino')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')

@push('estilos')
@include('reports.relatorio._editorial-estilos')
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('rodape_identidade')
{{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" /> · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endsection
@section('conteudo')
@php
    $numeroSecao = 0;
@endphp
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $badge = fn ($s) => \App\Services\Relatorios\MontarRelatorio::badge((string) $s);
    $pf = $pedido->tipo_pessoa === 'PF';
@endphp
@include('reports.relatorio._editorial-abertura', ['edicao' => 'RELATÓRIO DO INQUILINO', 'nomeAbertura' => $nome ?: 'Nome não identificado', 'documentoAbertura' => ($pf ? 'CPF ' : 'CNPJ ').$documento, 'abrangenciaAbertura' => implode(', ', $ufs)])
@include('reports.relatorio._editorial-resultado', ['numero' => ++$numeroSecao, 'titulo' => 'Parecer para locação', 'resultadoCor' => $parecer['cor'], 'resultadoRotulo' => $parecer['rotulo']])
<div class="sintese-editorial">
    <p class="nota">Fonte: Consultas armazenadas de crédito, renda e bases oficiais. Emissão: {{ $emitidoEm }}. Cada resposta/ato mantém sua data nos detalhes.</p>
    @php
        $gruposGatilhos = \App\Support\Reports\SinteseFontesPdf::gatilhos($parecer['gatilhos']);
    @endphp
    @if($parecer['gatilhos'] === [])
        <p>Nenhum apontamento nas fontes consultadas, e a renda presumida cobre o aluguel.</p>
    @else
        @foreach(['apontamentos' => 'Apontamentos no recorte', 'pendencias' => 'Pendências de confirmação'] as $grupo => $tituloGrupo)
            @if($gruposGatilhos[$grupo])
                <h3>{{ $tituloGrupo }}</h3>
                @foreach($gruposGatilhos[$grupo] as $g)<p>{{ $g['cor'] === 'vermelho' ? 'Grave' : 'Atenção' }}: {{ $g['texto'] }}</p>@endforeach
            @endif
        @endforeach
    @endif
    @if($fiador !== null)
        @if($garantia)
        <h3>Sugestão de garantia</h3>
        <p><strong>{{ $garantia }}</strong></p>
        @endif
    @elseif($parecer['sugestao'])<p><strong>{{ $parecer['sugestao'] }}</strong></p>@endif
</div>

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Capacidade de pagamento'])
@if($pf)
@include('reports.relatorio._editorial-indicadores', ['indicadores' => [
    ['valor' => \App\Support\Reports\ValorMonetarioPdf::formatar($aluguel, true), 'rotulo' => 'Aluguel pretendido', 'nota' => 'Informado no pedido', 'largura' => 36],
    ['valor' => \App\Support\Reports\ValorMonetarioPdf::formatar($renda['valor_texto'] ?? null, true), 'rotulo' => 'Renda presumida', 'nota' => 'Estimativa da base', 'largura' => 40],
    ['valor' => $parecer['renda_multiplo'] !== null ? number_format($parecer['renda_multiplo'], 1, ',', '.').'×' : '-', 'rotulo' => 'Renda / aluguel', 'nota' => 'Referência: '.(int) config('relatorios.inquilino.renda_minima_multiplo', 3).'×', 'largura' => 24],
]])
<table class="table"><tbody>
@if(!empty($renda['familiar_texto']))<tr><td>Renda familiar presumida</td><td><span class="valor-monetario">{{ \App\Support\Reports\ValorMonetarioPdf::formatar($renda['familiar_texto']) }}</span></td></tr>@endif
<tr><td>Classe econômica</td><td>{{ $renda['classe'] ?? 'Não informada' }}</td></tr>
</tbody></table>
<p>Estimativa de bureau, não comprovação de renda, peça holerite, extrato ou declaração de imposto de renda.</p>
@else
<p>Aluguel pretendido: <span class="valor-monetario">{{ $brl($aluguel) }}</span>.</p>
<p>Para empresa não há renda presumida. Avalie faturamento pelos documentos contábeis e o capital social na identificação.</p>
@endif

@if($fiador !== null)
@include('reports.relatorio._inquilino-fiador', ['numeroSecao' => ++$numeroSecao])
@endif

<div @if(count($credito['registros']) <= 3)class="grupo-curto"@endif>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Crédito'])
@if(isset($creditoReunido))
    @include('reports.relatorio._credito-reunido', ['reunido' => $creditoReunido])
@else
@php([$rotuloCredito, $hexCredito] = $badge($credito['situacao']))
@include('reports.relatorio._editorial-credito-status', ['situacaoCredito' => $credito['situacao'], 'temRegistrosCredito' => !empty($credito['registros']), 'dataConsultaCredito' => $credito['em'] ?? null])
@if($credito['score'] !== null)
<p>Score {{ $credito['score'] }}@if($credito['faixa']) ({{ $credito['faixa'] }})@endif, estimativa da origem, não é decisão de crédito.</p>
@endif
@if($credito['mensagem'])<p>{{ $credito['mensagem'] }}</p>@endif
@if($credito['registros'] !== [])
<table class="table"><thead><tr><th>Credor</th><th>Débito em</th><th>Base</th><th class="right">Valor</th></tr></thead><tbody>
@foreach($credito['registros'] as $r)<tr><td>{{ $r['informante'] ?? '-' }}</td><td>{{ $r['data_debito'] ?? '-' }}</td><td>{{ trim(($r['praca'] ?? '').' '.($r['uf'] ?? '')) ?: '-' }}</td><td class="right">{{ $r['valor'] ?? '-' }}</td></tr>@endforeach
</tbody></table>
@endif
@endif
<p>Cheques sem fundo (CCF): {{ $ccf ? $badge($ccf['situacao'])[0] : 'não consultada, fonte fora do ar na origem' }}.</p>
@unless($pf)<p>Restrições da empresa e dos sócios: {{ $restricoesSocios ? $badge($restricoesSocios['situacao'])[0] : 'não consultada, fonte fora do ar na origem' }}.</p>@endunless

</div>
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Protestos e dívida ativa'])
<table class="table"><thead><tr><th>Fonte</th><th class="center">Resultado</th><th>Detalhe</th></tr></thead><tbody>
@forelse($dividas as $l)
@php([$r, $h] = $badge($l['situacao']))
<tr><td>{{ $l['rotulo'] }}</td><td class="center"><span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></td><td>{{ $l['bloco']['mensagem'] ?? $l['status_texto'] ?? '' }}</td></tr>
@if(!empty($l['bloco']['registros']) && $l['grupo'] === 'protesto')
@foreach(array_slice((array) $l['bloco']['registros'], 0, 20) as $p)<tr><td></td><td colspan="2">{{ $p['cartorio'] ?? '' }} {{ $p['data_protesto'] ?? $p['data'] ?? '' }} {{ $p['valor'] ?? '' }}</td></tr>@endforeach
@endif
@empty<tr><td colspan="3">Nenhuma fonte de protesto ou dívida consultada.</td></tr>@endforelse
</tbody></table>

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Histórico de locação na Justiça'])
<p>Ações de despejo, cobrança de aluguel, renovatória ou locação em que o pretendente é réu.</p>
@forelse($locacao['reu'] as $p)
<p><strong>{{ $p['numero'] }}</strong> · {{ $p['tribunal'] }} · {{ $p['classe'] }}@if($p['assunto']) · {{ $p['assunto'] }}@endif · {{ $p['distribuicao'] }} @if($p['valor'])· {{ $p['valor'] }}@endif · pretendente no polo passivo</p>
@empty<p>Nenhuma ação de locação com o pretendente como réu nos tribunais pesquisados.</p>@endforelse
@if($locacao['sem_polo'] !== [])
<h3>Ações de locação em que a origem não informou o polo</h3>
@foreach($locacao['sem_polo'] as $p)<p>{{ $p['numero'] }} · {{ $p['tribunal'] }} · {{ $p['classe'] }}, verificar se o pretendente é réu.</p>@endforeach
@endif

<h3>Certidões e demais processos</h3>
@foreach($certidoes as $l)
@php([$r, $h] = $badge($l['situacao']))
<p class="linha-status"><span class="linha-status-texto">{{ $l['rotulo'] }}@if($l['uf']) ({{ $l['uf'] }})@endif</span><span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></p>
@endforeach
@forelse($processos as $bloco)
<p><strong>{{ $bloco['rotulo'] }}</strong>: {{ $bloco['total'] }} processo(s) listado(s).</p>
@if($bloco['mostrados'] !== [])
<table class="table"><thead><tr><th style="width:36%;">Processo</th><th style="width:32%;">Classe / assunto</th><th style="width:18%;">Distribuição</th><th style="width:14%;">Polo</th></tr></thead><tbody>
@foreach($bloco['mostrados'] as $p)<tr><td class="mono">{{ $p['numero'] }}</td><td>{{ $p['classe'] }}@if($p['assunto']) · {{ $p['assunto'] }}@endif</td><td>{{ $p['distribuicao'] }}</td><td>{{ ['passivo' => 'Réu', 'ativo' => 'Autor'][$p['polo']] ?? 'Não informado' }}</td></tr>@endforeach
</tbody></table>
@endif
@empty<p>Nenhuma fonte processual disponível para as UFs marcadas.</p>@endforelse
@if($ufsSemCertidaoCivel !== [])<p>Sem certidão cível online em {{ implode(', ', $ufsSemCertidaoCivel) }}: a pesquisa de processos do Tribunal de Justiça substitui a certidão nessas UFs.</p>@endif
@if($ufsSemCobertura !== [])<p>UFs sem certidão ou processo online: {{ implode(', ', $ufsSemCobertura) }}.</p>@endif

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Identificação'])
@if($pf)
<table class="table"><tbody>
@foreach($identificacao as $rotulo => $valor)<tr><td>{{ $rotulo }}</td><td>{{ $valor }}</td></tr>@endforeach
</tbody></table>
@else
<x-empresa-pdf :nome="$nome" :documento="$pedido->documento"
    :campos="array_diff_key($identificacao, ['Razão social' => true])"
    :socios="$socios" fonte-socios="Receita Federal" />
@endif

@if($naoResponderam !== [] || $naoConsultadas !== [] || $ufsSemCobertura !== [])
@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Cobertura da consulta'])
@if($naoResponderam !== [])<p>Sem resposta: {{ implode(', ', array_column($naoResponderam, 'rotulo')) }}.</p>@endif
@foreach($naoConsultadas as $fonteAusente)<p>{{ $fonteAusente['rotulo'] }} · {{ $fonteAusente['motivo'] }}</p>@endforeach
@endif
@endsection
