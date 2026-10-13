import { config } from '../../config.js';
import { executarAtoCertidao } from './certidao-ato.js';
import { diaDeHoje, lerProtocolosDoDia } from './certidao-dia.js';
import { prepararFormularioCertidao, protocolarFormularioCertidao } from './certidao-formulario.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/** Portão do robô, lido a cada chamada. Desligado por padrão: só leitura e preparo rodam. */
export const pedidoCertidaoPermitido = () => (process.env.RPA_ONR_CERTIDAO_PERMITIR_PEDIDO ?? 'false').toLowerCase() === 'true';

/**
 * O pedido próprio da certidão (F4). A fila da conta é mantida só até o protocolo, nunca esperando o
 * cartório. Intenção e reserva em `/estado/onr/certidao/pedidos` (volume do nó), a reserva do imóvel
 * vale para o DIA — o mesmo recorte que a listagem consegue provar.
 */
export async function pedirCertidao(page, alvo) {
  const dia = diaDeHoje();
  const doDia = (cns) => prazoVm(() => lerProtocolosDoDia(page, { cns, dia }), 40000);
  return executarAtoCertidao(alvo, {
    ...estadoPedidosVm('/estado/onr/certidao/pedidos'),
    permitir: pedidoCertidaoPermitido(),
    teto: config.onr.tetoEmolumento,
    dia,
    preparar: () => prazoVm(() => prepararFormularioCertidao(page, alvo), 85000),
    protocolosDoDia: doDia,
    reconciliar: doDia,
    protocolar: (a, preparo, chave) => prazoVm(() => protocolarFormularioCertidao(page, a, preparo.tela, { chave }), 130000),
  });
}
