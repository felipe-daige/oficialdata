import { mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { join, normalize, resolve } from 'node:path';

import { CODIGO, ESTADO, FalhaRpa } from './erros.js';
import { log } from './log.js';
import { comPagina } from './navegador.js';

/**
 * Print da tela de uma origem que NÃO emite documento (CETESB, SIAM/MG).
 *
 * 🔴 **Não navega na origem — renderiza o HTML que o Laravel já baixou e arquivou.** A consulta
 * paga (ou, aqui, gratuita) já aconteceu; repetir a navegação no browser bateria de novo num
 * servidor público de graça e, pior, poderia trazer uma tela DIFERENTE da que virou resultado. O
 * que o cliente recebe tem de ser a imagem daqueles bytes, cujo SHA-256 está impresso no
 * comprovante — não de uma segunda visita.
 *
 * Por isso a página abre por `file://` sobre uma cópia do arquivo, com um `<base href>` injetado
 * para o CSS e as imagens do portal resolverem. É a única rede que a captura faz, e só para o
 * MESMO host da origem: qualquer outro destino é bloqueado na interceptação.
 *
 * A injeção do `<base>` é feita em `latin1` de propósito — em Node esse encoding mapeia byte a
 * byte, então o arquivo volta a disco idêntico exceto pela tag. O SIAM responde ISO-8859-1, e
 * decodificar como UTF-8 quebraria todo acento antes de virar imagem.
 */
const RAIZ = '/dados';

/** Caminho DENTRO do volume compartilhado, sem escapatória por `..`. */
export const caminhoSeguro = (relativo) => {
  const limpo = normalize(String(relativo ?? '')).replace(/^\/+/, '');
  const alvo = resolve(RAIZ, limpo);

  if (!alvo.startsWith(`${RAIZ}/`)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'caminho fora do volume compartilhado');
  }

  return alvo;
};

export const comBase = (buffer, baseUrl) => {
  const html = buffer.toString('latin1');
  const tag = `<base href="${String(baseUrl).replace(/"/g, '&quot;')}">`;
  const cabeca = html.match(/<head[^>]*>/i);

  const comTag = cabeca
    ? html.replace(cabeca[0], `${cabeca[0]}${tag}`)
    : `${tag}${html}`;

  return Buffer.from(comTag, 'latin1');
};

/**
 * Linhas do carimbo, na ordem em que aparecem na faixa. Pura de propósito: é o único pedaço
 * testável sem browser, e é onde mora a decisão do que a imagem carrega quando alguém a recorta
 * do PDF e cola em outro lugar. Rótulo curto à esquerda, valor à direita.
 *
 * @param {{url?: string, recebido_em?: string, sha256?: string, documento?: string, alvo?: string}} carimbo
 * @returns {Array<[string, string]>}
 */
export const linhasDoCarimbo = (carimbo = {}) => {
  const texto = (v) => String(v ?? '').trim();
  const linhas = [];

  const url = texto(carimbo.url);
  const recebido = texto(carimbo.recebido_em);
  const documento = texto(carimbo.documento);
  const alvo = texto(carimbo.alvo);
  const sha = texto(carimbo.sha256);

  if (url !== '') linhas.push(['Endereço', url]);
  if (recebido !== '') linhas.push(['Recebido em', recebido]);
  if (documento !== '') linhas.push(['Consulta de', alvo !== '' ? `${documento} — ${alvo}` : documento]);
  if (sha !== '') linhas.push(['SHA-256 dos bytes', sha]);

  return linhas;
};

/**
 * Roda DENTRO da página, depois do load. Serializada pelo puppeteer, então não pode fechar sobre
 * nada deste módulo — tudo entra por argumento.
 *
 * Faz duas coisas, ambas pensadas para o recorte: (1) prega uma faixa no topo com endereço, hora,
 * documento consultado e SHA-256 — a imagem sozinha passa a dizer de onde veio; (2) destaca as
 * ocorrências do documento no texto, para quem abre o comprovante não ter de caçar o alvo no meio
 * de dezenas de linhas.
 *
 * O destaque anda só em nó de TEXTO. Reescrever o HTML cru acertaria `value=`, `href=` e o próprio
 * `<script>`, e a imagem deixaria de ser a tela que a origem serviu.
 */
