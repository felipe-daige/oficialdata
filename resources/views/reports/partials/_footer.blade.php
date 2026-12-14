{{-- Rodapé de UMA linha (padrão parecer, 2026-10-07): marca, emissor/protocolo e "N / total".
     O QR de conferência saiu daqui para o fecho único ao fim do conteúdo (`_fecho`).

     `position:fixed` + `bottom` vêm da classe `.pdf-rodape`, calculada no layout: o `bottom` do
     dompdf é relativo à ÁREA DE CONTEÚDO, então precisa ser NEGATIVO para o rodapé descer até a
     faixa da margem em vez de ficar por baixo do texto. Ver o comentário no `layout.blade.php`.

     Numeração: `counter(pages)` resolve 0 neste build do dompdf, então o "N / total" é desenhado
     pelo `page_script` do script PHP abaixo (isPhpEnabled), que roda depois da paginação e
     conhece o total (o PdfReport liga `isPhpEnabled` em todo PDF). --}}
@hasSection('rodape_conteudo')
    @yield('rodape_conteudo')
@else
<div class="pdf-rodape" style="border-top:0.6pt solid #e2e6ec; padding-top:4px;">
    {{-- Ressalva do relatório, repetida em TODAS as páginas. Fora do produto o PDF circula
         sozinho — quem recebe não viu a tela onde o aviso estava. Opcional: só os relatórios
         que declaram limite de fonte definem a seção. --}}
    @hasSection('rodape_nota')
        <div style="color:#5f6b7c; font-size:9pt; line-height:1.3; margin-bottom:2px;">@yield('rodape_nota')</div>
    @endif
    @php $conferenciaHash = trim($__env->yieldContent('rodape_hash', '')); @endphp
    <table style="width:100%; border-collapse:collapse; color:#6b7585; font-size:9pt;">
        <tr>
            <td style="border:none; vertical-align:middle;">
                <span style="font-family:'InterSemi', sans-serif; color:#0f1a29;">{{ ($marcaPdf ?? null)?->nome ?? \App\Support\Marca::nome() }}</span>
                · Emitido por @yield('rodape_emissor', \App\Support\PdfReport::emissor())@if($conferenciaHash !== '') · Doc <span style="font-family:'DejaVu Sans Mono', monospace;">{{ $conferenciaHash }}</span>@endif
            </td>
            {{-- Espaço reservado: o page_script escreve "N / total" aqui. --}}
            <td style="border:none; width:60px;"></td>
        </tr>
    </table>
</div>
@endif
<script type="text/php">
    // `page_script` chamado direto daqui roda no meio da paginação e vê total = 1 (era o
    // "{PAGE_COUNT} resolve 1" de antes). O evento `end_document` roda depois do reflow, com o
    // total certo; registrá-lo DURANTE o render funciona porque o dompdf só lê os callbacks
    // depois de paginar (Dompdf::render, dompdf 3.1).
    if (isset($pdf)) {
        $pdf->get_dompdf()->setCallbacks([[
            'event' => 'end_document',
            'f' => function ($pagina, $total, $canvas, $metricas) {
                if ($pagina === 1 && {{ $__env->hasSection('capa') ? 'true' : 'false' }}) {
                    return; // capa
                }
                $fonte = $metricas->getFont('Inter') ?: $metricas->getFont('DejaVu Sans');
                $texto = $pagina.' / '.$total;
                $largura = $metricas->getTextWidth($texto, $fonte, 9);
                // 32px (24pt) de margem lateral; linha de identificação a ~14px da borda de baixo.
                $canvas->text($canvas->get_width() - 24 - $largura, $canvas->get_height() - 22, $texto, $fonte, 9, [0.42, 0.46, 0.53]);
            },
        ]]);
    }
</script>
