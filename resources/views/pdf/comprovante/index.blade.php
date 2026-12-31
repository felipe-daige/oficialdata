<div class="cabecalho-repetido">
    @include('pdf._topo', ['paginaAtual' => max(2, $paginaAtual)])
</div>
@if ($abertura)
    <div class="primeiro-topo">@include('pdf._topo', ['paginaAtual' => 1])</div>
@endif
@if (! empty($creditoReunido))
    @if ($abertura)
        <div class="credito-pdf-identificacao"><strong>{{ $alvo['nome'] }}</strong> <span class="apoio">{{ $alvo['identificador'] }}</span></div>
        @include('pdf.ficha._dividas', ['creditoReunido' => $creditoReunido, 'f' => ['dividas' => []]])
    @endif
@else
@if ($abertura)
    @include('pdf.comprovante._abertura')
    @if ($resultado->estado === 'Sem Emissão')
        @include('pdf._secao', ['titulo' => 'O que a Fonte Respondeu', 'icone' => 'documento'])
        <div class="quadro">{{ $mensagem ?: 'A fonte respondeu sem emitir a certidão solicitada.' }}</div>
        @if ($nota !== '')
            @include('pdf._ressalva', ['texto' => $nota])
        @endif
    @elseif ($mensagem !== '' && ! $longo)
        <div style="margin-top: 12px" class="apoio">{{ $mensagem }}</div>
    @endif
    @include('pdf.comprovante._resumo')
    @if ($longo)
        <div class="apoio" style="margin-top: 8px">
            @if ($totalAlertas > count($alertas))
                {{ count($alertas) }} de {{ number_format($totalAlertas, 0, ',', '.') }} ocorrências em destaque.
            @endif
            @if ($recorte)
                A Lista Completa mostra {{ number_format($recorte['exibidos'], 0, ',', '.') }} de {{ number_format($recorte['total'], 0, ',', '.') }} registros.
            @else
                A Lista Completa contém {{ number_format($total, 0, ',', '.') }} registros.
            @endif
        </div>
        @include('pdf._procedencia', $prova)
    @endif
@endif
@if ($grupos)
    @include('pdf.comprovante._lista')
    @if ($recorte && ($fimDaLista ?? false))
        <div class="apoio inteiro" style="margin-top: 8px"><strong>Fim do Recorte, {{ number_format($recorte['exibidos'], 0, ',', '.') }} de {{ number_format($recorte['total'], 0, ',', '.') }}.</strong> A lista inteira fica na consulta, na plataforma.</div>
    @endif
@endif
@if ($abertura)
    @if ($mapa)
        @include('pdf.comprovante._mapa')
    @endif
    @include('pdf.comprovante._fichas')
    @if ($enderecos)
        @include('pdf.comprovante._enderecos')
    @endif
    @foreach ($capturas as $captura)
        @include('pdf._secao', ['titulo' => ! empty($captura['local']) ? 'Localização do Endereço Informado' : 'Tela da Fonte no Momento da Consulta', 'icone' => 'olho'])
        <div class="captura inteiro">
            <img src="{{ $captura['imagem'] }}" alt="">
            <div class="apoio">{{ $captura['titulo'] }}</div>
            @if (! empty($captura['cortado']))
                @include('pdf._ressalva', ['texto' => 'Imagem parcial da página. Os registros disponíveis estão na lista.'])
            @endif
            @if (! empty($captura['local']))
                <div class="apoio">Imagens do endereço não comprovam residência, posse nem vínculo com o local.</div>
            @endif
        </div>
    @endforeach
    @if ($anexas)
        <div class="linha-lista inteiro">
            <strong>Documento Anexado</strong>
            <span class="apoio" style="margin-left: 12px">{{ $anexas }} {{ $anexas === 1 ? 'página' : 'páginas' }} ao final, como o órgão emitiu.</span>
        </div>
    @endif
    @unless ($longo)
        @include('pdf._procedencia', $prova)
    @endunless
@endif
@endif
