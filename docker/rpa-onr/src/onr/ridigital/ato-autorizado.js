import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * 🔴🔴 Nenhum ato pago (emolumento) sem autorização da PRODUÇÃO — regra do Felipe, 20/10/2026.
 *
 * Naquele dia a suíte de testes mandou este robô protocolar 2 inteiros teores e 1 visualização REAIS
 * (R$ 177,04): bastava o `RPA_TOKEN`, e o container de testes tinha o de produção. O token prova que
 * quem chama é "da casa", não que existe um pedido de usuário. A prova agora é um arquivo que só a
 * produção escreve (`AutorizacaoAtoPago` no Laravel), no volume `app_storage` — montado aqui em
 * `/dados` e AUSENTE no container de testes. Sem o arquivo, com outra rota, vencido ou abaixo do
 * valor, o ato não acontece.
 *
 * Desligar (`RPA_ONR_EXIGE_AUTORIZACAO=false`) é decisão do Felipe, nunca de agente.
 */
const RAIZ = '/dados/app/private/rpa/atos-autorizados';

export const exigeAutorizacao = () => (process.env.RPA_ONR_EXIGE_AUTORIZACAO ?? 'true').toLowerCase() !== 'false';

/** @returns {Promise<{ok: true, autorizacao?: object} | {ok: false, motivo: string}>} */
export async function atoAutorizado({ rota, chave, valor = null }, { raiz = RAIZ, agora = new Date(), exigir = exigeAutorizacao() } = {}) {
  if (!exigir) return { ok: true };
  const k = String(chave ?? '');
  if (!/^[A-Za-z0-9-]{8,80}$/.test(k)) return { ok: false, motivo: 'chave ausente ou inválida' };

  let a;
  try {
    a = JSON.parse(await readFile(join(raiz, `${k}.json`), 'utf8'));
  } catch (e) {
    return { ok: false, motivo: e.code === 'ENOENT' ? 'sem autorização da produção' : 'autorização ilegível' };
  }

  if (a?.chave !== k || a?.rota !== rota) return { ok: false, motivo: 'autorização de outro ato' };
  if (!(Date.parse(a.expira_em) > agora.getTime())) return { ok: false, motivo: 'autorização vencida' };
  if (valor !== null && a.valor_maximo !== null && a.valor_maximo !== undefined
    && Number(valor) > Number(a.valor_maximo) + 0.009) {
    return { ok: false, motivo: 'valor acima do autorizado' };
  }

  return { ok: true, autorizacao: a };
}
