import { mkdir } from 'node:fs/promises';
import { join } from 'node:path';

import { caminhoSeguro } from './captura.js';
import { CODIGO, ESTADO, FalhaRpa } from './erros.js';
import { log } from './log.js';
import { aplicarPerfil, comPagina } from './navegador.js';

/**
 * Print da página do Portal da Transparência (CGU).
 *
 * 🔴 **Ao contrário de `captura.js`, isto NAVEGA na origem.** Lá o valor é fotografar os bytes que
 * o Laravel já arquivou; aqui o valor é o contrário — a página do órgão, montada pelo servidor
 * dele, com data da consulta, cabeçalho e origem dos dados. É o equivalente do `site_receipt` que a
 * revenda InfoSimples entrega, e a única peça que esta família de fontes admite: a API da CGU
 * devolve JSON e não existe certidão de CEAF em lugar nenhum.
 *
 * 🔴 **O portal está atrás do AWS WAF**, que responde `202`/`405` de corpo vazio a `curl` e abre um
 * puzzle visual de imagens ("escolha todos os chapéus") no navegador. Quem vence é o token do
 * CapSolver, resolvido no LARAVEL (`PortalWafToken`) e entregue aqui como cookie `aws-waf-token`.
 * Este módulo não fala com solucionador nenhum — recebe o cookie pronto e navega.
 *
 * ⚠️ O token nasce amarrado ao ENDEREÇO que o resolveu (mesma regra do hCaptcha e do Turnstile,
 * ver `config/rpa.php`). Por isso o Laravel resolve com o proxy BR e o contêiner sai por esse mesmo
 * proxy — dois endereços diferentes dão token bem formado que a origem recusa em silêncio.
 */
const HOST = 'portaldatransparencia.gov.br';

/** URL do portal, ou falha. Confinamento: esta rota serve o Portal da Transparência e nada mais. */
export const alvoDoPortal = (url) => {
  let alvo;
  try {
    alvo = new URL(String(url ?? ''));
  } catch {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'url inválida');
  }

  if (alvo.protocol !== 'https:' || (alvo.host !== HOST && !alvo.host.endsWith(`.${HOST}`))) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `host fora do Portal da Transparência: ${alvo.host}`);
  }

  return alvo;
};

/**
 * O WAF barrou?
 *
 * 🔴 São TRÊS caras do mesmo bloqueio, e todas medidas em 2026-09-05: `202` de corpo vazio na
 * navegação, `405` no `fetch` de dentro da página, e o título do desafio quando ele chega a
 * renderizar. Classificar só o `202` fazia o `405` passar por "a origem recusou a busca" — e aí o
 * Laravel desistia em vez de renovar o token, que é o que resolve.
 */
export const barradoPeloWaf = (status, titulo) =>
  status === 202 || status === 405 || /human verification|confirmar que você é humano/i.test(String(titulo ?? ''));

/**
 * @param {{url?: string, cookie?: string, destino?: string, rotulo?: string, espera_ms?: number}} corpo
 * @returns {Promise<{estado: string, arquivo: string, titulo: string, url: string}>}
 */
