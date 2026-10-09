import { createHash } from 'node:crypto';
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { ehPdf, provaDoTexto, textoDoPdf } from './prova.js';

/**
 * Baixa UM anexo de "Meus pedidos" do RI Digital, escolhido pelo ID dele — nunca pela posição na tela.
 * docs/provedores/onr/robos-matricula-certidao.md
 *
 * É LEITURA pura: abre a listagem com a sessão que já existe, acha o botão cujo atributo carrega o id
 * do anexo e clica nele. Não pede e não paga: o único clique é o do download daquele anexo.
 *
 * O PDF vai para o volume `/dados` (= `storage/` do Laravel), sob `app/private/` — o disco `local`.
 * Por isso `arquivo` volta RELATIVO a esse disco: o Laravel o lê por `Storage::disk('local')` sem
 * saber de onde veio. Junto vão `bytes`, `sha256` e a `prova`: o veredito sobre "este PDF é o
 * documento?" sai daqui, onde o texto acabou de ser extraído, e não de uma segunda leitura lá.
 */

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Copiada de `docker/rpa/src/ceat/comum.js` — o `rpa-onr` é imagem DELTA sobre outra base, e o
 * `ceat/comum.js` dela não é garantido igual ao da árvore.
 */
export const pastaDeDownload = async (page) => {
  const pasta = mkdtempSync('/tmp/ri-dl-');
  const cdp = await page.createCDPSession();
  // 🔴 `Browser.setDownloadBehavior` é do NAVEGADOR, não da aba: sem `browserContextId` ele vale só
  // para o contexto PADRÃO. `comPagina` roda SEMPRE num contexto isolado, e ali o comando "passa" sem
  // erro e o arquivo não cai na pasta nem em lugar nenhum (medido em 2026-10-09, Chrome 153, portal
  // simulado: sem o id nenhum dos 2 downloads chegou à pasta; com o id, todos). A cópia do
  // `ceat/comum.js` nunca viu isso porque o CEAT sobe um Chrome próprio e baixa no contexto padrão.
  // `id` é `undefined` no contexto padrão — aí o campo some.
  const browserContextId = page.browserContext().id;
  await cdp
    .send('Browser.setDownloadBehavior', {
      behavior: 'allow',
      downloadPath: pasta,
      ...(browserContextId ? { browserContextId } : {}),
    })
    .catch(() => {});
  const vistos = new Set();

  const esperarNovo = async (ms) => {
    const limite = Date.now() + ms;
    while (Date.now() < limite) {
      const pdf = readdirSync(pasta).find((n) => /\.pdf$/i.test(n) && !vistos.has(n));
      if (pdf) {
        await dormir(500);
        const b = readFileSync(join(pasta, pdf));
        if (ehPdf(b)) { vistos.add(pdf); return b; }
      }
      await dormir(500);
    }
    return null;
  };

  return { esperarNovo, limpar: () => { try { rmSync(pasta, { recursive: true, force: true }); } catch { /* /tmp */ } } };
};

/** O link/botão de download cujo atributo carrega o id do anexo. Null = anexo não está na tela. */
const acaoDoAnexo = async (page, anexoId) => {
  for (const h of await page.$$('a, input[type="image"], input[type="submit"], input[type="button"], button')) {
    const atributos = await h.evaluate((el) =>
      ['href', 'onclick', 'id', 'name', 'value', 'title'].map((a) => el.getAttribute(a) ?? '').join(' '),
    );
    if (atributos.includes(anexoId)) return h;
  }
  return null;
};

export const baixarAnexo = async (page, { servico, protocolo, anexoId }) => {
  if (!/^\d{7,}$/.test(String(anexoId ?? ''))) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'anexo_id inválido');
  if (!/^[A-Z0-9]{6,20}$/i.test(String(protocolo ?? ''))) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo inválido');

  const inicio = Date.now();
  await page.goto(urlDaPagina(servico), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem do RI Digital mandou para o login');

  const pasta = await pastaDeDownload(page);
  try {
    const acao = await acaoDoAnexo(page, String(anexoId));
    if (!acao) return { estado: ESTADO.VAZIO, servico, protocolo, anexo_id: anexoId, motivo: 'anexo fora da listagem' };

    await acao.click();
    const bytes = await pasta.esperarNovo(60000);
    if (!bytes) throw new FalhaRpa(CODIGO.TIMEOUT, 'o download do anexo não terminou em 60 s');

    const arquivo = `rpa/ridigital/${servico}/${protocolo}/${anexoId}.pdf`;
    const absoluto = `/dados/app/private/${arquivo}`;
    await mkdir(absoluto.slice(0, absoluto.lastIndexOf('/')), { recursive: true });
    await writeFile(absoluto, bytes);

    return {
      estado: ESTADO.SUCESSO,
      servico,
      protocolo,
      anexo_id: String(anexoId),
      arquivo,
      bytes: bytes.length,
      sha256: createHash('sha256').update(bytes).digest('hex'),
      prova: provaDoTexto(servico, await textoDoPdf(absoluto)),
      duracao_ms: Date.now() - inicio,
    };
  } finally {
    pasta.limpar();
  }
};
