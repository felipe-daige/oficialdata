@props(['socios' => null, 'fonte' => null])
<div style="margin:4mm 0;">
    <h3 style="font-family:'InterSemi','DejaVu Sans',sans-serif;font-size:11pt;font-weight:normal;margin:0 0 2mm;page-break-after:avoid;">Sócios e administradores</h3>
    @if($socios === null)
        <p style="font-size:9pt;color:#5f6b7c;">Quadro societário não informado nos dados deste relatório.</p>
    @elseif(is_string($socios))
        <p style="font-size:10pt;line-height:1.5;">{{ $socios }}</p>
    @elseif(count($socios) === 0)
        <p style="font-size:9pt;color:#5f6b7c;">Nenhum integrante do quadro societário informado pela fonte. Isso não comprova ausência de sócios.</p>
    @else
        <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
            <thead><tr>
                @foreach(['Nome / documento', 'Qualificação', 'Entrada no quadro'] as $coluna)
                    <th style="width:{{ $loop->first ? '48%' : ($loop->last ? '20%' : '32%') }};text-align:left;font-family:'InterSemi','DejaVu Sans',sans-serif;font-size:9pt;font-weight:normal;color:#5f6b7c;border-bottom:1pt solid #061122;padding:2mm 2mm 2mm 0;">{{ $coluna }}</th>
                @endforeach
            </tr></thead>
            <tbody>
            @foreach($socios as $socio)
                @php
                    $entradaSocio = $socio['desde'] ?? $socio['data_entrada'] ?? null;
                    $entradaSocio = \App\Support\Reports\FichaEmpresaPdf::data($entradaSocio);
                @endphp
                <tr style="page-break-inside:avoid;">
                    <td style="padding:2mm 2mm 2mm 0;border-bottom:0.5pt solid #e2e6ec;vertical-align:top;font-size:10pt;word-wrap:break-word;">
                        {{ $socio['nome'] ?? $socio['nome_socio'] ?? 'Nome não informado' }}
                        @if(!empty($socio['documento']) || !empty($socio['cpf_cnpj']))
                            <div style="font-size:9pt;color:#5f6b7c;"><x-documento-pdf :valor="$socio['documento'] ?? $socio['cpf_cnpj']" /></div>
                        @endif
                    </td>
                    <td style="padding:2mm 2mm 2mm 0;border-bottom:0.5pt solid #e2e6ec;vertical-align:top;font-size:10pt;">{{ $socio['qualificacao_descricao'] ?? $socio['qualificacao'] ?? 'Não informada' }}</td>
                    <td style="padding:2mm 0;border-bottom:0.5pt solid #e2e6ec;vertical-align:top;font-size:10pt;">{{ $entradaSocio ?: 'Não informada' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if($fonte)<p style="font-size:9pt;color:#5f6b7c;margin-top:2mm;">Fonte do quadro societário: {{ $fonte }}</p>@endif
</div>
