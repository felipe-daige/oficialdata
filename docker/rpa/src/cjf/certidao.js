/**
 * Certidão Unificada da Justiça Federal (**CJF**) — cível e criminal dos TRFs 1 a 5, sem login.
 *
 * Caminho DIRETO das `certidao_trf` / `certidao_trf_criminal`, que até aqui saíam pela revenda
 * (InfoSimples `tribunal/trf/cert-unificada`, R$ 0,23 médio no ledger). Aqui o custo de provedor é
 * R$ 0: a certidão é gratuita na origem (Res. CJF 680/2020) e não há captcha a pagar.
 *
 * Contrato medido em 2026-09-27 no bundle `main-es2015.2be12d0c…` (Angular), sem sessão:
 *
 *   GET  {API}/orgaos                          → [{sigla:'TRF-1', status:'UP', habilitado:true}, …]
 *   POST {API}/certidoes                       → {id, dataHoraCriacao}
 *        corpo {nomeSocial, cpfCnpj, tipo: CIV|CRIM|ELE, orgaos:[siglas], emailSolicitante}
 *        header `g-recaptcha-response`
 *   GET  {API}/certidoes/{id}/sse/pdf          → SSE; UMA mensagem `data:` = o PDF em base64
 *
 * 🔴 **O reCAPTCHA v3 está DESLIGADO no front** (`{enabled:!1, siteKey:"6LfB_Hgs…"}`): o header
 * vai vazio e o backend aceita. É uma chave que eles podem virar sem aviso — o dia em que virar, o
 * POST passa a ser recusado e a falha sai `CAPTCHA_VISIVEL`, não "nada consta". Ver o doc do alvo.
 *
 * 🔴 **Por que NAVEGADOR e não HTTP:** a borda é um F5 ASM. Medido: `curl` com os mesmos headers lê
 * `/orgaos`, mas o POST com corpo de verdade leva "Solicitação Rejeitada" (HTML, `200`) — e depois
 * de três rejeições o IP inteiro fica recusado por alguns minutos, inclusive nas leituras que
 * passavam. O mesmo POST feito de DENTRO da página do front, pelo Chrome da casa e do mesmo IP de
 * datacenter, passou nas três tentativas. Não há proxy envolvido.
 *
 * ⚠️ **O SSE morre no gateway aos 30 s** (`504`), e o front trata esse erro como "vai por e-mail
 * em até 6 h" (`prazo-envio-resposta` = 21600 s). A certidão limpa chegou em 10–24 s; a que não
 * sai pela internet nunca chega pelo SSE, só um e-mail dizendo "não foi possível gerar". Por isso
 * a ausência de PDF aqui NÃO é falha do robô: é devolvida como `pdf: false` para o Laravel abrir o
 * pedido por e-mail (o endereço do pedido é dele, e é por ele que o PDF tardio casa de volta).
 *
 * ⚠️ **A certidão pode sair PARCIAL** — medido: o cível do mesmo CNPJ veio só com TRF1/3/5, e o
 * e-mail listou TRF2 e TRF4 como "não foi possível gerar"; o criminal, 30 s depois, veio com os 5.
 * O PDF traz uma folha por região, então as regiões que faltam saem do próprio texto. Faltou
 * alguma, o robô pede de novo SÓ as que faltaram (a API aceita o subconjunto) e junta os PDFs.
 *
 * O robô não decide veredito: devolve texto cru e as regiões presentes. Quem lê "NÃO CONSTAM" é o
 * Laravel (`CertidaoTrfDiretaFonteBase`), pela regra da casa.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { comPagina } from '../navegador.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const FRONT = 'https://certidao-unificada.cjf.jus.br/#/solicitacao-certidao';
const API = 'https://certidao-unificada-backend.cjf.jus.br/api';

/** Abaixo dos 30 s em que o gateway deles derruba o SSE com `504`. */
const ESPERA_SSE_MS = 28000;

const TIPOS = { CIV: 'CIV', CRIM: 'CRIM', ELE: 'ELE' };

