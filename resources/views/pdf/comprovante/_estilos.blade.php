/* As continuações deixam o topo livre também quando o dompdf quebra uma tabela. */
@page { margin-top: 140px; margin-bottom: 69px; }
@if ($primeira === 1)
    @page :first { margin-top: 0; }
    .primeiro-topo { padding-top: 40px; }
@endif
.cabecalho-repetido { position: fixed; top: -100px; left: 0; width: 682px; }
.identificacao { margin-top: 24px; }
.quadro { border: 1px solid #dce2ea; border-radius: 12px; padding: 20px; }
.identificacao .quadro { min-height: 104px; }
.identificacao .apoio { font-weight: 600; }
.identificacao .nome { font-size: 20px; font-weight: 700; line-height: 24px; margin-top: 12px; }
.identificacao .id { margin-top: 8px; line-height: 18px; }
.identificacao .origem { margin-top: 12px; }
.identificacao .instituicao { margin-top: 4px; }
.nome-fonte { font-size: 16px; line-height: 20px; font-weight: 700; }
.rotulo-icone { vertical-align: middle; margin-right: 8px; }
.resultado { margin-top: 16px; padding: 24px 20px; }
.resultado td { vertical-align: middle; }
.resultado .circulo { width: 46px; height: 46px; border-radius: 24px; border: 1px solid; background-color: white; text-align: center; }
.resultado .fato { font-size: 24px; font-weight: 700; line-height: 28px; margin: 4px 0 8px; }
.resultado .metrica { padding-left: 20px; width: 216px; border-left: 1px solid; }
.metrica td { font-size: 12px; line-height: 16px; padding: 4px 0; }
.metrica .quantia { white-space: nowrap; text-align: right; padding-left: 4px; font-weight: 600; }
.aviso-comercial { margin-top: 12px; font-size: 13px; color: #45536a; }
.lista { font-size: 13px; line-height: 16px; margin-bottom: 12px; }
.lista th, .grupo { background-color: #edf1f6; color: #45536a; font-size: 12px; font-weight: 600; text-align: left; }
.lista .grupo { padding: 12px 8px; font-size: 14px; font-weight: 700; color: #0e1a2b; background-color: white; }
.lista th { padding: 8px; }
.lista td { border-bottom: 1px solid #dce2ea; padding: 12px 8px; vertical-align: middle; }
.lista .linha-detalhada { padding: 0 0 12px; }
.lista .campos td { padding-bottom: 4px; border: 0; }
.lista .extensao { padding: 4px 8px 0; font-size: 13px; line-height: 18px; }
.lista .ordem, .lista .codigo, .lista .dinheiro, .lista .data { font: 500 12px/16px IBMPlexMono; white-space: nowrap; }
.lista .ordem { color: #45536a; }
.lista .dinheiro { text-align: right; font-weight: 600; }
.campo-ficha { padding: 12px 16px 12px 0; border-bottom: 1px solid #dce2ea; }
.campo-ficha .valor { line-height: 18px; }
.nota-ficha { margin: 4px 0 0; }
.subtitulo { font-size: 14px; font-weight: 700; margin: 16px 0 4px; page-break-after: avoid; }
.linha-lista { padding: 8px 0; border-bottom: 1px solid #dce2ea; }
.barra { background: #edf1f6; height: 8px; }
.barra div { height: 8px; background-color: #7e8b9d; }
.distribuicao td { font-size: 12px; line-height: 16px; vertical-align: middle; padding: 4px; }
.grade-uf { width: 288px; }
.grade-uf td { height: 32px; width: 32px; font-size: 12px; font-weight: 600; text-align: center; vertical-align: middle; }
.grade-uf div { height: 28px; width: 28px; line-height: 28px; border-radius: 4px; }
.captura { border: 1px solid #dce2ea; padding: 12px; margin-top: 12px; text-align: center; border-radius: 8px; }
.captura img { max-width: 654px; max-height: 690px; }
.captura .apoio { margin-top: 8px; }
.junto { white-space: nowrap; }

.lista thead, .lista thead tr { page-break-after: avoid; }
@if ($primeira === 1 && ($longo || $fichas || $enderecos || $total > 2))
    .identificacao { margin-top: 16px; }
    .identificacao .quadro { padding: 16px 20px; min-height: 88px; }
    .identificacao .nome, .identificacao .origem { margin-top: 8px; }
    .resultado { padding: 16px 20px; }
    .secao { margin: 20px 0 8px; }
    .campo-ficha { padding: 8px 12px 8px 0; }
    .linha-lista { padding: 4px 0; }
    .procedencia { padding-top: 16px; padding-bottom: 16px; margin-top: 20px; }
    .distribuicao td { padding: 0 4px 3px; }
    .lista td { padding: 8px; }
    .lista .grupo { padding: 8px; }
    @if ($longo)
        .secao { margin: 16px 0 8px; }
        .procedencia { margin-top: 16px; }
    @endif
@elseif ($primeira > 1)
    .secao { margin-top: 0; }
@endif