export const carimbarNoNavegador = ({ titulo, emissor, linhas, termos }) => {
  const doc = document;
  const corpo = doc.body;
  if (!corpo) return { linhas: 0, destaques: 0 };

  const faixa = doc.createElement('div');
  faixa.setAttribute('data-oficialdata-carimbo', '1');
  faixa.style.cssText = [
    'all:initial',
    'display:block',
    'box-sizing:border-box',
    'width:100%',
    'background:#0f172a',
    'color:#f8fafc',
    'font-family:Arial,Helvetica,sans-serif',
    'padding:12px 16px 14px',
    'border-bottom:4px solid #0f766e',
  ].join(';');

  const cabecalho = doc.createElement('div');
  cabecalho.style.cssText = 'all:initial;display:block;color:#5eead4;font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;margin-bottom:6px';
  cabecalho.textContent = `${emissor} · tela capturada da origem${titulo ? ` · ${titulo}` : ''}`;
  faixa.appendChild(cabecalho);

  for (const [rotulo, valor] of linhas) {
    const linha = doc.createElement('div');
    linha.style.cssText = 'all:initial;display:block;color:#f8fafc;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;word-break:break-all';

    const chave = doc.createElement('span');
    chave.style.cssText = 'all:initial;color:#94a3b8;font-family:Arial,Helvetica,sans-serif;font-size:12px';
    chave.textContent = `${rotulo}: `;

    const conteudo = doc.createElement('span');
    conteudo.style.cssText = 'all:initial;color:#f8fafc;font-family:"DejaVu Sans Mono",Consolas,monospace;font-size:12px';
    conteudo.textContent = valor;

    linha.appendChild(chave);
    linha.appendChild(conteudo);
    faixa.appendChild(linha);
  }

  corpo.insertBefore(faixa, corpo.firstChild);

  const alvos = (termos || [])
    .map((t) => String(t ?? '').trim())
    .filter((t) => t.length >= 4);

  if (alvos.length === 0) return { linhas: linhas.length, destaques: 0 };

  const padrao = new RegExp(
    alvos.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'),
    'gi',
  );

  const andarilho = doc.createTreeWalker(corpo, NodeFilter.SHOW_TEXT, {
    acceptNode: (no) => {
      const pai = no.parentElement;
      if (!pai || pai.closest('script,style,textarea,[data-oficialdata-carimbo]')) {
        return NodeFilter.FILTER_REJECT;
      }
      padrao.lastIndex = 0;

      return padrao.test(no.nodeValue || '') ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
    },
  });

  const nos = [];
  while (andarilho.nextNode() && nos.length < 300) nos.push(andarilho.currentNode);

  let destaques = 0;

  for (const no of nos) {
    const texto = no.nodeValue || '';
    const fragmento = doc.createDocumentFragment();
    let cursor = 0;
    padrao.lastIndex = 0;

    let achado = padrao.exec(texto);
    while (achado !== null) {
      if (achado.index > cursor) {
        fragmento.appendChild(doc.createTextNode(texto.slice(cursor, achado.index)));
      }

      const marca = doc.createElement('span');
      marca.style.cssText = 'all:initial;background:#fde68a;color:#0f172a;font-weight:bold;box-shadow:0 0 0 2px #f59e0b';
      marca.textContent = achado[0];
      fragmento.appendChild(marca);

      cursor = achado.index + achado[0].length;
      destaques += 1;
      achado = padrao.exec(texto);
    }

    if (cursor < texto.length) {
      fragmento.appendChild(doc.createTextNode(texto.slice(cursor)));
    }

    no.parentNode.replaceChild(fragmento, no);
  }

  return { linhas: linhas.length, destaques };
};

/**
 * Fatias de altura fixa, empilhadas. O A4 do comprovante não corta imagem entre páginas: uma
 * captura inteira de 4.000 px viraria uma tira ilegível espremida em 18 cm. Cada fatia vira uma
 * página do PDF, e o que passar do teto é declarado no papel pelo Laravel.
 */