/**
 * Regiões cujas folhas estão no texto do PDF, como sigla da API (`TRF-1`…).
 *
 * Cada região é uma folha com o cabeçalho "TRIBUNAL REGIONAL FEDERAL DA Nª REGIÃO". O `ª` e o `Ã`
 * variam com a extração (pdftotext já devolveu `1a` e `REGIAO` noutras origens), então o padrão
 * tolera as duas grafias.
 */
export const regioesNoTexto = (texto) => {
  const achadas = new Set();
  for (const m of String(texto ?? '').matchAll(/TRIBUNAL\s+REGIONAL\s+FEDERAL\s+DA\s+(\d)\s*[ªºaAo°]?\s*REGI[ÃA]O/giu)) {
    achadas.add(`TRF-${m[1]}`);
  }
  return [...achadas].sort();
};

/**
 * Ordem das PÁGINAS para o PDF sair TRF1 → TRF5, dado o texto de cada página.
 *
 * Página sem cabeçalho de região é continuação da anterior (uma folha pode ocupar duas páginas)
 * e acompanha a região dela. Dentro da mesma região a ordem original é mantida. Sem nenhum
 * cabeçalho, devolve a ordem original — reordenar às cegas embaralharia o documento.
 *
 * @param {string[]} textosPorPagina
 * @returns {number[]} índices (0-based) na ordem de saída
 */
export const ordemDasPaginas = (textosPorPagina) => {
  let regiaoAtual = null;
  const rotulos = textosPorPagina.map((texto) => {
    const achada = regioesNoTexto(texto)[0] ?? null;
    if (achada !== null) regiaoAtual = achada;
    return regiaoAtual;
  });

  if (rotulos.every((r) => r === null)) return textosPorPagina.map((_, i) => i);

  // Páginas antes do primeiro cabeçalho ficam no topo (não há o que ordenar nelas).
  const peso = (r) => (r === null ? 0 : Number(r.slice(4)));
  return rotulos
    .map((r, i) => ({ i, p: peso(r) }))
    .sort((a, b) => a.p - b.p || a.i - b.i)
    .map((x) => x.i);
};

/** Reescreve o PDF com as folhas na ordem TRF1 → TRF5. Falhou algo, o arquivo fica como estava. */
export const ordenarPorRegiao = (arquivo) => {
  const dir = mkdtempSync(join(tmpdir(), 'cjf-ordem-'));
  try {
    execFileSync('pdfseparate', [arquivo, join(dir, 'p-%d.pdf')], { timeout: 20000 });
    const total = Number((execFileSync('pdfinfo', [arquivo], { encoding: 'utf8' }).match(/Pages:\s+(\d+)/) ?? [])[1] ?? 0);
    if (total < 2) return false;

    const textos = Array.from({ length: total }, (_, i) =>
      execFileSync('pdftotext', ['-f', String(i + 1), '-l', String(i + 1), '-layout', arquivo, '-'], { encoding: 'utf8', timeout: 20000 }));
    const ordem = ordemDasPaginas(textos);
    if (ordem.every((v, i) => v === i)) return false; // já está em ordem

    const saida = join(dir, 'ordenado.pdf');
    execFileSync('pdfunite', [...ordem.map((i) => join(dir, `p-${i + 1}.pdf`)), saida], { timeout: 20000 });
    // Reescreve o conteúdo, não renomeia nem copia: o temporário está em /tmp e o arquivo no volume
    // (outro filesystem → EXDEV), e `copyFile` tenta preservar o modo (EPERM em arquivo de outro dono).
    writeFileSync(arquivo, readFileSync(saida));
    return true;
  } catch (e) {
    log.info('cjf: não foi possível reordenar o PDF por região', { erro: e.message });
    return false;
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
};

/** Órgãos que o próprio portal diz estarem de pé — o mesmo filtro que o front aplica. */
export const orgaosDisponiveis = (lista) =>
  (Array.isArray(lista) ? lista : [])
    .filter((o) => o && o.habilitado !== false && String(o.status ?? '').toUpperCase() === 'UP')
    .map((o) => String(o.sigla))
    .filter((s) => /^TRF-\d$/.test(s))
    .sort();

/** "Solicitação Rejeitada" do F5 chega com `200` e corpo HTML — o status não prova nada. */
export const rejeitadoPeloWaf = (corpo) => /Solicita..o Rejeitada|URL solicitada foi rejeitada/i.test(String(corpo ?? ''));

/**
 * Dentro da página: pede a certidão e espera o PDF pelo SSE.
 *
 * Roda em `page.evaluate`, então não enxerga nada deste módulo — tudo entra por argumento.
 */
const pedirNaPagina = async (page, args) => {
  try {
    return await avaliarNaPagina(page, args);
  } catch (e) {
    // `Failed to fetch` = resposta sem CORS, que é a cara da recusa do F5 vista de dentro da página.
    if (/Failed to fetch|NetworkError/i.test(e?.message ?? '')) {
      throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, 'A borda do CJF recusou a chamada (sem resposta legível).', { recuperavel: true });
    }
    throw e;
  }
};

