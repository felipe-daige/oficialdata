{{-- Ficha canônica de empresa para qualquer relatório PDF. Recebe apenas dados já disponíveis;
     campos ausentes não viram fatos, CPF mascarado não é expandido e sócios não geram pesquisa. --}}
@props(['nome' => null, 'documento' => null, 'campos' => [], 'socios' => null, 'mostrarSocios' => true, 'fonte' => null, 'fonteSocios' => null, 'consultadoEm' => null])
<div class="empresa-pdf" style="margin:3mm 0 5mm;">
    <div style="border-left:2pt solid #061122;background-color:#f3f5f8;padding:4mm;page-break-inside:avoid;page-break-after:avoid;">
        <h3 style="font-family:'InterSemi','DejaVu Sans',sans-serif;font-size:13pt;font-weight:normal;line-height:1.4;margin:0 0 2mm;word-wrap:break-word;">{{ $nome ?: 'Empresa sem nome informado' }}</h3>
        @if($documento)<p style="font-size:10pt;margin:0;">CNPJ <x-documento-pdf :valor="$documento" /></p>@endif
    </div>
    @if(count($campos))
        <table style="width:100%;border-collapse:collapse;table-layout:fixed;margin:2mm 0;">
            <tbody>
            @foreach($campos as $rotulo => $valor)
                @if($valor !== null && $valor !== '' && $valor !== [])
                    <tr style="page-break-inside:avoid;">
                        <td style="width:32%;padding:2mm 3mm 2mm 0;vertical-align:top;color:#5f6b7c;font-size:9pt;border-bottom:0.5pt solid #e2e6ec;">{{ $rotulo }}</td>
                        <td style="padding:2mm 0;vertical-align:top;font-size:10pt;border-bottom:0.5pt solid #e2e6ec;word-wrap:break-word;">{{ is_array($valor) ? implode('; ', $valor) : $valor }}</td>
                    </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    @endif
    @if($mostrarSocios)<x-quadro-societario-pdf :socios="$socios" :fonte="$fonteSocios" />@endif
    @if($fonte || $consultadoEm)
        <p style="font-size:9pt;color:#5f6b7c;margin-top:2mm;">@if($fonte)Fonte: {{ $fonte }}@endif @if($consultadoEm) · Consultado em {{ $consultadoEm }}@endif</p>
    @endif
    {{ $slot }}
</div>
