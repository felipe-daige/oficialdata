{{-- Score de Risco por eixos no PDF (dompdf: tabela, sem flex/grid). Espera $detalhamento =
     RiskScoreService::detalharEixos() e, opcional, $aFavor. Eixo sem fonte consultada sai
     "Não consultado" — nunca limpo. Regra: docs/produtos/score-risco/score-risco-eixos.md. --}}
@php
    $avaliadas = collect($detalhamento ?? [])->filter(fn ($l) => $l['avaliado'] ?? false);
    $aFavor = array_values(array_filter((array) ($aFavor ?? [])));
@endphp
@if($avaliadas->isEmpty())
    <div class="muted small" style="padding:4px 2px;">Score não avaliado nesta consulta (nenhuma fonte de risco retornou).</div>
@else
    <table class="table">
        <thead>
            <tr>
                <th style="width:22%;">Eixo</th>
                <th style="width:22%;">Classificação</th>
                <th>Apontamentos e cobertura</th>
            </tr>
        </thead>
        <tbody>
            @foreach($detalhamento as $linha)
                <tr>
                    <td>{{ $linha['label'] }}</td>
                    <td style="white-space:nowrap;">
                        @if($linha['avaliado'])
                            <span style="background-color:{{ $linha['hex'] }};color:#ffffff;padding:1px 5px;font-weight:bold;">{{ $linha['rotulo'] }}</span>
                        @else
                            <span class="muted">Não consultado</span>
                        @endif
                    </td>
                    <td>
                        @foreach(array_slice($linha['motivos'] ?? [], 0, 3) as $motivo)
                            <div>{{ $motivo }}</div>
                        @endforeach
                        @if(count($linha['motivos'] ?? []) > 3)
                            <div class="muted">e mais {{ count($linha['motivos']) - 3 }}</div>
                        @endif
                        <div class="muted" style="font-size:9pt;">{{ $linha['cobertura_texto'] ?? '' }}</div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if($aFavor !== [])
        <div style="margin-top:4px;font-size:10pt;color:#065f46;"><b>Achado a favor:</b> {{ implode(' · ', $aFavor) }}. Não altera o risco.</div>
    @endif
@endif
