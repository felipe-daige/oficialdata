/**
 * Vários pedidos do MESMO alvo de uma vez, cada um com o próprio desfecho.
 *
 * Nasceu no CJF (`cjf/certidao.js`) e virou peça para o TRF3 e o TRF6: o motor do Laravel pede as
 * certidões de um alvo em sequência, e o nó de RPA tem um semáforo global de 1 — cível, criminal e
 * eleitoral ocupavam a vez três vezes, uma atrás da outra. Juntas, ocupam uma.
 *
 * Um pedido que falha volta como `FALHA` no seu lugar e não derruba os outros: quem decide o que
 * fazer com cada tipo é o Laravel, exatamente como se tivesse pedido um por um.
 */
import { CODIGO, ESTADO, FalhaRpa } from './erros.js';

/** O `reason` de um `Promise.allSettled` no formato de resposta de falha do robô. */
export const falhaComoResposta = (motivo) => (motivo instanceof FalhaRpa
  ? motivo.paraJson()
  : { estado: ESTADO.FALHA, codigo: CODIGO.DESCONHECIDO, mensagem: String(motivo?.message ?? motivo), recuperavel: true });

/**
 * @param {string[]} chaves  o tipo de cada pedido, na mesma ordem de `saidas`
 * @param {PromiseSettledResult<object>[]} saidas
 * @returns {Record<string, object>}
 */
export const resultadosPorChave = (chaves, saidas) => Object.fromEntries(chaves.map((chave, i) => [
  chave,
  saidas[i].status === 'fulfilled' ? saidas[i].value : falhaComoResposta(saidas[i].reason),
]));
