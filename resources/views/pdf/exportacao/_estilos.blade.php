/* A página 1 abre com o topo grande. As seguintes reservam o topo curto, o lembrete e o cabeçalho da lista. */
@page { margin-top: 156px; margin-bottom: 69px; }
@if ($primeira === 1)
    @page :first { margin-top: 0; }
    .primeiro-topo { padding-top: 40px; }
@endif
.repetido { position: fixed; top: -116px; left: 0; width: 682px; }
.repetido .lista { margin-top: 16px; }
.quadro { margin-top: 24px; border: 1px solid #dce2ea; border-radius: 12px; padding: 12px 20px; }
.quadro td { padding-right: 16px; }
.quadro .valor { line-height: 20px; }
.quadro .mono { font-size: 13px; white-space: nowrap; }
.resumo { margin-top: 16px; background-color: #edf1f6; border-radius: 12px; padding: 16px 20px; }
.resumo td { vertical-align: middle; }
.resumo .apoio { font-weight: 600; }
.total { font-size: 24px; line-height: 28px; font-weight: 700; margin-top: 4px; }
.complemento { font-size: 13px; line-height: 18px; color: #45536a; margin-top: 4px; }
.tipos { border-left: 1px solid #dce2ea; padding-left: 24px; }
.tipos td { font-size: 13px; line-height: 18px; padding: 3px 0; }
.tipos .quantia { width: 48px; text-align: right; font-weight: 700; }
.barra { background-color: #ffffff; height: 8px; border-radius: 4px; }
.barra div { background-color: #7e8b9d; height: 8px; border-radius: 4px; }
.secao { margin: 24px 0 8px; }
.lista { font-size: 13px; line-height: 18px; }
.lista th { background-color: #edf1f6; color: #45536a; font-size: 12px; line-height: 16px; font-weight: 600; text-align: left; padding: 8px; }
.lista td { padding: 6px 8px; border-bottom: 1px solid #dce2ea; }
.lista .direita { text-align: right; }
.lista .faixa th { padding: 4px 8px; color: #0e1a2b; font-weight: 700; border-top: 8px solid #ffffff; }
.lista .faixa .conta { float: right; color: #45536a; font-weight: 400; white-space: nowrap; }
.lista .comdetalhe td { border-bottom: 0; }
.lista .detalhe td { padding-top: 0; }
.lista .meio td { border-bottom: 0; }
.faixa, .colunas { page-break-after: avoid; }
.segue, .final { page-break-before: avoid; }
.lista { table-layout: fixed; }
.lista .regua td { padding: 0; border: 0; height: 0; }
.lista .ic { padding-right: 0; }
.ic img { margin-top: 2px; }
.hora, .origem { font-family: IBMPlexMono; font-weight: 500; font-size: 12px; white-space: nowrap; }
.valor-rs { font-family: IBMPlexMono; font-weight: 600; font-size: 12px; white-space: nowrap; text-align: right; }
.vazio-rs { color: #45536a; }
.acao { font-weight: 600; }
.alerta .acao { color: #8a5a00; }
.descricao { font-size: 12px; line-height: 16px; color: #45536a; }
.junto { white-space: nowrap; }
.vazio { padding: 16px 20px; border: 1px solid #dce2ea; border-radius: 12px; font-weight: 600; }
.nota { margin-top: 8px; }
.item-secao { padding: 8px 0; border-bottom: 1px solid #dce2ea; }