const avaliarNaPagina = async (page, { api, corpo, esperaMs, lerOrgaos }) =>
  page.evaluate(async ({ api, corpo, esperaMs, lerOrgaos }) => {
    const out = {};
    if (lerOrgaos) {
      const r = await fetch(`${api}/orgaos`);
      out.orgaos = { http: r.status, corpo: (await r.text()).slice(0, 20000) };
      return out;
    }

    const r = await fetch(`${api}/certidoes`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'g-recaptcha-response': '' },
      body: JSON.stringify(corpo),
    });
    out.post = { http: r.status, corpo: (await r.text()).slice(0, 2000) };

    let id = null;
    try { id = JSON.parse(out.post.corpo).id ?? null; } catch { /* corpo não-JSON: o Node decide */ }
    if (!id) return out;
    out.id = id;

    const t0 = performance.now();
    out.sse = await new Promise((resolve) => {
      const es = new EventSource(`${api}/certidoes/${id}/sse/pdf`);
      const fim = setTimeout(() => { es.close(); resolve({ desfecho: 'tempo' }); }, esperaMs);
      es.onmessage = (e) => { clearTimeout(fim); es.close(); resolve({ desfecho: 'pdf', base64: e.data }); };
      es.onerror = () => { clearTimeout(fim); es.close(); resolve({ desfecho: 'erro' }); };
    });
    out.sse.ms = Math.round(performance.now() - t0);
    return out;
  }, { api, corpo, esperaMs, lerOrgaos });

const pdftotext = (arquivo) => {
  try {
    return execFileSync('pdftotext', ['-layout', arquivo, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
  } catch (e) {
    log.info('cjf: pdftotext falhou', { erro: e.message });
    return '';
  }
};

/** Valida um pedido e devolve-o normalizado, ou lança `FORMA_INESPERADA`. */
const pedidoValido = (p, documento) => {
  const tipo = TIPOS[String(p.tipo ?? '').toUpperCase()];
  const email = String(p.email ?? '').trim();

  if (!tipo || ![11, 14].includes(documento.length) || !/^[^@\s]+@[^@\s]+$/.test(email)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'CJF exige tipo CIV|CRIM|ELE, CPF/CNPJ e o e-mail do pedido.');
  }

  return { ...p, tipo, email };
};

/**
 * Abre o front e devolve os TRFs de pé, lidos da resposta que o PRÓPRIO front buscou.
 *
 * 🔴 Esperar a chamada do front a `/orgaos` responder antes do nosso `fetch`. Medido em 2026-09-28:
 * disparar assim que o Angular monta dá `TypeError: Failed to fetch` — a recusa do F5 chega sem
 * cabeçalho CORS e o navegador a esconde. Depois que o front conversou com a borda, o `fetch` passa.
 * ⚡ Reaproveitar a resposta (sem 2ª chamada e sem espera fixa) economizou ~1,8 s por certidão.
 */
const abrirFront = async (page) => {
  const frontFalou = page.waitForResponse((r) => r.url().startsWith(`${API}/orgaos`), { timeout: 30000 })
    .catch(() => null);
  await page.goto(FRONT, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const respostaFront = await frontFalou;

  let corpoOrgaos = null;
  try { corpoOrgaos = respostaFront?.ok() ? await respostaFront.text() : null; } catch { /* lê abaixo */ }
  if (corpoOrgaos === null) {
    await new Promise((r) => setTimeout(r, 1500));
    corpoOrgaos = (await pedirNaPagina(page, { api: API, lerOrgaos: true })).orgaos?.corpo ?? '';
  }
  if (rejeitadoPeloWaf(corpoOrgaos)) {
    throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, 'A borda do CJF recusou a leitura dos órgãos.', { recuperavel: true });
  }

  let orgaos = [];
  try { orgaos = orgaosDisponiveis(JSON.parse(corpoOrgaos)); } catch { /* cai abaixo */ }
  if (orgaos.length === 0) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'Nenhum TRF está disponível na Certidão Unificada agora.', { recuperavel: true });
  }

  return orgaos;
};

