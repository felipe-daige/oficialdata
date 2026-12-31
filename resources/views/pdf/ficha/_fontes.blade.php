@include('pdf._secao', ['titulo' => 'Fontes Consultadas', 'icone' => 'lista',
    'notaSecao' => $f['fontes'] ? number_format(count($f['fontes']), 0, ',', '.').(count($f['fontes']) === 1 ? ' Consulta' : ' Consultas') : null])
@if ($f['recorteAnexos'])
    @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Anexa '.$f['totalAnexos'].' comprovantes. Os outros '.$f['recorteAnexos'].' ficam na plataforma, em cada consulta.'])
@endif
@if ($f['fontes'])
    <table class="tabela">
        <thead>
            <tr><th style="width: 28px"></th><th style="width: 314px">Fonte</th><th style="width: 84px">Consultada</th><th style="width: 136px; text-align: center">Resultado</th><th style="width: 80px">Comprovante</th></tr>
        </thead>
        @foreach ($f['fontes'] as $linhaFonte)
            <tr>
                <td>
                    @if ($linhaFonte['logo'])
                        <img src="{{ $linhaFonte['logo'] }}" style="max-width: 24px; max-height: 24px" class="icone" alt="">
                    @else
                        <img src="{{ $icone($linhaFonte['comercial'] ? 'base' : 'documento') }}" width="16" height="16" class="icone" alt="">
                    @endif
                </td>
                <td><div class="forte">{{ $linhaFonte['nome'] }}</div><div class="sub">{{ $linhaFonte['orgao'] }}</div></td>
                <td>{{ $linhaFonte['data'] ?: '-' }}</td>
                <td style="text-align: center">@include('pdf._selo', ['estado' => $linhaFonte['selo'], 'tom' => $linhaFonte['tom']])</td>
                <td class="{{ isset($linhaFonte['offset']) ? 'mono junto' : 'apoio' }}" style="font-size: 12px">{{ isset($linhaFonte['offset']) ? 'Página '.$paginaDoAnexo($linhaFonte['offset']) : 'Sem Anexo' }}</td>
            </tr>
        @endforeach
    </table>
@else
    <div class="faixa inteiro">
        <div style="font-weight: 700">Nenhuma Fonte Consultada</div>
        <div class="apoio" style="margin-top: 4px">Consulte pela ficha do Estúdio. As respostas e os comprovantes entram aqui na próxima emissão.</div>
    </div>
@endif

@include('pdf._procedencia', [
    'camposProcedencia' => [
        'Montada em' => $emitidoEm->format('d/m/Y \à\s H:i'),
        'Comprovantes Anexados' => $f['totalAnexos'] ? $f['totalAnexos'].', a partir da Página '.($paginaDe['anexos'] ?? 0) : 'Nenhum',
    ],
    'rotuloSha' => 'Impressão Digital da Ficha',
    'consultadoEm' => $emitidoEm, 'resposta' => '', 'sha256' => $f['sha256'], 'tipo' => 'rel', 'hashDocumento' => $f['hash'],
    'endereco' => null, 'solicitante' => null,
])
