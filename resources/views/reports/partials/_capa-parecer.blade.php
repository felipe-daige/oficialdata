{{-- Meia-capa da OficialData (padrão parecer, 2026-10-07): faixa navy com a grade da marca e o
     símbolo OD nos 60% de cima, selo na divisa, metadados e QR de conferência em papel branco.
     Nasceu no R1 (`reports/relatorio/essencial`) e é a capa de todo documento entregue a
     terceiro. Ocupa a página 1 inteira e exige `@page :first { margin: 0 }` — o `reports.layout`
     cuida disso quando a view declara `@section('capa')`.

     Parâmetros:
       $eyebrow   string                    linha âmbar acima do nome (CAIXA ALTA)
       $nome      string                    o assunto do documento
       $documento ?string                   "CNPJ 00.000.000/0001-91" (mono, abaixo do nome)
       $selo      ?array{rotulo, valor, resumo?, fundo?, texto?}   selo na divisa; fundo âmbar por padrão
       $meta      array<string, string>     até 6 pares rótulo => valor, um por linha (ficha)
       $conferenciaUrl ?string              QR + endereço no rodapé da capa. Omitido, sai do
                                            `rodape_hash`/`rodape_doc_tipo` que a view já declara
                                            (declare-os ANTES da seção `capa`), e o protocolo
                                            entra sozinho nos metadados. --}}
@php
    $hashCapa = trim($__env->yieldContent('rodape_hash', ''));
    if (! isset($conferenciaUrl) && $hashCapa !== '') {
        $conferenciaUrl = \App\Support\Documento\Conferencia::url(trim($__env->yieldContent('rodape_doc_tipo', 'doc')), $hashCapa, ficha: (bool) ($marcaPdf ?? null)?->ficha);
    }
    $meta = $meta ?? [];
    if ($hashCapa !== '' && ! in_array($hashCapa, $meta, true) && count($meta) < 6) {
        $meta['Protocolo'] = $hashCapa;
    }
    $len = mb_strlen((string) $nome);
    $corpoNome = $len > 70 ? 19 : ($len > 42 ? 24 : 30);
    $seloFundo = $selo['fundo'] ?? \App\Support\Reports\ParecerPdf::AMBAR;
    $seloTexto = $selo['texto'] ?? \App\Support\Reports\ParecerPdf::NAVY;
    // Ficha de uma coluna (13/11/2026): em 3 colunas o rótulo espaçado quebrava
    // ("RESPONSÁVEL PELA / EMISSÃO"), o valor era cortado com reticências e a segunda linha
    // descia sobre a régua do rodapé. Uma linha por dado: rótulo à esquerda, valor inteiro à direita.
    $linhasMeta = array_slice($meta ?? [], 0, 6, true);
