@php
    $reais = fn ($valor) => $valor === null ? 'Valor Não Informado' : 'R$ '.number_format($valor, 2, ',', '.');
    $totalCredores = $totalCredores ?? count($reunido['credores']);
    $protestos = $reunido['protestos'];
@endphp
<div style="font-size: 11pt; line-height: 1.35;">
    <h2 style="font-size: 15pt; border-top: 2px solid #1a4fd0; padding-top: 10px;">Paga em Dia?</h2>
    <p style="font-size: 11pt;">{{ \App\Services\Relatorios\CreditoRelatorio::frase($reunido) }}</p>
    @if($reunido['quantidade'] > 0)
        <p style="font-size: 11pt;"><strong>{{ $reais($reunido['total']) }}</strong> em Dívidas sem Repetir, {{ $reunido['quantidade'] }} Registros em {{ $totalCredores }} Credor(es).</p>
    @endif
    @if($reunido['parcial'])
        <p style="font-size: 9pt;">Total Parcial. Há registros sem detalhamento ou valor informado.</p>
    @endif
    @if($reunido['credores'] !== [])
        <table class="table" style="width: 100%; font-size: 10pt;">
            <thead><tr><th>Credor</th><th>Quando Aconteceu</th><th>Valor</th></tr></thead>
            <tbody>
                @foreach($reunido['credores'] as $credor)
                    <tr style="border-top: 1px solid #d6deeb;">
                        <td style="font-size: 10pt;">{{ $credor['credor'] ?? 'Não Informado' }}</td>
                        <td style="font-size: 10pt;">{{ $credor['ultima_data'] ?? 'Não Informada' }}</td>
                        <td style="font-size: 10pt; white-space: nowrap;">{{ $reais($credor['valor']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <p style="font-size: 11pt;"><strong>Protestos em Cartório</strong><br>
        {{ $protestos === null ? 'Sem Resposta' : $protestos['quantidade'].' Registro(s), '.$reais($protestos['valor']) }}
        @if($protestos !== null && $protestos['fonte'] === 'serasa') · Dados da Serasa @endif
        @if(isset($reunido['consulta_protestos']) && !$reunido['consulta_protestos']['respondeu']) · Consulta de Cartório sem Resposta @endif
    </p>
    <h3 style="font-size: 11pt;">Score por Base</h3>
    <table class="table" style="width: 100%; font-size: 10pt;">
        <tbody>
            @foreach($reunido['bases'] as $base)
                <tr style="border-top: 1px solid #d6deeb;">
                    <td style="font-size: 10pt;"><strong>{{ $base['nome'] }}</strong></td>
                    <td style="font-size: 10pt;">{{ !$base['consultada'] ? 'Não Consultada' : (!$base['respondeu'] ? 'Sem Resposta' : 'Respondeu') }}</td>
                    <td style="font-size: 10pt;">{{ $base['score']['valor'] ?? 'Score Não Informado' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if($reunido['quantidade'] > 0 || ($protestos['quantidade'] ?? 0) > 0)
        <h3 style="font-size: 11pt;">O Que Fazer</h3>
        <p style="font-size: 11pt;">Peça comprovantes de acordo ou quitação. Avalie a necessidade de garantia antes de contratar.</p>
    @endif
    <p style="font-size: 9pt;">Informações de Bases Privadas de Crédito. Use para a finalidade declarada.</p>
</div>
