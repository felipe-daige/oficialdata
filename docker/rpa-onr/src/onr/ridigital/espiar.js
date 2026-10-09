import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { redigir } from './redigir.js';
import { extrairTabelas } from './tabelas.js';

const PASTA = 'app/private/rpa/ridigital/espiar';

/** F0: abre a listagem e guarda HTML + tabelas REDIGIDOS no volume `/dados` (= `storage/`). Não clica em nada. */
export const espiar = async (page, { servico }) => {
  const inicio = Date.now();
  await page.goto(urlDaPagina(servico), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem do RI Digital mandou para o login');
  }

  const tabelas = await page.evaluate(extrairTabelas);
  const html = await page.content();
  const nome = `${new Date().toISOString().replace(/[:.]/g, '-')}-${servico}`;

  await mkdir(`/dados/${PASTA}`, { recursive: true });
  await writeFile(`/dados/${PASTA}/${nome}.html`, redigir(html));
  await writeFile(`/dados/${PASTA}/${nome}.json`, redigir(JSON.stringify(tabelas, null, 2)));

  return {
    estado: ESTADO.SUCESSO,
    servico,
    url_final: page.url(),
    tabelas: tabelas.length,
    linhas: tabelas.reduce((n, t) => n + t.linhas.length, 0),
    html: `${PASTA}/${nome}.html`,
    json: `${PASTA}/${nome}.json`,
    duracao_ms: Date.now() - inicio,
  };
};
