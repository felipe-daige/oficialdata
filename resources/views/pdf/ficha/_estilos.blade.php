/* Cada parte da ficha começa numa folha e pode seguir na próxima com o topo repetido. */
@page { margin-top: 140px; margin-bottom: 69px; }
@if ($primeira === 1)
    @page :first { margin-top: 0; }
    .primeiro-topo { padding-top: 40px; }
@endif
.cabecalho-repetido { position: fixed; top: -100px; left: 0; width: 682px; }
.quadro { border: 1px solid #dce2ea; border-radius: 12px; padding: 20px; }
.faixa { background-color: #edf1f6; border-radius: 12px; padding: 16px 20px; }
.identificacao { margin-top: 24px; }
.identificacao .nome { font-size: 22px; line-height: 26px; font-weight: 700; }
.identificacao .dados { width: 276px; padding-left: 24px; border-left: 1px solid #dce2ea; }
.identificacao .dados td { padding-bottom: 8px; }
.conclusao { margin-top: 16px; }
.conclusao td { font-size: 14px; line-height: 18px; font-weight: 600; vertical-align: top; }
.circulo { width: 24px; height: 24px; border-radius: 12px; border: 1px solid; text-align: center; }
.circulo img { margin-top: 4px; }
.tabela { font-size: 13px; line-height: 16px; }
.tabela td { padding: 8px 4px; border-bottom: 1px solid #dce2ea; vertical-align: middle; }
.tabela th { padding: 8px 4px; background-color: #edf1f6; color: #45536a; font-size: 12px; font-weight: 600; text-align: left; }
.tabela .sub { color: #45536a; font-size: 12px; margin-top: 4px; }
.tabela .forte { font-weight: 600; }
.pagina-ref { font: 500 12px/16px IBMPlexMono; white-space: nowrap; text-align: right; color: #45536a; }
.junto { white-space: nowrap; }
.icone { vertical-align: middle; }
.termos { margin-top: 24px; }
.termos td { font-size: 12px; line-height: 16px; padding-top: 4px; width: 50%; }
.numeros td { vertical-align: middle; }
.numeros .caixa { width: 40px; height: 40px; background-color: white; border-radius: 8px; text-align: center; }
.numeros .caixa img { margin-top: 12px; }
.numeros .n { font-size: 20px; line-height: 24px; font-weight: 700; }
.placa { display: inline-block; font: 600 12px/16px IBMPlexMono; border: 1px solid #0e1a2b; border-top: 4px solid #1a4fd0; border-radius: 4px; padding: 0 6px; white-space: nowrap; }
.raia td { border-bottom: 1px solid #dce2ea; vertical-align: top; }
.raia .rotulo { width: 136px; padding: 12px 0; font-weight: 600; font-size: 13px; }
.plano { position: relative; width: 546px; }
.plano .barra { position: absolute; height: 8px; border-radius: 4px; background-color: #7e8b9d; }
.plano .legenda { position: absolute; font-size: 12px; line-height: 14px; color: #45536a; white-space: nowrap; }
.plano .ponto { position: absolute; width: 10px; height: 10px; border-radius: 5px; }
.plano .coluna { position: absolute; background-color: #7e8b9d; border-radius: 2px 2px 0 0; }
.plano .grade { position: absolute; top: 0; width: 1px; background-color: #edf1f6; }
.eixo td { font-size: 12px; color: #45536a; text-align: center; padding-bottom: 4px; }
.mapas td.cartao { width: 182px; border: 1px solid #dce2ea; border-radius: 12px; padding: 16px; vertical-align: top; }
.mini td { width: 18px; height: 18px; padding: 1px; }
.mini div { width: 16px; height: 16px; border-radius: 3px; border: 1px solid #dce2ea; }
@if ($primeira > 1)
    .parte > .secao:first-child { margin-top: 0; }
@else
    /* Depois das regras gerais. O resumo cabe na primeira folha: seções e linhas mais juntas. */
    .secao { margin: 16px 0 8px; }
    .tabela td { padding: 4px; }
    .conclusao { padding: 12px 20px; }
    .identificacao .quadro, .identificacao.quadro { padding: 16px 20px; }
    .termos { margin-top: 16px; padding: 12px 20px; }
@endif
.cabeca-divida { margin-top: 12px; page-break-inside: avoid; page-break-after: avoid; }
.tabela-dividas thead { page-break-after: avoid; }
.tabela-dividas th { background-color: white; border-bottom: 1px solid #dce2ea; }
.tabela-dividas .forte { overflow-wrap: break-word; }
.valor-divida td { padding: 0; border: 0; }
