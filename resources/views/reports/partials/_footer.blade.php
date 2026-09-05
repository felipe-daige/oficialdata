<style>
    /* dompdf resolve counter(page) por página em elemento position:fixed (repete em todas).
       counter(pages) (total) resolve 0 neste build e {PAGE_COUNT} via script resolve 1 →
       total de páginas indisponível; usar só "Página N". */
    .rodape-paginacao:before { content: "Página " counter(page); }
</style>
{{-- `position:fixed` + `bottom` vêm da classe `.pdf-rodape`, calculada no layout: o `bottom` do
     dompdf é relativo à ÁREA DE CONTEÚDO, então precisa ser NEGATIVO para o rodapé descer até a
     faixa da margem em vez de ficar por baixo do texto. Ver o comentário no `layout.blade.php`. --}}
<div class="pdf-rodape" style="border-top:1px solid #e5e7eb; padding-top:4px;">
    {{-- Ressalva do relatório, repetida em TODAS as páginas. Fora do produto o PDF circula
         sozinho — quem recebe não viu a tela onde o aviso estava. Opcional: só os relatórios
         que declaram limite de fonte definem a seção. --}}
    @hasSection('rodape_nota')
        <div style="color:#9ca3af; font-size:7px; line-height:1.25; margin-bottom:2px;">@yield('rodape_nota')</div>
    @endif
    @php
        // O QR só existe para documento que declara hash — sem hash não há o que conferir.
        // `rodape_doc_tipo` é opcional e só troca o rótulo na página pública (default: "Relatório").
        $conferenciaHash = trim($__env->yieldContent('rodape_hash', ''));
        $conferenciaUrl = $conferenciaHash === '' ? null : \App\Support\Documento\Conferencia::url(
            trim($__env->yieldContent('rodape_doc_tipo', 'doc')),
            $conferenciaHash,
        );
    @endphp
    <table style="width:100%; border-collapse:collapse; color:#9ca3af; font-size:8px;">
        <tr>
            @if($conferenciaUrl)
                {{-- Quiet zone de 4 módulos é EXIGÊNCIA da norma, não estética: com menos, o leitor
                     não isola o símbolo do resto da página. E o lado precisa de área física — a
                     primeira versão saiu com 28px para ~37 módulos (menos de 1px por módulo) e
                     nenhum celular lia. Gerado por `App\Support\QrCode` (PHP puro, sem composer:
                     `vendor/` vem da imagem Docker e não é bind-mount). --}}
                <td style="border:none; width:62px; padding-right:8px; vertical-align:middle;">
                    <img src="{{ \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4) }}" alt="" width="58" height="58">
                </td>
            @endif
            <td style="border:none; width:34%; vertical-align:middle;">
                {{ \App\Support\Marca::nome() }} · Consultas e monitoramento
                @if($conferenciaUrl)
                    {{-- URL COMPLETA e digitável: sem o código, "oficialdata.com.br/v" não leva a
                         lugar nenhum e quem não consegue escanear fica sem saída. --}}
                    <br><span style="font-size:6.5px; color:#b6bcc4;">Confira este documento em</span>
                    <br><span style="font-size:6.5px; font-family:'DejaVu Sans Mono', monospace; color:#6b7280;">{{ preg_replace('#^https?://#', '', $conferenciaUrl) }}</span>
                @endif
            </td>
            <td style="border:none; text-align:center; vertical-align:middle;">Emitido por @yield('rodape_emissor', \App\Support\PdfReport::emissor())@if($conferenciaHash !== '') · Doc {{ $conferenciaHash }}@endif</td>
            <td style="border:none; width:22%; text-align:right; vertical-align:middle;"><span class="rodape-paginacao"></span></td>
        </tr>
    </table>
</div>
