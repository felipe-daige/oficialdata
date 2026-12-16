<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>@yield('titulo', 'Relatório OficialData')</title>
    <style>
        @php
            // 🔴 REGRA DO DOMPDF QUE NÃO É ÓBVIA: em `position:fixed`, `top`/`bottom` são relativos
            // à ÁREA DE CONTEÚDO (dentro das margens do @page), não à folha. Consequência: um
            // rodapé com `bottom:14px` fica DENTRO da área de conteúdo, e o texto flui por cima
            // dele. Pior: aumentar a margem inferior EMPURRA o rodapé para cima junto, agravando a
            // sobreposição em vez de resolvê-la.
            //
            // É por isso que o header usa `top:-90px` com margem superior de 96px — negativo para
            // subir até a faixa da margem. O rodapé precisa do mesmo tratamento, com o sinal
            // trocado, e é o que `--rodape-bottom` faz abaixo.
            //
            // A margem inferior é calculada a partir do que ESTE relatório declara, porque a altura
            // do rodapé varia: quem não tem QR nem ressalva não paga por espaço que não usa.
            //
            //   26px  base (hairline + padding + linha de identificação e página)
            //  + 12px por LINHA da ressalva, quando declara `rodape_nota`
            //  + 14px respiro entre o rodapé e a borda do papel
            //
            // O QR de conferência SAIU do rodapé em 2026-10-07 (padrão parecer, ver
            // docs/produtos/relatorios-pdf/pdf-executivo-redesign.md): repetido em toda folha ele
            // comia 1/5 da página. Agora vai num fecho único ao fim do conteúdo (`_fecho`).
            $conferenciaHash = trim($__env->yieldContent('rodape_hash', ''));
            $conferenciaUrl = $conferenciaHash === '' ? null : \App\Support\Documento\Conferencia::url(
                trim($__env->yieldContent('rodape_doc_tipo', 'doc')),
                $conferenciaHash,
                ficha: (bool) ($marcaPdf ?? null)?->ficha,
            );
            $nota = trim($__env->yieldContent('rodape_nota', ''));
            $metaCabecalho = trim($__env->yieldContent('meta', ''));
            preg_match_all('/<div\b[^>]*>(.*?)<\/div>/su', $metaCabecalho, $divsMeta);
            $linhasMeta = 1 + (!empty($pdfExecutivo) ? 1 : 0);
            foreach ($divsMeta[1] as $divMeta) {
                $linhasMeta += max(1, (int) ceil(mb_strlen(html_entity_decode(strip_tags($divMeta))) / 44));
            }
            $linhasTitulo = 1 + (int) ceil(mb_strlen(trim($__env->yieldContent('titulo', 'Relatório'))) / 55);
            $margemSuperior = max(96, 46 + max($linhasMeta, $linhasTitulo) * 16);

            // A ressalva NÃO tem altura fixa: as do projeto vão de 1 linha (processo) a 3 (LGPD), e
            // nada impede uma view nova de escrever cinco. Um valor fixo cortaria o QR na primeira
            // ressalva mais longa que a estimativa — exatamente o defeito que este cálculo existe
            // para impedir. Estimativa conservadora: ~110 caracteres por linha a 8pt numa faixa de
            // 531px; 100 é o número conservador, porque errar para MAIS linhas só custa área útil,
            // enquanto errar para menos sobrepõe a ressalva ao texto.
            $linhasNota = $nota === '' ? 0 : (int) ceil(mb_strlen(strip_tags($nota)) / 85);
            $textoIdentificacaoRodape = (($marcaPdf ?? null)?->nome ?? \App\Support\Marca::nome()).' · Emitido por '
                .trim($__env->yieldContent('rodape_emissor', \App\Support\PdfReport::emissor()))
                .($conferenciaHash !== '' ? ' · Doc '.$conferenciaHash : '');
            $linhasIdentificacaoRodape = max(1, (int) ceil(mb_strlen($textoIdentificacaoRodape) / 85));
            $alturaRodape = 30 + ($linhasNota * 16) + (($linhasIdentificacaoRodape - 1) * 16);
            $margemInferior = $alturaRodape + 38;
            // Desloca o rodapé da área de conteúdo para a faixa da margem: a base dele fica a 14px
            // da borda do papel, independentemente do tamanho da margem.
            $rodapeBottom = 14 - $margemInferior;
        @endphp
        @page { size: A4 portrait; margin: {{ $margemSuperior }}px 32px {{ $margemInferior }}px 32px; }
        .pdf-rodape { position: fixed; left: 0; width: 100%; bottom: {{ $rodapeBottom }}px; }
        {{-- Documento com capa (`@section('capa')`, partial `_capa-parecer`): a página 1 sangra até a
             borda; cabeçalho, rodapé e numeração só a partir da página 2. --}}
        @hasSection('capa')
            @page :first { margin: 0; }
        @endif
        /* dompdf 3.x: resetar margin/padding em `*` OU em html/body ZERA a margem do @page
           (conteúdo full-bleed colide com o header fixo). Resetar só tags internas — nunca html/body. */
        * { box-sizing:border-box; }
        table, tr, td, th, div, p, h1, h2, h3, h4, ul, ol, li { margin:0; padding:0; }
        /* Identidade OficialData (2026-10-07): Inter embutida, mesma do R1. Pesos intermediários
           são famílias próprias porque o dompdf só conhece normal/bold — ver App\Support\Reports\ParecerPdf. */
        {!! \App\Support\Reports\ParecerPdf::fontesCss() !!}
        body { font-family:'Inter', "DejaVu Sans", sans-serif; font-size:11pt; color:#0f1a29; line-height:1.5; }
        .semi { font-family:'InterSemi', 'Inter', sans-serif; font-weight:normal; }
        h1, h2, h3 { font-family:'InterXB', 'Inter', sans-serif; font-weight:normal; letter-spacing:-0.3pt; color:#0f1a29; }
        .pdf-conteudo { position:relative; z-index:2; }
        .pdf-sintese { border-left:3pt solid #061122; background:#f3f5f8; padding:12px; margin-bottom:18px; }
        .pdf-sintese-titulo { font-size:17pt; margin-bottom:8px; page-break-after:avoid; }
        .pdf-sintese p { margin-top:8px; font-size:11pt; }
        .pdf-sintese-linha { padding:6px 0; border-bottom:0.5pt solid #e2e6ec; }
        .pdf-procedencia { font-size:9pt; color:#475569; margin-top:8px; line-height:1.5; }
        .pdf-referencia { margin-bottom:16px; }

        /* Componente Seção (padrão parecer, 2026-10-07): título forte sobre o papel com régua navy,
           corpo aberto. Nunca fica órfão no pé da folha. Quem pinta o título com fundo inline
           (`style="background:#374151"`) continua com texto branco e respiro de barra. */
        .secao { margin-bottom:18px; }
        .secao-header {
            font-family:'InterXB', 'Inter', sans-serif; font-weight:normal; color:#0f1a29;
            font-size:13pt; letter-spacing:-0.2pt; text-transform:none;
            padding:0 0 4px; border-bottom:1.2pt solid #061122;
            page-break-after:avoid;
        }
        .secao-header .meta { float:right; font-family:'Inter', sans-serif; font-size:9pt; color:#6b7585; letter-spacing:0; text-transform:none; padding-top:4pt; }
        .secao-header[style*="background"] { color:#fff; padding:5px 8px; border-bottom:none; }
        .secao-header[style*="background"] .meta { color:#e2e8f0; padding-top:1pt; }
        .secao-body { padding:8px 0; }

        .badge { font-family:'InterSemi', 'Inter', sans-serif; color:#fff; padding:1px 6px; border-radius:3px; font-size:9pt; font-weight:normal; text-transform:uppercase; white-space:nowrap; }
        .badge[style*="#9ca3af"], .badge[style*="#d97706"] { color:#111827; }
        .mono { font-family:"DejaVu Sans Mono", monospace; }
        table { border-collapse:collapse; width:100%; }

        /* ── Helpers de conteúdo PADRÃO (compartilhados por todos os PDFs) ── */
        .muted { color:#6b7280; }
        .small { font-size:9pt; }
        .right { text-align:right; }
        .center { text-align:center; }
        /* Tabela padrão: th claro com régua slate, td hairline, zebra leve */
        .table { table-layout:fixed; }
        .table tr { page-break-inside:avoid; }
        .table th { font-family:'InterSemi', 'Inter', sans-serif; font-weight:normal; background:#ffffff; border-bottom:1pt solid #0f1a29; padding:6px 5px; text-align:left; font-size:10pt; color:#5f6b7c; text-transform:none; letter-spacing:0; word-wrap:break-word; overflow-wrap:anywhere; }
        .table thead { display:table-header-group; }
        .table tfoot { display:table-row-group; }
        .table th.right { text-align:right; }
        .table th.center { text-align:center; }
        .table td { border-bottom:1px solid #f3f4f6; padding:4px; vertical-align:top; font-size:10pt; color:#374151; word-wrap:break-word; overflow-wrap:anywhere; }
        .table .mono { word-break:break-all; }
        /* CPF/CNPJ: máscara preservada e leitura em uma linha, sem fonte mono larga. */
        .pdf-documento {
            /* inline, não inline-block: no dompdf o inline-block sobe acima da linha do rótulo
               ("CPF ⁸¹⁸·⁵⁸¹…"). O nowrap abaixo já impede a quebra. */
            display:inline;
            font-family:'Inter', "DejaVu Sans", sans-serif;
            white-space:nowrap;
            word-break:normal;
            word-wrap:normal;
            overflow-wrap:normal;
            letter-spacing:0;
        }
        .table tbody tr:nth-child(even) td { background:#fbfbfc; }
        /* Card padrão: hairline + faixa-topo slate (sem caixa pesada) */
        .card-slate { border:1px solid #e2e6ec; border-top:2px solid #061122; padding:8px 10px; page-break-inside:avoid; }
        /* Ficha de identificação PADRÃO (todos os PDFs): rótulo em cima do valor,
           sem gap horizontal — formal. Ver reports/dossie/_resumo e consulta-lote/_cnpj. */
        .ident { width:100%; border-collapse:separate; border-spacing:0; }
        .ident td { width:50%; vertical-align:top; padding:3px 10px 5px 0; }
        .ident-k { font-size:9pt; color:#475569; text-transform:none; letter-spacing:0; margin-bottom:1px; }
        .ident-v { font-family:'InterSemi', 'Inter', sans-serif; font-size:10.5pt; color:#0f1a29; font-weight:normal; }
    </style>
    @stack('estilos')
</head>
<body>
    {{-- A capa vem ANTES do cabeçalho e do rodapé fixos: no dompdf um `position:fixed` só passa
         a repetir a partir da página em que aparece, e é isso que deixa a capa limpa. --}}
    @hasSection('capa')
        @yield('capa')
        {{-- Bloco vazio NO FLUXO: o fixo não ocupa espaço e, sem algo em fluxo antes dele, o
             dompdf o prende à página da capa (a ressalva do rodapé aparecia no pé da capa). --}}
        <div style="height:0; font-size:0; line-height:0;">&nbsp;</div>
    @endif
    @hasSection('cabecalho')
        @yield('cabecalho')
    @else
        @include('reports.partials._header')
    @endif
    @include('reports.partials._footer')
    {{-- Regra global definida no AppServiceProvider (`TIERS_COM_MARCA_DAGUA`): os tiers de
         ENTRADA (Gratuito e Essencial) sempre recebem marca d'água; trial e assinaturas de
         Pro para cima recebem o PDF limpo. --}}
    @if(!empty($marcaDagua))
        @include('reports.partials._marca-dagua')
    @endif
    <main class="pdf-conteudo">
        @yield('conteudo')
        {{-- `fecho_proprio`: a view já imprimiu o fecho dentro de um bloco indivisível (comprovante). --}}
        @if($conferenciaUrl && ! $__env->hasSection('fecho_proprio'))
            @include('reports.partials._fecho', ['conferenciaUrl' => $conferenciaUrl])
        @endif
    </main>
</body>
</html>