export const imprimirPortal = async (corpo) => {
  const url = alvoDoPortal(corpo.url).toString();

  const cookie = String(corpo.cookie ?? '').trim();
  const relativo = 'portal-transparencia';
  const destino = caminhoSeguro(join('app/rpa', relativo));
  const rotulo = String(corpo.rotulo ?? 'portal').replace(/[^A-Za-z0-9._-]/g, '-').slice(0, 60);
  const espera = Math.min(15000, Math.max(0, Number(corpo.espera_ms) || 3500));

  await mkdir(destino, { recursive: true });

  const nome = `${rotulo}-${Date.now()}.pdf`;
  const arquivo = join(destino, nome);

  const saida = await comPagina(async (page) => {
    await aplicarPerfil(page);

    if (cookie !== '') {
      await page.setCookie({ name: 'aws-waf-token', value: cookie, domain: HOST, path: '/' });
    }

    const resposta = await page.goto(url, { waitUntil: 'networkidle2', timeout: 90000 });
    const titulo = await page.title();

    // `202` de corpo vazio e o título do desafio são as duas caras do WAF. Vira CAPTCHA_VISIVEL
    // (409, "não repita sozinho"): insistir com o mesmo token só queima requisição.
    if (barradoPeloWaf(resposta?.status(), titulo)) {
      throw new FalhaRpa(CODIGO.CAPTCHA_VISIVEL, 'AWS WAF barrou a navegação — token ausente ou vencido');
    }

    if (!resposta?.ok()) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `portal respondeu HTTP ${resposta?.status()}`);
    }

    // A página é uma SPA: o servidor entrega a casca e o conteúdo chega por AJAX. Sem esta espera
    // o PDF sai com o esqueleto e nenhum dado — pior que não ter documento, porque parece um.
    await new Promise((resolver) => setTimeout(resolver, espera));

    await page.pdf({
      path: arquivo,
      format: 'A4',
      printBackground: true,
      margin: { top: '10mm', bottom: '10mm', left: '8mm', right: '8mm' },
    });

    return { titulo, url: page.url() };
  });

  log.info('portal da transparência impresso', { arquivo: nome, titulo: saida.titulo });

  // Caminho RELATIVO a `storage/app` — o volume é o mesmo nos dois contêineres, mas o RPA o monta
  // em `/dados` e o Laravel em `storage/`. Devolver o absoluto daqui produz um `arquivo_path` que
  // não abre em tela nenhuma (foi o defeito das certidões do TJMG até 2026-08-28).
  return {
    estado: ESTADO.SUCESSO,
    // Mesma convenção do `cndt/emissao.js` e do `tjmg/certidao.js`: relativo a `storage/app`,
    // começando em `rpa/`.
    arquivo: join('rpa', relativo, nome),
    titulo: saida.titulo,
    url: saida.url,
  };
};

/**
 * Lê o endpoint de resultados do portal DE DENTRO da página.
 *
 * 🔴 **Por que não sai um `Http::get` do Laravel.** Medido em 2026-09-05: com o MESMO cookie
 * `aws-waf-token`, o cliente HTTP leva `405` (a página do desafio) e o navegador leva `200`. O AWS
 * WAF não olha só o cookie — olha a impressão digital do cliente (TLS, ordem de cabeçalhos). Quem
 * tem o cookie E a cara de navegador é o chromium, então a busca sai daqui, pelo `fetch` da própria
 * página, com as credenciais dela.
 *
 * Devolve o corpo CRU. Quem interpreta, casa com o alvo e decide é o Laravel
 * (`PortalSancaoLocalizador`) — o contêiner não conhece CPF de ninguém.
 *
 * @param {{url?: string, cookie?: string, contexto_url?: string}} corpo
 * @returns {Promise<{estado: string, http: number, corpo: string}>}
 */
export const buscarNoPortal = async (corpo) => {
  const url = alvoDoPortal(corpo.url).toString();
  // A página que dá CONTEXTO ao `fetch` (mesma origem, cookies, referer). Sem abrir uma página do
  // portal antes, o `fetch` sairia de `about:blank` e o WAF trataria como requisição solta.
  const contexto = alvoDoPortal(corpo.contexto_url ?? `https://${HOST}/sancoes/consulta`).toString();
  const cookie = String(corpo.cookie ?? '').trim();

  return comPagina(async (page) => {
    await aplicarPerfil(page);

    if (cookie !== '') {
      await page.setCookie({ name: 'aws-waf-token', value: cookie, domain: HOST, path: '/' });
    }

    const resposta = await page.goto(contexto, { waitUntil: 'domcontentloaded', timeout: 90000 });
    const titulo = await page.title();

    if (barradoPeloWaf(resposta?.status(), titulo)) {
      throw new FalhaRpa(CODIGO.CAPTCHA_VISIVEL, 'AWS WAF barrou a navegação — token ausente ou vencido');
    }

    const saida = await page.evaluate(async (alvo) => {
      const r = await fetch(alvo, {
        credentials: 'include',
        headers: { Accept: 'application/json, text/javascript, */*; q=0.01', 'X-Requested-With': 'XMLHttpRequest' },
      });

      return { http: r.status, corpo: (await r.text()).slice(0, 400000) };
    }, url);

    if (barradoPeloWaf(saida.http, '')) {
      throw new FalhaRpa(CODIGO.CAPTCHA_VISIVEL, 'AWS WAF barrou a busca — token vencido no meio do caminho');
    }

    log.info('portal da transparência: busca lida', { http: saida.http, bytes: saida.corpo.length });

    return { estado: ESTADO.SUCESSO, http: saida.http, corpo: saida.corpo };
  });
};