@endphp
<style>
.cp { position: relative; width: 210mm; height: 297mm; page-break-after: always; }
.cp-faixa { position: absolute; top: 0; left: 0; width: 210mm; height: 178mm; background-color: {{ \App\Support\Reports\ParecerPdf::NAVY }}; background-image: url("{{ \App\Support\Reports\ParecerPdf::gradeDataUri() }}"); background-repeat: repeat; }
.cp-simbolo { position: absolute; left: 124mm; top: 76mm; width: 96mm; }
.cp-marca { position: absolute; top: 20mm; left: 20mm; color: #ffffff; font-family: 'InterXB', sans-serif; font-size: 14pt; }
.cp-marca img { width: 8mm; height: 8mm; vertical-align: -2mm; margin-right: 2.5mm; }
.cp-tit { position: absolute; top: 66mm; left: 20mm; width: 108mm; color: #ffffff; }
.cp-eyebrow { font-family: 'InterSemi', sans-serif; font-size:9pt; letter-spacing: 1.6pt; color: {{ \App\Support\Reports\ParecerPdf::AMBAR }}; }
.cp-nome { font-family: 'InterXB', sans-serif; font-size: {{ $corpoNome }}pt; line-height: 1.04; letter-spacing: -0.6pt; margin-top: 4mm; }
.cp-doc { font-family: 'DejaVu Sans Mono', monospace; font-size: 11pt; color: #c9d6e6; margin-top: 4mm; }
.cp-selo { position: absolute; top: 166mm; left: 20mm; width: 92mm; padding: 4.5mm 7mm; background-color: {{ $seloFundo }}; color: {{ $seloTexto }}; }
.cp-selo-k { font-family: 'InterSemi', sans-serif; font-size:9pt; letter-spacing: 1.4pt; }
.cp-selo-v { font-family: 'InterXB', sans-serif; font-size: 22pt; line-height: 1.1; letter-spacing: -0.4pt; }
.cp-selo-r { font-family: 'Inter', sans-serif; font-size:9pt; }
.cp-meta { position: absolute; top: 204mm; left: 20mm; width: 170mm; border-collapse: collapse; border-top: 1.2pt solid {{ \App\Support\Reports\ParecerPdf::NAVY }}; }
.cp-meta td { vertical-align: top; padding: 1.25mm 0; border: none; border-bottom: 0.5pt solid #e2e6ec; line-height: 1.3; }
.cp-meta td.k { width: 33%; font-family: 'InterSemi', sans-serif; font-size: 7.5pt; letter-spacing: 1.1pt; text-transform: uppercase; color: #526175; white-space: nowrap; padding-top: 1.75mm; }
.cp-meta td.v { width: 67%; font-family: 'InterSemi', sans-serif; font-size: 10pt; color: #0f1a29; word-wrap: break-word; }
.cp-pe { position: absolute; top: 259mm; left: 20mm; width: 170mm; border-collapse: collapse; }
.cp-pe td { vertical-align: middle; font-family: 'Inter', sans-serif; font-size: 8.5pt; line-height: 1.4; color: #526175; padding-top: 3mm; border: none; }
.cp-pe img { width: 24mm; height: 24mm; }
</style>
<div class="cp">
    <div class="cp-faixa">
        <img class="cp-simbolo" src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="">
    </div>
    <div class="cp-marca"><img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="">{{ \App\Support\Marca::nome() }}</div>
    <div class="cp-tit">
        <div class="cp-eyebrow">{{ $eyebrow }}</div>
        <div class="cp-nome">{{ $nome }}</div>
        @if(!empty($documento))
            <div class="cp-doc">{{ $documento }}</div>
        @endif
    </div>
    @if(!empty($selo))
        <div class="cp-selo">
            <div class="cp-selo-k">{{ $selo['rotulo'] }}</div>
            <div class="cp-selo-v">{{ $selo['valor'] }}</div>
            @if(!empty($selo['resumo']))
                <div class="cp-selo-r">{{ $selo['resumo'] }}</div>
            @endif
        </div>
    @endif
    @if($linhasMeta)
        <table class="cp-meta">
            @foreach($linhasMeta as $rotulo => $valor)
                <tr><td class="k">{{ $rotulo }}</td><td class="v">{{ $valor }}</td></tr>
            @endforeach
        </table>
    @endif
    <table class="cp-pe">
        <tr>
            <td style="width:30%;"><span style="font-family:'InterSemi', sans-serif; color:#0f1a29;">{{ \App\Support\Marca::nome() }}</span><br>Consultas e monitoramento<br>em fontes oficiais</td>
            @if(!empty($conferenciaUrl))
                <td style="width:55%; text-align:right; padding-right:4mm; white-space:nowrap;">Confira a autenticidade deste documento<br><span style="font-family:'DejaVu Sans Mono', monospace; font-size:7.5pt; color:#0f1a29;">{{ preg_replace('#^https?://#', '', $conferenciaUrl) }}</span></td>
                <td style="width:15%; text-align:right;"><img src="{{ \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4, ($marcaPdf ?? null)?->ficha ? \App\Support\Ficha\MarcaFicha::TINTA : null) }}" alt=""></td>
            @endif
        </tr>
    </table>
</div>
