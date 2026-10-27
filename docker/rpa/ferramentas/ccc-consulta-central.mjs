/** Consulta gratuita CCC pelo contrato central; nenhum login ou resolução de desafio. */
import { validarPedido, UFS, interpretar, lerPaginaCcc } from './ccc-atendente.mjs';
const entrada = 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC';
export async function consultarCccCentral(page, bruto, { dormir = ms => new Promise(r => setTimeout(r, ms)), tentativas = 30 } = {}) {
  const pedido = validarPedido(bruto);
  if (pedido.erro) throw Error('PEDIDO_INVALIDO');
  await page.goto(entrada);
  let url = new URL(await page.lerUrl());
  if (url.origin !== new URL(entrada).origin || !/^\/nfe\/ccc\/?$/i.test(url.pathname)) {
    return { status: 'sessao_expirada', registros: [], mensagem: 'Autenticação CCC necessária' };
  }
  const valores = { CodUf: UFS[pedido.uf], Ambiente: '1', TipoInscrMf: pedido.tipo, CodInscrMf: pedido.documento };
  const preenchido = await page.avaliar(`(() => {
    const valores = ${JSON.stringify(valores)};
    for (const [nome, valor] of Object.entries(valores)) {
      const e = document.querySelector('[name="' + nome + '"]');
      if (!e || e.disabled) return false;
      e.value = valor;
      e.dispatchEvent(new Event('input', {bubbles:true}));
      e.dispatchEvent(new Event('change', {bubbles:true}));
      if (e.value !== valor) return false;
    }
    return true;
  })()`);
  if (!preenchido) throw Error('FORMULARIO_CCC_INCOMPATIVEL');
  // Marca o documento atual; não interpretar tabela anterior durante a navegação.
  await page.avaliar('window.__cccDocumentoAnterior = true');
  // Chrome GUI pode ignorar o clique CDP na aba em segundo plano. O lease
  // serializa a interação; trazemos somente a aba exclusiva desta consulta.
  await page.bringToFront();
  await page.clicar('#BtnPesquisarCodInscrMf');
  for (let i = 0; i < tentativas; i++) {
    await dormir(1000);
    const novo = await page.avaliar('!window.__cccDocumentoAnterior && document.readyState === "complete"').catch(() => false);
    if (!novo) continue;
    url = new URL(await page.lerUrl());
    if (url.origin !== new URL(entrada).origin) return { status: 'sessao_expirada', registros: [], mensagem: 'Autenticação CCC necessária' };
    return interpretar({ caminho: url.pathname, ...await page.avaliar(`(${lerPaginaCcc.toString()})()`) });
  }
  throw Error('CCC_RESULTADO_NAO_CONFIRMADO');
}