/** Um pedido (um tipo) na página já aberta: POST, SSE, PDF no volume, ordenado TRF1 → TRF5. */
const emitir = async (page, disponiveis, documento, p) => {
  let orgaos = disponiveis;
  // Reconsulta: só as regiões pedidas, e só as que o portal diz estarem de pé.
  if (Array.isArray(p.orgaos) && p.orgaos.length > 0) {
    const pedidas = p.orgaos.map(String);
    orgaos = orgaos.filter((o) => pedidas.includes(o));
    if (orgaos.length === 0) {
      throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `Os TRFs pedidos (${pedidas.join(', ')}) não estão disponíveis no portal agora.`, { recuperavel: true });
    }
  }

  const relativo = join('rpa', 'cjf');
  mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
  const base = `cjf-${p.tipo.toLowerCase()}-${documento}-${Date.now()}`;

  // UMA tentativa. O repedido imediato das regiões faltantes foi medido 6 vezes em 2026-09-27/28 e
  // não entregou nenhuma — o CJF responde "não foi possível gerar" em 3 s. Quem insiste é o
  // Laravel, HORAS depois (`ComplementarCertidaoCjfJob`), passando `orgaos` e `anexar_a`.
  const r = await pedirNaPagina(page, {
    api: API,
    esperaMs: ESPERA_SSE_MS,
    corpo: { nomeSocial: String(p.nome_social ?? ''), cpfCnpj: documento, tipo: p.tipo, orgaos, emailSolicitante: p.email },
  });

  if (rejeitadoPeloWaf(r.post?.corpo)) {
    throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, 'A borda do CJF recusou o pedido da certidão.', { recuperavel: true });
  }
  if (!r.id) {
    // 4xx da aplicação (ex.: eleitoral para CNPJ) é resposta DELES, não defeito nosso.
    const msg = (() => { try { const j = JSON.parse(r.post?.corpo ?? ''); return j.detail ?? j.message; } catch { return null; } })();
    throw new FalhaRpa(
      r.post?.http >= 500 ? CODIGO.FONTE_EM_MANUTENCAO : CODIGO.FORMA_INESPERADA,
      `O CJF não aceitou o pedido (HTTP ${r.post?.http}): ${msg ?? String(r.post?.corpo ?? '').slice(0, 160)}`,
      { recuperavel: (r.post?.http ?? 0) >= 500 },
    );
  }

  const tentativas = [{ id: r.id, orgaos, desfecho: r.sse?.desfecho, ms: r.sse?.ms }];
  const bytes = r.sse?.desfecho === 'pdf' ? Buffer.from(String(r.sse.base64 ?? ''), 'base64') : null;

  // Não saiu na hora: o resto vem por e-mail, ao endereço do pedido.
  if (bytes === null || bytes.subarray(0, 4).toString('latin1') !== '%PDF') {
    return { estado: ESTADO.SUCESSO, pdf: false, tipo: p.tipo, orgaos_pedidos: orgaos, orgaos_emitidos: [], tentativas };
  }

  const parte = caminhoSeguro(join('app', relativo, `${base}-p1.pdf`));
  writeFileSync(parte, bytes);

  const final = caminhoSeguro(join('app', relativo, `${base}.pdf`));
  const anterior = String(p.anexar_a ?? '').trim();
  if (anterior !== '') {
    // O documento que o cliente já tem vem PRIMEIRO; as folhas novas entram atrás dele. O anterior
    // é do Laravel (comprovante adotado): nunca apagar, só a nossa parte.
    execFileSync('pdfunite', [caminhoSeguro(join('app', anterior)), parte, final], { timeout: 20000 });
    rmSync(parte, { force: true });
  } else {
    renameSync(parte, final);
  }

  // TRF1 → TRF5 sempre: depois de juntar a reconsulta as folhas novas estariam no fim.
  ordenarPorRegiao(final);
  const texto = pdftotext(final);

  return {
    estado: ESTADO.SUCESSO,
    pdf: true,
    tipo: p.tipo,
    // Caminho RELATIVO a `storage/app` — o `ProcessarConsultaJob` adota para `comprovantes/`.
    arquivo: join(relativo, `${base}.pdf`),
    texto: texto.replace(/[ \t]+/g, ' ').trim().slice(0, 30000),
    orgaos_pedidos: orgaos,
    orgaos_emitidos: regioesNoTexto(texto),
    tentativas,
  };
};

