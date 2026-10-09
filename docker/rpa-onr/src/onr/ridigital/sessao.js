import { contaOnr } from '../../config.js';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { carregarSessao } from '../../sessao.js';

/**
 * Sessão das rotas de LEITURA do RI Digital (espiar, listagens, documentos): restaura o jar que já
 * está guardado e NUNCA loga. Mesmo contrato das leituras do PNB (`cunharToken`, em pnb.js).
 * docs/provedores/onr/robos-matricula-certidao.md §3.3: o robô novo só usa a sessão que existe.
 *
 * Por que não `garantirSessao`: ele é a porta do LOGIN. Com jar ausente, vencido ou além de 80% do
 * TTL ele abre `Acesso.aspx`, clica no certificado e espera até 45 s; se o portal recusar, o desfecho
 * é `CREDENCIAL_RECUSADA` (que pede humano, e não é "sessão caída"); se aceitar, regrava o jar por
 * cima do que um humano importou. Uma rota que só lê não pode abrir login na produção, nem segurar a
 * fila serial da conta com ele.
 *
 * Também não olha a validade do jar (`estadoSessao`): quem diz se a sessão ainda vale é o portal, e
 * o chamador reconhece o "não vale" pelo redirect ao login (`caiuNoLogin`).
 *
 * Sem jar guardado (ou jar descartado, sem cookies): `SESSAO_EXPIRADA`. Quem reabre é a manutenção
 * da sessão ou um humano (`rpa:sessao-importar`), nunca esta rota.
 */
export const restaurarSessao = async (page) => {
  const jar = await carregarSessao(contaOnr());
  if (!jar?.cookies?.length) {
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'sem sessão guardada do RI Digital — esta rota só lê e não faz login; reimporte a sessão (rpa:sessao-importar)',
    );
  }

  const ctx = page.browserContext();
  if (typeof ctx?.setCookie === 'function') {
    await ctx.setCookie(...jar.cookies);
  } else {
    await page.setCookie(...jar.cookies);
  }
};
