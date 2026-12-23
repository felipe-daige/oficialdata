@if ($fluxo)
    /* Continuação: o topo repetido fica na margem, como no comprovante. */
    @page { margin-top: 140px; margin-bottom: 69px; }
    .cabecalho-repetido { position: fixed; top: -100px; left: 0; width: 682px; }
@endif
.secao { margin: 16px 0 12px; }
.caixa { margin-top: 20px; border: 1px solid #dce2ea; border-radius: 12px; padding: 12px 20px; }
.caixa .lado { width: 232px; padding-left: 20px; border-left: 1px solid #dce2ea; }
.numero-processo { font: 600 20px/24px IBMPlexMono; margin-top: 4px; white-space: nowrap; }
.orgao { margin-top: 8px; font-size: 13px; line-height: 16px; color: #45536a; }
.nome-parte { font-weight: 600; line-height: 18px; margin-top: 2px; }
.doc { font: 500 12px/16px IBMPlexMono; margin-top: 2px; white-space: nowrap; }
.nome-caixa { font-size: 20px; line-height: 24px; font-weight: 700; margin-top: 8px; }
.quadro-total { margin-top: 12px; background-color: #edf1f6; border-radius: 12px; padding: 16px 20px; }
.quadro-total td { vertical-align: middle; }
.rotulo-total { font-size: 14px; font-weight: 600; }
.valor-total { font: 600 24px/28px IBMPlexMono; text-align: right; white-space: nowrap; }
.frase { margin-top: 8px; font-size: 13px; line-height: 18px; }
.soma { margin-top: 12px; padding-top: 12px; border-top: 1px solid #dce2ea; }
.soma td { vertical-align: bottom; }
.quantia { font: 600 14px/18px IBMPlexMono; white-space: nowrap; margin-top: 2px; }
.operador { width: 24px; text-align: center; font-size: 16px; font-weight: 600; color: #45536a; }
.criterios td { width: 33%; padding: 0 12px 12px 0; }
.inciso { font: 500 12px/16px IBMPlexMono; margin-left: 4px; }
.demo { font-size: 13px; line-height: 18px; }
.demo th { background-color: #edf1f6; color: #45536a; font-size: 12px; line-height: 16px; font-weight: 600; text-align: left; padding: 8px; }
.demo td { padding: 5px 8px; border-bottom: 1px solid #dce2ea; overflow-wrap: break-word; }
.demo .direita { text-align: right; }
.demo .m { font: 500 12px/18px IBMPlexMono; white-space: nowrap; }
.demo .cinza { color: #45536a; }
.demo .com-detalhe td { border-bottom: 0; }
.demo .detalhe td { padding-top: 0; font-size: 12px; line-height: 16px; color: #45536a; }
.demo .forte td { font-weight: 700; }
.demo .forte .m, .demo .total .m, .demo .transporte .m { font-weight: 600; }
.demo .base td { border-top: 1px solid #0e1a2b; }
.demo .total td { border-top: 2px solid #0e1a2b; border-bottom: 0; font-size: 14px; font-weight: 700; padding-top: 8px; }
.demo .transporte td { border-top: 2px solid #0e1a2b; font-weight: 700; padding-top: 8px; }
.demo .fora td { color: #45536a; }
.demo.partes td { padding: 4px 8px; }
.nota-celula { font: 400 12px/16px Archivo; color: #45536a; }
.subtitulo { font-size: 14px; font-weight: 700; margin: 16px 0 8px; page-break-after: avoid; }
.conta { margin-top: 8px; border: 1px solid #dce2ea; border-radius: 8px; font-size: 13px; line-height: 18px; }
.conta td { padding: 6px 8px; }
.conta .topo-conta td { background-color: #edf1f6; vertical-align: middle; }
.conta .linha-conta td { border-top: 1px solid #dce2ea; }
.conta .m { font: 600 13px/18px IBMPlexMono; white-space: nowrap; }
.regras { background-color: #edf1f6; border-radius: 12px; padding: 16px 20px; font-size: 13px; line-height: 22px; }
.lista-fontes td { padding: 8px 0; border-bottom: 1px solid #dce2ea; }
.faixa { position: absolute; top: 0; height: 24px; line-height: 24px; padding-left: 8px; border-radius: 4px; color: #ffffff; font-size: 12px; font-weight: 600; white-space: nowrap; overflow: hidden; }
.ano { position: absolute; top: 4px; font: 500 12px/16px IBMPlexMono; color: #45536a; }
.marco { padding-right: 8px; }
.marco .comeca { margin-top: 4px; padding-left: 8px; border-left: 2px solid #dce2ea; font-size: 12px; line-height: 16px; color: #45536a; }
.barra-fundo { background-color: #edf1f6; height: 12px; border-radius: 6px; width: 358px; }
.barra-fundo div { height: 12px; border-radius: 6px; background-color: #45536a; }
.categorias td { padding: 6px 0; vertical-align: middle; font-size: 13px; }
.grafico { position: relative; height: 150px; width: 682px; }
.coluna-grafico { position: absolute; background-color: #45536a; border-radius: 3px 3px 0 0; }
.rotulo-grafico { position: absolute; width: 150px; font-size: 12px; line-height: 16px; color: #45536a; }
.eixo { position: absolute; top: 128px; font: 500 12px/16px IBMPlexMono; color: #45536a; }
