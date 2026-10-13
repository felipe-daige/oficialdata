@php
    $corResumo = $parecer['hex'];
@endphp
@extends('reports.relatorio.layout')
@section('titulo', 'Relatório do inquilino')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')
@section('rodape_nota')
Informação de bureau de crédito não substitui a consulta formal ao órgão de proteção ao crédito. Ausência de registro é ausência na base consultada.
@endsection
@section('capa')
@include('reports.partials._capa-parecer', [
    'eyebrow' => 'ANÁLISE PARA LOCAÇÃO'.' · '.($pedido->tipo_pessoa === 'PF' ? 'PESSOA FÍSICA' : 'PESSOA JURÍDICA'),
    'nome' => $nome ?: 'Nome não identificado',
    'documento' => ($pedido->tipo_pessoa === 'PF' ? 'CPF ' : 'CNPJ ').\App\Support\Documento::formatar($pedido->documento),
    'selo' => ['rotulo' => 'PARECER PARA LOCAÇÃO', 'valor' => $parecer['rotulo'], 'resumo' => 'Aluguel pretendido: R$ '.number_format((float) $aluguel, 2, ',', '.'), 'fundo' => $parecer['cor'] === 'amarelo' ? \App\Support\Reports\ParecerPdf::AMBAR : $parecer['hex'], 'texto' => $parecer['cor'] === 'amarelo' ? \App\Support\Reports\ParecerPdf::NAVY : '#ffffff'],
    'meta' => [
        'Emitido em' => $emitidoEm,
        'Abrangência' => implode(', ', $pedido->ufs ?? []) ?: 'Bases nacionais',
        'Pedido' => '#'.$pedido->id,
        'Finalidade declarada' => \Illuminate\Support\Str::limit((string) $pedido->finalidade, 60),
        'Protocolo' => $hashDoc,
    ],
    'conferenciaUrl' => \App\Support\Documento\Conferencia::url('rel', $hashDoc),
])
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
<p>Aluguel pretendido: <strong>{{ $brl($aluguel) }}</strong> · UF do imóvel: {{ $ufs[0] ?? '—' }}@if(count($ufs) > 1) · outras UFs pesquisadas: {{ implode(', ', array_slice($ufs, 1)) }}@endif</p>

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Sumário executivo'])
<div class="box" style="border-left:4px solid {{ $parecer['hex'] }}">
    <h3>Parecer para locação: <span class="badge" style="background-color: {{ $parecer['hex'] }}">{{ $parecer['rotulo'] }}</span></h3>
    @forelse($parecer['gatilhos'] as $g)
        <p>{{ $g['cor'] === 'vermelho' ? 'Grave' : 'Atenção' }} — {{ $g['texto'] }}</p>
    @empty
        <p>Nenhum apontamento nas fontes consultadas, e a renda presumida cobre o aluguel.</p>
    @endforelse
    @if($parecer['sugestao'])<p><strong>{{ $parecer['sugestao'] }}</strong></p>@endif
