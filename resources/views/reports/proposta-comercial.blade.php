{{-- Proposta comercial OficialData: o PDF CANÔNICO de venda (28/11/2026). Parte 1, a proposta
     (planos, investigação, relatórios, equipe; parceria na edição Brasil Salomão); Parte 2, o Guia
     das APIs inteiro. Dados de `App\Services\Comercial\PropostaComercialPdf`: nenhum número digitado
     aqui. Texto lido por cliente: sem travessão; a execução do cartório não é citada. --}}
@extends('reports.layout')

@php
    $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $tituloDoc = 'Proposta comercial OficialData';
    $sumario = \App\Services\Comercial\PropostaComercialPdf::SUMARIO;
    if (! $comBrasilSalomao) {
        unset($sumario['parceria-resumo'], $sumario['parceria']);
    }
    $paginas = $paginas ?? [];
    $parte2 = \App\Services\Comercial\PropostaComercialPdf::PARTE_2;
@endphp

@section('titulo', $tituloDoc)
@section('rodape_emissor', 'OficialData')
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape')
@endsection
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => $tituloDoc.($comBrasilSalomao ? ', edição Brasil Salomão' : '')])
@endsection

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'PROPOSTA COMERCIAL',
        'nome' => 'Consultas oficiais na tela e no seu sistema',
        'documento' => null,
        'selo' => $comBrasilSalomao
            ? ['rotulo' => 'BRASIL SALOMÃO · PARCERIA', 'valor' => $reais($economiaParceria['mensal']).'/mês a menos', 'resumo' => 'Plano Parceiro de '.$reais($parceiro['mensalidade']).' frente ao Empresarial de '.$reais($empresarial['mensalidade']).'.']
            : ['rotulo' => 'PLATAFORMA E API', 'valor' => $totalApis.' APIs', 'resumo' => 'Planos para a tela e consultas oficiais por integração'],
        'meta' => array_filter([
            'Data' => $hoje,
            'Edição' => $comBrasilSalomao ? 'Brasil Salomão, uso reservado' : 'Geral',
            'Parte 1' => 'Planos, investigação e relatórios',
            'Parte 2' => 'Guia das APIs: '.$totalApis.' consultas',
            'Documentação' => $base.'/docs',
            'Contato' => $email,
        ]),
    ])
@endsection

@push('estilos')
@include('reports.proposta-comercial._estilos')
@include('api_docs.partials.guia._estilos')
@include('api_docs.partials.guia._estilos-catalogo')
<style>
    /* Sumário: duas partes, rótulo e página. */
    .s-parte { font-family:'InterXB','Inter',sans-serif; font-size:12pt; color:#0f1a29; padding:10px 0 4px; border-bottom:1.2pt solid #12304f; }
    .s-parte.p2 { border-bottom-color:#165b3a; }
    .s-lista { width:100%; border-collapse:collapse; }
    .s-lista td { padding:3.5px 0; border-bottom:0.5pt solid #e7ebf0; font-size:10pt; color:#334155; }
    .s-lista td.pg { width:10%; text-align:right; font-family:'InterSemi','Inter',sans-serif; color:#12304f; }
    .s-lista a { color:#334155; text-decoration:none; }
</style>
@endpush

@section('conteudo')
    <div class="port-kicker">GUIA DE LEITURA</div>
    <h1 class="port-title">Sumário</h1>
    <p class="port-lead">A proposta para a plataforma web e, na segunda parte, todas as consultas por API.</p>
    @foreach(['Parte 1: proposta comercial' => false, 'Parte 2: Guia das APIs' => true] as $rotuloParte => $ehParte2)
        <div class="s-parte{{ $ehParte2 ? ' p2' : '' }}">{{ $rotuloParte }}</div>
        <table class="s-lista">
            @php $naParte2 = false; @endphp
            @foreach($sumario as $id => $rotulo)
                @php $naParte2 = $naParte2 || $id === $parte2; @endphp
                @if($naParte2 === $ehParte2)
                    <tr><td>@if(isset($paginas[$id]))<a href="#pagina-{{ $paginas[$id] }}">{{ $rotulo }}</a>@else{{ $rotulo }}@endif</td><td class="pg">{{ $paginas[$id] ?? '-' }}</td></tr>
                @endif
            @endforeach
        </table>
    @endforeach
    <p class="port-note" style="margin-top:12px;">Valores de hoje, lidos do sistema na geração deste documento. O orçamento da conta mostra o preço exato antes de qualquer pedido.</p>

    @include('reports.proposta-comercial._proposta')

    <div class="port-page"></div>
    @include('api_docs.partials.guia._corpo', ['parte' => 'PARTE 2 · GUIA DAS APIS'])

@endsection
