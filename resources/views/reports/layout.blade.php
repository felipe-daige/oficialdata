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
            //   19px  base (hairline + padding + linha da marca)
            //  + 58px QR de conferência, quando o relatório declara `rodape_hash`
            //  +  9px por LINHA da ressalva, quando declara `rodape_nota`
            //  + 14px respiro entre o rodapé e a borda do papel
            $temQr = trim($__env->yieldContent('rodape_hash', '')) !== '';
            $nota = trim($__env->yieldContent('rodape_nota', ''));

            // A ressalva NÃO tem altura fixa: as do projeto vão de 1 linha (processo) a 3 (LGPD), e
            // nada impede uma view nova de escrever cinco. Um valor fixo cortaria o QR na primeira
            // ressalva mais longa que a estimativa — exatamente o defeito que este cálculo existe
            // para impedir. Medido em raster: ~125 caracteres por linha a 7px numa faixa de 531px;
            // 115 é o número conservador, porque errar para MAIS linhas só custa área útil,
            // enquanto errar para menos volta a cortar o QR.
            $linhasNota = $nota === '' ? 0 : (int) ceil(mb_strlen(strip_tags($nota)) / 115);
            $alturaRodape = 19 + ($temQr ? 58 : 0) + ($linhasNota * 9);
            $margemInferior = $alturaRodape + 14;
            // Desloca o rodapé da área de conteúdo para a faixa da margem: a base dele fica a 14px
            // da borda do papel, independentemente do tamanho da margem.
            $rodapeBottom = 14 - $margemInferior;
        @endphp
        @page { size: A4 portrait; margin: 96px 32px {{ $margemInferior }}px 32px; }
        .pdf-rodape { position: fixed; left: 0; width: 100%; bottom: {{ $rodapeBottom }}px; }
        /* dompdf 3.x: resetar margin/padding em `*` OU em html/body ZERA a margem do @page
           (conteúdo full-bleed colide com o header fixo). Resetar só tags internas — nunca html/body. */
        * { box-sizing:border-box; }
        table, tr, td, th, div, p, h1, h2, h3, h4, ul, ol, li { margin:0; padding:0; }
        body { font-family:"DejaVu Sans", sans-serif; font-size:9px; color:#111827; line-height:1.4; }
        .pdf-conteudo { position:relative; z-index:2; }

        /* Componente Seção: barra slate + corpo aberto (sem caixa) */
        .secao { margin-bottom:14px; }
        .secao-header {
            background:#1f2937; color:#fff;
            padding:5px 8px; font-size:9px; font-weight:bold;
            text-transform:uppercase; letter-spacing:.1em;
        }
        .secao-header .meta { float:right; font-weight:normal; color:#cbd5e1; letter-spacing:.04em; text-transform:none; }
        .secao-body { padding:8px 2px; }

        .badge { color:#fff; padding:1px 6px; border-radius:3px; font-size:8px; font-weight:bold; text-transform:uppercase; white-space:nowrap; }
        .mono { font-family:"DejaVu Sans Mono", monospace; }
        table { border-collapse:collapse; width:100%; }

        /* ── Helpers de conteúdo PADRÃO (compartilhados por todos os PDFs) ── */
        .muted { color:#6b7280; }
        .small { font-size:7px; }
        .right { text-align:right; }
        .center { text-align:center; }
        /* Tabela padrão: th claro com régua slate, td hairline, zebra leve */
        .table { table-layout:fixed; }
        .table th { background:#f9fafb; border-bottom:1.5px solid #1f2937; padding:5px 4px; text-align:left; font-size:7px; color:#6b7280; text-transform:uppercase; letter-spacing:.08em; word-wrap:break-word; overflow-wrap:anywhere; }
        .table th.right { text-align:right; }
        .table th.center { text-align:center; }
        .table td { border-bottom:1px solid #f3f4f6; padding:4px; vertical-align:top; font-size:7.5px; color:#374151; word-wrap:break-word; overflow-wrap:anywhere; }
        .table .mono { word-break:break-all; }
        .table tbody tr:nth-child(even) td { background:#fbfbfc; }
        /* Card padrão: hairline + faixa-topo slate (sem caixa pesada) */
        .card-slate { border:1px solid #e5e7eb; border-top:2px solid #1f2937; padding:8px 10px; }
        /* Ficha de identificação PADRÃO (todos os PDFs): rótulo em cima do valor,
           sem gap horizontal — formal. Ver reports/dossie/_resumo e consulta-lote/_cnpj. */
        .ident { width:100%; border-collapse:separate; border-spacing:0; }
        .ident td { width:50%; vertical-align:top; padding:3px 10px 5px 0; }
        .ident-k { font-size:6.5px; color:#9ca3af; text-transform:uppercase; letter-spacing:.08em; margin-bottom:1px; }
        .ident-v { font-size:10px; color:#111827; font-weight:600; }
    </style>
    @stack('estilos')
</head>
<body>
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
    </main>
</body>
</html>