</div>

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Leitura'])
@foreach(explode("\n\n", $leitura['texto']) as $paragrafo)<p>{{ $paragrafo }}</p>@endforeach

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Capacidade de pagamento'])
@if($pf)
<table class="table"><tbody>
<tr><td>Renda presumida</td><td>{{ $renda['valor_texto'] ?? 'Não estimada pela base' }}</td></tr>
@if(!empty($renda['familiar_texto']))<tr><td>Renda familiar presumida</td><td>{{ $renda['familiar_texto'] }}</td></tr>@endif
<tr><td>Classe econômica</td><td>{{ $renda['classe'] ?? 'Não informada' }}</td></tr>
<tr><td>Aluguel pretendido</td><td>{{ $brl($aluguel) }}</td></tr>
<tr><td>Comprometimento (renda ÷ aluguel)</td><td>{{ $parecer['renda_multiplo'] !== null ? number_format($parecer['renda_multiplo'], 1, ',', '.').'× o aluguel (referência: '.(int) config('relatorios.inquilino.renda_minima_multiplo', 3).'×)' : 'Sem renda estimada para calcular' }}</td></tr>
</tbody></table>
<p>Estimativa de bureau, não comprovação de renda — peça holerite, extrato ou declaração de imposto de renda.</p>
@else
<p>Para empresa não há renda presumida. Avalie faturamento pelos documentos contábeis e o capital social na identificação.</p>
@endif

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Crédito'])
@php([$rotuloCredito, $hexCredito] = $badge($credito['situacao']))
<p>Score e negativações: <span class="badge" style="background-color: {{ $hexCredito }}">{{ $rotuloCredito }}</span></p>
@if($credito['score'] !== null)
<p>Score {{ $credito['score'] }}@if($credito['faixa']) ({{ $credito['faixa'] }})@endif — estimativa da origem, não é decisão de crédito.</p>
@endif
@if($credito['mensagem'])<p>{{ $credito['mensagem'] }}</p>@endif
@if($credito['registros'] !== [])
<table class="table"><thead><tr><th>Credor</th><th>Débito em</th><th>Base</th><th class="right">Valor</th></tr></thead><tbody>
@foreach($credito['registros'] as $r)<tr><td>{{ $r['informante'] ?? '—' }}</td><td>{{ $r['data_debito'] ?? '—' }}</td><td>{{ trim(($r['praca'] ?? '').' '.($r['uf'] ?? '')) ?: '—' }}</td><td class="right">{{ $r['valor'] ?? '—' }}</td></tr>@endforeach
</tbody></table>
@endif
<p>Cheques sem fundo (CCF): {{ $ccf ? $badge($ccf['situacao'])[0] : 'não consultada — fonte fora do ar na origem' }}.</p>
@unless($pf)<p>Restrições da empresa e dos sócios: {{ $restricoesSocios ? $badge($restricoesSocios['situacao'])[0] : 'não consultada — fonte fora do ar na origem' }}.</p>@endunless

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Protestos e dívida ativa'])
<table class="table"><thead><tr><th>Fonte</th><th>Resultado</th><th>Detalhe</th></tr></thead><tbody>
@forelse($dividas as $l)
@php([$r, $h] = $badge($l['situacao']))
<tr><td>{{ $l['rotulo'] }}</td><td><span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></td><td>{{ $l['bloco']['mensagem'] ?? $l['status_texto'] ?? '' }}</td></tr>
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
@foreach($locacao['sem_polo'] as $p)<p>{{ $p['numero'] }} · {{ $p['tribunal'] }} · {{ $p['classe'] }} — verificar se o pretendente é réu.</p>@endforeach
@endif

<h3>Certidões e demais processos</h3>
@foreach($certidoes as $l)
@php([$r, $h] = $badge($l['situacao']))
<p>{{ $l['rotulo'] }}@if($l['uf']) ({{ $l['uf'] }})@endif: <span class="badge" style="background-color: {{ $h }}">{{ $r }}</span></p>
@endforeach
@forelse($processos as $bloco)
<p><strong>{{ $bloco['rotulo'] }}</strong>: {{ $bloco['total'] }} processo(s) listado(s).</p>
@if($bloco['mostrados'] !== [])
<table class="table"><thead><tr><th>Processo</th><th>Classe / assunto</th><th>Distribuição</th><th>Polo</th></tr></thead><tbody>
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

@include('reports.relatorio._secao', ['numero' => ++$numeroSecao, 'titulo' => 'Fontes e metodologia'])
@if($naoResponderam !== [])<p>Não responderam a tempo: {{ implode(', ', array_column($naoResponderam, 'rotulo')) }}. O que elas cobrem não está avaliado.</p>@endif
@foreach($naoConsultadas as $n)<p>Não consultada: {{ $n['rotulo'] }} — {{ $n['motivo'] }}</p>@endforeach
<table class="table"><thead><tr><th>Selo</th><th>Dados</th></tr></thead><tbody>
<tr><td>Bureau de crédito</td><td>Score, negativações, cheques sem fundo, renda presumida e cadastro (Quod).</td></tr>
<tr><td>Base agregada</td><td>Protestos nacionais, CADIN e lista de devedores da PGFN.</td></tr>
<tr><td>Tribunal</td><td>Certidões cíveis e pesquisas processuais do Tribunal de Justiça.</td></tr>
<tr><td>Receita Federal</td><td>Situação do CPF ou CNPJ.</td></tr>
</tbody></table>
<p>Informação de bureau de crédito não substitui a consulta formal ao órgão de proteção ao crédito; ausência de registro é ausência na base consultada, na data da consulta.</p>
<p>O parecer segue regra fixa: alto risco para despejo ou cobrança de aluguel como réu, cheque sem fundo, negativação que soma um aluguel ou mais, score na faixa de alto risco, documento irregular ou falência; aprovar com garantia para renda presumida abaixo de {{ (int) config('relatorios.inquilino.renda_minima_multiplo', 3) }} aluguéis, score intermediário, protesto, dívida ativa, negativação menor, outro processo cível como réu ou fonte que não respondeu.</p>
<p>Finalidade declarada: {{ $pedido->finalidade }}. O solicitante declarou que o pretendente autorizou esta análise para fins de locação.</p>
@endsection