/**
 * Pede a certidão unificada — UMA (`tipo` + `email`) ou VÁRIAS do mesmo documento (`pedidos`).
 *
 * ⚡ `pedidos` roda os tipos EM PARALELO na mesma página. Medido em 2026-09-28 (CPF, cível +
 * criminal + eleitoral, 2 rodadas): 9,7–10,5 s em paralelo contra 20,3–24,6 s em sequência — o CJF
 * processa os pedidos simultâneos sem ficar mais lento. Cada tipo responde por si: falha de um
 * (ex.: eleitoral recusada para CNPJ) volta como `FALHA` no seu lugar, sem derrubar os outros.
 *
 * @param {object} corpo
 * @param {string} corpo.documento  CPF ou CNPJ, só dígitos
 * @param {'CIV'|'CRIM'|'ELE'} [corpo.tipo]  ELE (fins eleitorais) só aceita CPF — o CJF recusa CNPJ com 400
 * @param {string} [corpo.email]    endereço DE SISTEMA do pedido (o Laravel gera; nunca o do cliente)
 * @param {Array<{tipo: string, email: string}>} [corpo.pedidos]  vários tipos de uma vez
 * @param {string} [corpo.nome_social]
 * @param {string[]} [corpo.orgaos]   só estes TRFs (`TRF-3`…) — a RECONSULTA das regiões que faltaram
 * @param {string} [corpo.anexar_a]   PDF já entregue (relativo a `storage/app`) ao qual o novo é JUNTADO
 */
export const pedirCertidao = async (corpo) => {
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');

  if (Array.isArray(corpo.pedidos) && corpo.pedidos.length > 0) {
    const pedidos = corpo.pedidos.map((p) => pedidoValido({ ...p, nome_social: corpo.nome_social }, documento));

    return comPagina(async (page) => {
      const disponiveis = await abrirFront(page);
      const saidas = await Promise.allSettled(pedidos.map((p) => emitir(page, disponiveis, documento, p)));

      return {
        estado: ESTADO.SUCESSO,
        resultados: Object.fromEntries(pedidos.map((p, i) => [
          p.tipo,
          saidas[i].status === 'fulfilled'
            ? saidas[i].value
            : (saidas[i].reason instanceof FalhaRpa
              ? saidas[i].reason.paraJson()
              : { estado: ESTADO.FALHA, codigo: CODIGO.DESCONHECIDO, mensagem: String(saidas[i].reason?.message ?? saidas[i].reason), recuperavel: true }),
        ])),
      };
    });
  }

  const pedido = pedidoValido(corpo, documento);

  return comPagina(async (page) => emitir(page, await abrirFront(page), documento, pedido));
};
