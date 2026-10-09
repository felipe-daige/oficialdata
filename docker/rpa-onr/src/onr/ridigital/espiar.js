import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina, urlDoDetalhe } from './paginas.js';
import { redigir } from './redigir.js';
import { extrairTabelas } from './tabelas.js';

const PASTA = 'app/private/rpa/ridigital/espiar';

/**
 * Para onde o espiar vai e como o arquivo se chama. Puro, e valida ANTES de qualquer navegação: sem
 * `idPedido`, a listagem "Meus pedidos"; com ele, o DETALHE daquele pedido, onde ficam os anexos que
 * a listagem não mostra (F0, 2026-10-09). O sufixo vira nome de arquivo, então só leva o que passou
 * pela validação de `urlDaPagina`/`urlDoDetalhe`.
 */
export const alvoDoEspiar = ({ servico, idPedido = null }) => {
  if (idPedido === null) return { url: urlDaPagina(servico), sufixo: servico, id_pedido: null };

  const url = urlDoDetalhe(servico, idPedido);
  const id = String(idPedido);
  return { url, sufixo: `${servico}-detalhe-${id}`, id_pedido: id };
};

/**
 * F0: abre a listagem — ou, com `idPedido`, o detalhe de um pedido — e guarda HTML + tabelas
 * REDIGIDOS no volume `/dados` (= `storage/`). Não clica em nada.
 */
export const espiar = async (page, { servico, idPedido = null }) => {
  const inicio = Date.now();
  const alvo = alvoDoEspiar({ servico, idPedido });
  await page.goto(alvo.url, { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) {
    const tela = alvo.id_pedido === null ? 'a listagem' : 'o detalhe do pedido';
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, `${tela} do RI Digital mandou para o login`);
  }

  const tabelas = await page.evaluate(extrairTabelas);
  const html = await page.content();
  const nome = `${new Date().toISOString().replace(/[:.]/g, '-')}-${alvo.sufixo}`;

  await mkdir(`/dados/${PASTA}`, { recursive: true });
  await writeFile(`/dados/${PASTA}/${nome}.html`, redigir(html));
  await writeFile(`/dados/${PASTA}/${nome}.json`, redigir(JSON.stringify(tabelas, null, 2)));

  return {
    estado: ESTADO.SUCESSO,
    servico,
    id_pedido: alvo.id_pedido,
    url_final: page.url(),
    tabelas: tabelas.length,
    linhas: tabelas.reduce((n, t) => n + t.linhas.length, 0),
    html: `${PASTA}/${nome}.html`,
    json: `${PASTA}/${nome}.json`,
    duracao_ms: Date.now() - inicio,
  };
};
