/* Como no comprovante: a continuação repete o topo, e a primeira folha de cada Resultado o traz por inteiro. */
@page { margin-top: 140px; margin-bottom: 69px; }
@if ($abertura)
    @page :first { margin-top: 0; }
    .primeiro-topo { padding-top: 40px; }
@endif
.cabecalho-repetido { position: fixed; top: -100px; left: 0; width: 682px; }
.quadro { border: 1px solid #dce2ea; border-radius: 12px; padding: 12px 20px; }
.identificacao { margin-top: 24px; }
.identificacao td { vertical-align: middle; }
.identificacao .nome { font-size: 24px; font-weight: 700; line-height: 28px; }
.identificacao .id { margin-top: 8px; font-size: 13px; line-height: 16px; }
.identificacao .ficha { width: 256px; padding-left: 24px; border-left: 1px solid #dce2ea; }
.identificacao .ficha .valor { font-size: 14px; }
.faixa { margin-top: 12px; border-radius: 12px; background-color: #edf1f6; padding: 12px 20px; }
.faixa td { font-size: 14px; font-weight: 600; line-height: 20px; padding-right: 12px; }
.faixa img { vertical-align: top; margin-right: 8px; }
.secao { margin: 16px 0 4px; }
.indice .grupo-fonte { padding: 6px 0 2px; }
.grupo-fonte .apoio { margin-left: 8px; }
.indice td, .tabela td { font-size: 13px; line-height: 18px; padding: 3px 8px; border-bottom: 1px solid #dce2ea; }
.indice .fonte { font-weight: 600; }
.indice img { vertical-align: middle; }
.pagina { text-align: right; white-space: nowrap; color: #45536a; font: 500 12px/18px IBMPlexMono; }
.tabela th { background-color: #edf1f6; color: #45536a; font-size: 12px; font-weight: 600; text-align: left; padding: 8px; }
.tabela .numero-col { text-align: right; font-weight: 700; }
/* Nome de fonte longo quebra dentro do selo, para a tabela não passar da margem. */
.atencao-lote .selo { white-space: normal; height: auto; line-height: 16px; padding: 1px 8px; margin-bottom: 2px; }
.compacta { margin-top: 16px; padding: 10px 16px; }
.compacta td { vertical-align: middle; }
.compacta .qr { width: 220px; padding-left: 20px; border-left: 1px solid #dce2ea; }
.compacta .qr td { font-size: 12px; line-height: 16px; }
.sha { font-size: 12px; line-height: 16px; margin-top: 2px; }
.barra td { height: 16px; }
.legenda td { font-size: 13px; line-height: 18px; padding-right: 24px; }
.marcador { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-right: 8px; vertical-align: middle; }
.grade { width: 682px; }
.grade th { background-color: #edf1f6; color: #45536a; font: 600 12px/14px Archivo; padding: 8px 2px; text-align: center; }
.grade td { border-bottom: 1px solid #dce2ea; padding: 3px 2px; vertical-align: middle; font-size: 13px; line-height: 16px; }
.grade .simbolo { text-align: center; }
.grade .situacao { padding: 8px 0 4px; }
.caixa { display: inline-block; width: 26px; height: 18px; border-radius: 6px; border: 1px solid; text-align: center; }
.caixa img { margin-top: 2px; }
.fontes-grade td { font-size: 12px; line-height: 16px; padding: 2px 12px 2px 0; }
.grade-uf { width: 288px; }
.grade-uf td { height: 32px; width: 32px; font-size: 12px; font-weight: 600; text-align: center; vertical-align: middle; }
.grade-uf div { height: 28px; width: 28px; line-height: 28px; border-radius: 4px; }
.subtitulo { font-size: 14px; font-weight: 700; margin: 16px 0 4px; page-break-after: avoid; }