const fatiar = async (page, { largura, alturaFatia, maxFatias }) => {
  const alturaTotal = await page.evaluate(
    () => Math.max(document.documentElement.scrollHeight, document.body?.scrollHeight ?? 0),
  );

  const necessarias = Math.max(1, Math.ceil(alturaTotal / alturaFatia));
  const fatias = Math.min(necessarias, maxFatias);
  const imagens = [];

  for (let i = 0; i < fatias; i += 1) {
    const y = i * alturaFatia;
    imagens.push(
      await page.screenshot({
        type: 'png',
        captureBeyondViewport: true,
        clip: { x: 0, y, width: largura, height: Math.min(alturaFatia, Math.max(1, alturaTotal - y)) },
      }),
    );
  }

  return { imagens, alturaTotal, cortado: necessarias > fatias };
};

/**
 * @param {{paginas: Array<{titulo?: string, arquivo: string, base_url?: string}>, destino: string,
 *          largura?: number, altura_fatia?: number, max_fatias?: number}} corpo
 */
export const capturar = async (corpo) => {
  const pedidas = Array.isArray(corpo.paginas) ? corpo.paginas.slice(0, 8) : [];
  if (pedidas.length === 0) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'nenhuma página para capturar');
  }

  const destino = caminhoSeguro(corpo.destino ?? 'app/rpa/captura');
  const largura = Math.min(2000, Math.max(800, Number(corpo.largura) || 1366));
  const alturaFatia = Math.min(3000, Math.max(600, Number(corpo.altura_fatia) || 1700));
  const maxFatias = Math.min(10, Math.max(1, Number(corpo.max_fatias) || 4));

  await mkdir(destino, { recursive: true });

  const capturas = [];

  for (const [indice, pedida] of pedidas.entries()) {
    const arquivo = caminhoSeguro(pedida.arquivo);
    const baseUrl = String(pedida.base_url ?? '');
    const hostPermitido = baseUrl === '' ? null : new URL(baseUrl).host;
    const temporario = join(destino, `origem-${indice}.html`);

    try {
      await writeFile(temporario, comBase(await readFile(arquivo), baseUrl), { mode: 0o640 });
    } catch (e) {
      log.aviso('página não pôde ser preparada', { arquivo: pedida.arquivo, erro: e.message });
      continue;
    }

    try {
      const saida = await comPagina(async (page) => {
        await page.setViewport({ width: largura, height: 900 });
        await page.setRequestInterception(true);

        page.on('request', (req) => {
          const url = req.url();
          if (url.startsWith('file://') || url.startsWith('data:')) return req.continue();
          // Assets do PRÓPRIO portal (folha de estilo, logo) tornam a imagem igual à tela real.
          // Qualquer outro host — analytics, CDN de terceiro — é ruído e rastro: barrado.
          if (hostPermitido !== null && new URL(url).host === hostPermitido) return req.continue();

          return req.abort();
        });

        await page.goto(`file://${temporario}`, { waitUntil: 'networkidle2' });

        // Carimbo ANTES de fatiar: ele entra no documento e conta na altura. Fora daqui a faixa
        // sairia por cima do conteúdo, e tapar dado da origem é pior do que não carimbar.
        const carimbo = await page.evaluate(carimbarNoNavegador, {
          titulo: String(pedida.titulo ?? ''),
          emissor: String(corpo.emissor ?? 'OficialData'),
          linhas: linhasDoCarimbo(pedida.carimbo ?? {}),
          termos: Array.isArray(pedida.destacar) ? pedida.destacar.slice(0, 8) : [],
        });

        return { ...(await fatiar(page, { largura, alturaFatia, maxFatias })), carimbo };
      });

      const arquivos = [];
      for (const [i, imagem] of saida.imagens.entries()) {
        const png = join(destino, `captura-${indice}-${i}.png`);
        await writeFile(png, imagem, { mode: 0o640 });
        arquivos.push(png.slice(RAIZ.length + 1));
      }

      capturas.push({
        titulo: String(pedida.titulo ?? ''),
        arquivo_origem: pedida.arquivo,
        arquivos,
        altura_total: saida.alturaTotal,
        cortado: saida.cortado,
        destaques: saida.carimbo?.destaques ?? 0,
      });
    } catch (e) {
      log.aviso('captura falhou', { arquivo: pedida.arquivo, erro: e.message });
    } finally {
      await rm(temporario, { force: true });
    }
  }

  if (capturas.length === 0) {
    return { estado: ESTADO.FALHA, codigo: CODIGO.DESCONHECIDO, capturas: [] };
  }

  return { estado: ESTADO.SUCESSO, capturas, destino: destino.slice(RAIZ.length + 1) };
};
