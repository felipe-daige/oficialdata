@php
    $creditoLimpo = $situacaoCredito === 'negativa';
    $creditoComRegistros = $situacaoCredito === 'positiva';
    [$tituloCredito, $detalheCredito, $corCredito, $fundoCredito] = match ($situacaoCredito) {
        'negativa' => ['Sem negativações', 'Nenhum registro na base consultada.', '#176044', '#e6f3ec'],
        'positiva' => ['Negativações informadas', !empty($temRegistrosCredito) ? 'Confira credor, valor e data nos registros abaixo.' : 'A fonte informou apontamentos, sem detalhar os registros.', '#76581b', '#f8efd9'],
        'nao_consultada' => ['Crédito não consultado', 'Esta fonte não foi consultada.', '#526175', '#edf1f5'],
        'nao_respondeu' => ['Crédito sem resposta', 'A consulta não retornou resultado.', '#76581b', '#f8efd9'],
        default => ['Crédito inconclusivo', 'A fonte não forneceu resultado conclusivo.', '#76581b', '#f8efd9'],
    };
@endphp
<div class="credito-status" style="background-color:{{ $fundoCredito }};color:{{ $corCredito }};border-left:4pt solid {{ $corCredito }};">
    <p class="credito-status-titulo">{{ $tituloCredito }}</p>
    <p class="credito-status-detalhe">{{ $detalheCredito }}</p>
    @if(!empty($dataConsultaCredito))<p class="credito-status-data">Consulta: {{ $dataConsultaCredito }}</p>@endif
</div>
