{{-- Capa escura da OficialData (18/12/2026, Felipe): página inteira navy com o símbolo OD em marca
     d'água, título branco, e o resumo do documento num cartão branco embaixo (selo em pílula + ficha).
     Desenho aprovado na proposta do Filipe (16/12/2026) e levado a todo documento entregue a terceiro;
     substitui a meia-capa navy + ficha branca de 2026-10-07. Ocupa a página 1 inteira e exige
     `@page :first { margin: 0 }`: o `reports.layout` cuida disso quando a view declara `@section('capa')`.

     Parâmetros (os mesmos da meia-capa; nenhuma view muda):
       $eyebrow   string                    linha âmbar acima do nome (CAIXA ALTA)
       $nome      string                    o assunto do documento
       $documento ?string                   "CNPJ 00.000.000/0001-91" (mono, abaixo do nome)
       $selo      ?array{rotulo, valor, resumo?, fundo?, texto?}   pílula com o rótulo (fundo âmbar por padrão) e o valor grande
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
    $corpoNome = $len > 70 ? 22 : ($len > 42 ? 28 : 36);
    $seloFundo = $selo['fundo'] ?? \App\Support\Reports\ParecerPdf::AMBAR;
    $seloTexto = $selo['texto'] ?? \App\Support\Reports\ParecerPdf::NAVY;
    // Ficha de uma coluna (13/11/2026): rótulo à esquerda, valor inteiro à direita, uma linha por dado.
    $linhasMeta = array_slice($meta ?? [], 0, 6, true);
    $dagua = \App\Support\Reports\ParecerPdf::marcaDaguaDataUri();
@endphp
<style>
.cp { position: relative; width: 210mm; height: 297mm; background-color: {{ \App\Support\Reports\ParecerPdf::CAPA }}; page-break-after: always; }
.cp-dagua { position: absolute; left: 112mm; top: 52mm; width: 150mm; height: 150mm; }
.cp-marca { position: absolute; top: 20mm; left: 20mm; color: #ffffff; font-family: 'InterXB', sans-serif; font-size: 14pt; }
.cp-marca img { width: 8mm; height: 8mm; vertical-align: -2mm; margin-right: 2.5mm; }
.cp-tit { position: absolute; top: 64mm; left: 20mm; width: 160mm; color: #ffffff; }
.cp-eyebrow { font-family: 'InterXB', sans-serif; font-size: 9pt; letter-spacing: 1.8pt; color: {{ \App\Support\Reports\ParecerPdf::AMBAR }}; }
.cp-nome { font-family: 'InterXB', sans-serif; font-size: {{ $corpoNome }}pt; line-height: 1.06; letter-spacing: -0.6pt; margin-top: 5mm; }
.cp-doc { font-family: 'DejaVu Sans Mono', monospace; font-size: 12pt; color: #c9d1de; margin-top: 5mm; }
.cp-card { position: absolute; bottom: 42mm; left: 20mm; width: 156mm; padding: 7mm; background-color: #ffffff; border-radius: 4mm; }
.cp-pill { background-color: {{ $seloFundo }}; color: {{ $seloTexto }}; font-family: 'InterXB', sans-serif; font-size: 7.5pt; letter-spacing: 1.4pt; padding: 1.2mm 2.6mm; border-radius: 1.5mm; }
.cp-selo-v { font-family: 'InterXB', sans-serif; font-size: 22pt; line-height: 1.1; letter-spacing: -0.4pt; color: {{ \App\Support\Reports\ParecerPdf::CAPA }}; margin-top: 3.5mm; }
.cp-selo-r { font-family: 'Inter', sans-serif; font-size: 9.5pt; color: #5b6472; margin-top: 1mm; }
.cp-meta { width: 100%; border-collapse: collapse; }
.cp-meta.com-selo { margin-top: 5mm; border-top: 0.6pt solid #e3e6eb; }
.cp-meta td { vertical-align: top; padding: 1.4mm 0; border: none; border-bottom: 0.5pt solid #eceef2; line-height: 1.3; }
.cp-meta td.k { width: 33%; font-family: 'InterSemi', sans-serif; font-size: 7.5pt; letter-spacing: 1.1pt; text-transform: uppercase; color: #5b6472; white-space: nowrap; padding-top: 1.9mm; }
.cp-meta td.v { width: 67%; font-family: 'InterSemi', sans-serif; font-size: 10pt; color: #0f1a29; word-wrap: break-word; }
.cp-pe { position: absolute; top: 262mm; left: 20mm; width: 170mm; border-collapse: collapse; }
.cp-pe td { vertical-align: middle; font-family: 'Inter', sans-serif; font-size: 8.5pt; line-height: 1.4; color: #aab4c4; border: none; padding: 0; }
.cp-qr { background-color: #ffffff; border-radius: 2mm; padding: 1.5mm; }
.cp-qr img { width: 21mm; height: 21mm; display: block; }
</style>
<div class="cp">
    @if($dagua !== '')
        <img class="cp-dagua" src="{{ $dagua }}" alt="">
    @endif
    <div class="cp-marca"><img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="">{{ \App\Support\Marca::nome() }}</div>
    <div class="cp-tit">
        <div class="cp-eyebrow">{{ $eyebrow }}</div>
        <div class="cp-nome">{{ $nome }}</div>
        @if(!empty($documento))
            <div class="cp-doc">{{ $documento }}</div>
        @endif
    </div>
    @if(!empty($selo) || $linhasMeta)
        <div class="cp-card">
            @if(!empty($selo))
                <span class="cp-pill">{{ $selo['rotulo'] }}</span>
                <div class="cp-selo-v">{{ $selo['valor'] }}</div>
                @if(!empty($selo['resumo']))
                    <div class="cp-selo-r">{{ $selo['resumo'] }}</div>
                @endif
            @endif
            @if($linhasMeta)
                <table class="cp-meta{{ !empty($selo) ? ' com-selo' : '' }}">
                    @foreach($linhasMeta as $rotulo => $valor)
                        <tr><td class="k">{{ $rotulo }}</td><td class="v">{{ $valor }}</td></tr>
                    @endforeach
                </table>
            @endif
        </div>
    @endif
    <table class="cp-pe">
        <tr>
            <td style="width:34%;"><span style="font-family:'InterSemi', sans-serif; color:#ffffff;">{{ \App\Support\Marca::nome() }}</span><br>Consultas e monitoramento<br>em fontes oficiais</td>
            @if(!empty($conferenciaUrl))
                <td style="width:50%; text-align:right; padding-right:4mm; white-space:nowrap;">Confira a autenticidade deste documento<br><span style="font-family:'DejaVu Sans Mono', monospace; font-size:7.5pt; color:#ffffff;">{{ preg_replace('#^https?://#', '', $conferenciaUrl) }}</span></td>
                <td style="width:16%; text-align:right;"><div class="cp-qr"><img src="{{ \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4, ($marcaPdf ?? null)?->ficha ? \App\Support\Ficha\MarcaFicha::TINTA : null) }}" alt=""></div></td>
            @endif
        </tr>
    </table>
</div>
