import { config } from '../../config.js';
import { executarAtoCertidao } from './certidao-ato.js';
import { diaDeHoje } from './certidao-dia.js';
import { prepararFormularioCertidao, protocolarFormularioCertidao } from './certidao-formulario.js';
import { estadoPedidosCertidao } from './certidao-estado.js';
import { prazoVm } from './vm-prazo.js';

/** Portão do robô, lido a cada chamada. Desligado por padrão: só leitura e preparo rodam. */
export const pedidoCertidaoPermitido = () => (process.env.RPA_ONR_CERTIDAO_PERMITIR_PEDIDO ?? 'false').toLowerCase() === 'true';

/**
 * O pedido próprio da certidão (F4). A fila da conta é mantida só até o protocolo, nunca esperando o
 * cartório. Intenção e reserva em `/estado/onr/certidao/pedidos` (volume do nó). A reserva do imóvel
 * não caduca automaticamente; sua liberação exige reconciliação, nunca ausência numa listagem.
 */
export async function pedirCertidao(page, alvo) {
  const dia = diaDeHoje();
  return executarAtoCertidao(alvo, {
    ...estadoPedidosCertidao(),
    permitir: pedidoCertidaoPermitido(),
    teto: config.onr.tetoEmolumento,
    dia,
    diaAtual: diaDeHoje,
    preparar: () => prazoVm(() => prepararFormularioCertidao(page, alvo), 85000),
    protocolar: (a, preparo, chave, registrarProtocolo) => prazoVm(() => protocolarFormularioCertidao(page, a, preparo.tela, { chave, registrarProtocolo }), 130000),
  });
}
