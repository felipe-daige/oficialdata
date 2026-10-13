import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { extrairControles } from './controles.js';
import { caiuNoLogin, urlDaPagina, urlDoDetalhe, urlDoFormulario } from './paginas.js';
import { redigir } from './redigir.js';
import { extrairTabelas } from './tabelas.js';

const PASTA = 'app/private/rpa/ridigital/espiar';

/**
 * Para onde o espiar vai e como o arquivo se chama. Puro, e valida ANTES de qualquer navegação: sem
 * `idPedido`, a listagem "Meus pedidos"; com ele, o DETALHE daquele pedido, onde ficam os anexos que
 * a listagem não mostra (F0, 2026-10-09). Com `formulario`, uma tela do PEDIDO de certidão, só por
 * GET (F4, 2026-10-13). O sufixo vira nome de arquivo, então só leva o que passou pela validação de
 * `urlDaPagina`/`urlDoDetalhe`/`urlDoFormulario`.
 */
export const alvoDoEspiar = ({ servico, idPedido = null, formulario = null, uf = null }) => {
  if (formulario !== null) {
    if (servico !== 'certidao' || idPedido !== null) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'tela de pedido existe só na certidão, e sem IDPedido');
    }
    const url = urlDoFormulario(formulario, uf);
    return { url, sufixo: `certidao-pedido-${formulario.replace(/\.aspx$/, '')}${uf === null ? '' : `-uf${uf}`}`,
      id_pedido: null, formulario };
  }
  if (idPedido === null) return { url: urlDaPagina(servico), sufixo: servico, id_pedido: null };

  const url = urlDoDetalhe(servico, idPedido);
  const id = String(idPedido);
  return { url, sufixo: `${servico}-detalhe-${id}`, id_pedido: id };
};

/**
 * F0: abre a listagem — ou, com `idPedido`, o detalhe de um pedido; ou, com `formulario`, uma tela do
 * pedido de certidão — e guarda HTML + tabelas (+ controles, na tela de pedido) REDIGIDOS no volume
 * `/dados` (= `storage/`). Não clica em nada e não envia formulário.
 */
export const espiar = async (page, { servico, idPedido = null, formulario = null, uf = null }) => {
  const inicio = Date.now();
  const alvo = alvoDoEspiar({ servico, idPedido, formulario, uf });
  await page.goto(alvo.url, { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) {
    const tela = formulario !== null ? 'a tela de pedido' : alvo.id_pedido === null ? 'a listagem' : 'o detalhe do pedido';
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, `${tela} do RI Digital mandou para o login`);
  }

  const tabelas = await page.evaluate(extrairTabelas);
  const controles = formulario !== null ? await page.evaluate(extrairControles) : null;
  const html = await page.content();
  const nome = `${new Date().toISOString().replace(/[:.]/g, '-')}-${alvo.sufixo}`;

  await mkdir(`/dados/${PASTA}`, { recursive: true });
  await writeFile(`/dados/${PASTA}/${nome}.html`, redigir(html));
  await writeFile(`/dados/${PASTA}/${nome}.json`,
    redigir(JSON.stringify(controles === null ? tabelas : { tabelas, controles }, null, 2)));

  return {
    estado: ESTADO.SUCESSO,
    servico,
    id_pedido: alvo.id_pedido,
    ...(formulario !== null ? { formulario, uf, campos: controles.campos.length, listas: controles.listas.length } : {}),
    url_final: page.url(),
    tabelas: tabelas.length,
    linhas: tabelas.reduce((n, t) => n + t.linhas.length, 0),
    html: `${PASTA}/${nome}.html`,
    json: `${PASTA}/${nome}.json`,
    duracao_ms: Date.now() - inicio,
  };
};
