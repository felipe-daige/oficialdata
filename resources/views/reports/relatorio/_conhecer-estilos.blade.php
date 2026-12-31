/* Letra: corpo 11 pt (14,67 px), tabela 10 pt (13,3 px), apoio 9 pt (12 px). */
body { font-size: 14.67px; line-height: 19px; word-wrap: break-word; overflow-wrap: anywhere; }
h2 { margin: 0; height: 24px; font-size: 18px; line-height: 22px; font-weight: 700; }
b { font-weight: 700; }
.bloco { position: absolute; left: 0; width: 682px; overflow: hidden; }
.sub { color: #45536a; }
.p13 { font-size: 13.33px; line-height: 16px; }
.p12 { font-size: 12px; line-height: 14px; }
.cabeca { width: 682px; height: 38px; border-bottom: 1px solid #dce2ea; }
.cabeca td { vertical-align: middle; height: 28px; }
.linhado td { border-top: 1px solid #dce2ea; vertical-align: middle; }
.painel { background-color: #edf1f6; border-radius: 16px; }
.logo { width: 28px; height: 28px; border: 1px solid #dce2ea; border-radius: 8px; text-align: center; background-color: #ffffff; }
.logo img { max-width: 22px; max-height: 20px; margin-top: 4px; }
.etiqueta { display: inline-block; height: 22px; line-height: 22px; padding: 0 9px 0 6px; border-radius: 7px; font-size: 13.33px; font-weight: 600; white-space: nowrap; }
.etiqueta img { width: 14px; height: 14px; vertical-align: -3px; margin-right: 4px; }
.et-ok { color: #1a4fd0; background-color: #e8effd; }
.et-conferir { color: #7a4b00; background-color: #ffe7a3; }
.et-sem { color: #45536a; background-color: #e6ebf1; }
.et-parar { color: #ffffff; background-color: #c9362a; }
.sigla { color: #ffffff; background-color: #1a4fd0; font-weight: 700; text-align: center; }
.sigla.atencao { color: #0e1a2b; background-color: #ffc62e; }
.sigla.mais { color: #45536a; background-color: #dce2ea; }
@if ($paginas[0]['fluxo'] ?? false)
@page { margin-top: 98px; }
.cabeca { position: fixed; top: -58px; left: 0; }
.cartao { border-top: 1px solid #dce2ea; padding: 10px 0; page-break-inside: avoid; }
.cartao h3 { margin: 0; font-size: 16px; line-height: 20px; font-weight: 700; }
.campos { margin-top: 6px; }
.campos td { width: 33.33%; padding: 4px 12px 4px 0; }
.relacao th { text-align: left; font-size: 12px; font-weight: 600; color: #45536a; padding: 6px 8px 6px 0; }
.registro th { text-align: left; font-size: 12px; line-height: 14px; font-weight: 600; color: #45536a; padding: 0 6px 6px 0; }
.registro td { font-size: 13.33px; line-height: 16px; padding: 8px 6px 6px 0; border-top: 1px solid #dce2ea; vertical-align: top; }
.registro .p12, .quem .p12 { font-size: 12px; line-height: 14px; }
.relacao .mono { font-size: 12.5px; white-space: nowrap; }
.relacao td { font-size: 13.33px; line-height: 16px; padding: 8px 8px 8px 0; border-top: 1px solid #dce2ea; }
.quem th, .quem td { padding-left: 0; padding-right: 0; }
.quem td { font-size: 12px; line-height: 14px; padding-top: 6px; padding-bottom: 6px; vertical-align: middle; }
@endif
