/** SIDEB: POST HTML e GET Baixar no perfil exclusivo, sem login ou retry. */
import { createHash } from 'node:crypto';
export const ORIGEM = 'https://www4.fazenda.sp.gov.br';
export const RAIZ = '/SIDEB/CertidaoNegativaDebitos';
export const RESULTADO_CPEN = 'PositivaComEfeitoNegativo';
export const CNPJ = '63112970000107';

/** DV do CNPJ numérico; o SIDEB só recebe a base de 8 dígitos e não confere o resto. */
export function cnpjValido(cnpj) {
  if (!/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(cnpj[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(cnpj[12]) && dv(13) === Number(cnpj[13]);
}

export function cpfValido(cpf) {
  if (!/^\d{11}$/.test(cpf) || /^(\d)\1{10}$/.test(cpf)) return false;
  const dv = n => { let s = 0;for (let i = 0; i < n; i++) s += Number(cpf[i]) * (n + 1 - i);const r = (s * 10) % 11;return r === 10 ? 0 : r; };
  return dv(9) === Number(cpf[9]) && dv(10) === Number(cpf[10]);
}

/**
 * CNPJ (só a base de 8 dígitos vai ao SIDEB) ou CPF (os 11). CPF entrou em 08/12/2026, depois da
 * primeira emissão por CPF no SIDEB: o formulário tem `tipoDocumento=CPF` e o campo `#cpf`.
 */
export function planoSp(documento) {
  const doc = String(documento ?? '').replace(/[.\/-]/g, '');
  const tipo = cnpjValido(doc) ? 'CNPJ' : cpfValido(doc) ? 'CPF' : null;
  if (!tipo) throw Error('ALVO_NAO_HOMOLOGADO');
  return { documento: doc, tipo, documento_base: tipo === 'CNPJ' ? doc.slice(0, 8) : doc,
    campo: tipo === 'CNPJ' ? '#cnpjBase' : '#cpf', uf: 'SP',
    maximo_cliques_emitir: 1, maximo_cliques_baixar: 1,
    custo_externo_previsto_reais: 0, fallback_pago: false, gate_aberto: false };
}

function dataHoraValida(texto) {
  const partes = /^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}):(\d{2}):(\d{2})$/.exec(texto);
  if (!partes) return false;
  const [dia, mes, ano, hora, minuto, segundo] = partes.slice(1).map(Number);
  const data = new Date(Date.UTC(ano, mes - 1, dia, hora, minuto, segundo));
  return data.getUTCFullYear() === ano && data.getUTCMonth() === mes - 1 && data.getUTCDate() === dia
    && data.getUTCHours() === hora && data.getUTCMinutes() === minuto && data.getUTCSeconds() === segundo;
}

export function conferirDownload(href, base, origem = ORIGEM, retorno = null) {
  const u = new URL(href);
  const tipo = retorno?.get('resultado') ?? 'Negativa';
  const dataEmissao = u.searchParams.get('dataEmissao') ?? '';
  if (u.origin !== origem || u.pathname !== `${RAIZ}/EmitirECND/BaixarCertidao`
    || u.searchParams.get('numeroDocumento') !== base || u.searchParams.get('tipoCertidao') !== tipo
    || !dataHoraValida(dataEmissao) || !u.searchParams.get('idConsultaPGE')
    || (retorno && (dataEmissao !== retorno.get('dataHora')
      || u.searchParams.get('idConsultaPGE') !== retorno.get('idConsultaPGE')))) throw Error('DOWNLOAD_NAO_CONFERIDO');
  return { data_emissao_origem: dataEmissao, documento_base_origem: base };
}

/** Positiva só com URL, alvo, data e texto da origem coerentes; o idConsultaPGE não sai daqui. */
async function conferirPositiva(page, retorno, base) {
  const dataHora = retorno.get('dataHora') ?? '';
  const texto = await page.evaluate(() => document.body?.innerText ?? '');
  if (retorno.get('cnpj') !== base || !dataHoraValida(dataHora)
    || !texto.includes('Não foi possível emitir a Certidão Negativa') || !texto.includes(base)
    || !/débitos vinculados/i.test(texto)) throw Error('RESULTADO_NAO_CONFERIDO');
  return { positiva: true, documento_base_origem: base, data_consulta_origem: dataHora,
    cliques_emitir: 1, cliques_baixar: 0 };
}

async function localizarDownload(page, timeout, opcional) {
  const jaPresente = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a')].some(a => a.innerText.trim() === 'Baixar eCND');
    const detalhes = [...document.querySelectorAll('button')].find(e => /ver mais informações/i.test(e.innerText));
    detalhes?.click();
    return link;
  });
  try {
    await page.waitForFunction(() => [...document.querySelectorAll('a')]
      .some(a => a.innerText.trim() === 'Baixar eCND' && a.getClientRects().length),
    { timeout: opcional && !jaPresente ? Math.min(timeout, 3000) : timeout });
  } catch (e) {
    if (!opcional || jaPresente || e.name !== 'TimeoutError') throw e;
    const surgiu = await page.evaluate(() => [...document.querySelectorAll('a')]
      .some(a => a.innerText.trim() === 'Baixar eCND'));
    if (!surgiu) return null;
    throw e;
  }
  const link = await page.evaluate(() => {
    const a = [...document.querySelectorAll('a')].find(e => e.innerText.trim() === 'Baixar eCND' && e.getClientRects().length);
    if (!a || !['', '_self'].includes(a.target)) return null;
    a.setAttribute('data-oficialdata-sp-baixar', '1');
    return a.href;
  });
  if (!link) throw Error('LINK_ORIGINAL_NAO_CONFERIDO');
  return link;
}

export async function capturarSp(page, documento, { marcarInicio, timeout = 60000, origem = ORIGEM } = {}) {
  const plano = planoSp(documento);
  if (typeof marcarInicio !== 'function') throw Error('MARCADOR_OBRIGATORIO');
  let cdp, timer;
  const dialogo = async d => { await d.dismiss(); };
  page.on('dialog', dialogo);
  try {
    await page.goto(`${origem}${RAIZ}/EmitirECND`, { waitUntil: 'domcontentloaded', timeout });
    if (page.url().split('?')[0] !== `${origem}${RAIZ}/EmitirECND`) throw Error('AGUARDANDO_HUMANO');
    const preflight = await page.evaluate((tipo, campo) => {
      const f = document.querySelector('#formEmitir'), s = document.querySelector('#tipoDocumento');
      return { form: f?.method === 'post' && new URL(f.action).origin === location.origin
          && new URL(f.action).pathname === location.pathname,
        autenticado: [...document.querySelectorAll('button')].some(e => e.innerText.trim() === 'Sair'),
        opcao: [...(s?.options ?? [])].some(e => e.value === tipo),
        campo: !!document.querySelector(campo),
        alvo_vazio: (document.querySelector('#cnpjBase')?.value ?? '') === '' && (document.querySelector('#cpf')?.value ?? '') === '',
        csrf: !!f?.querySelector('input[name="__RequestVerificationToken"]'),
        sem_captcha_visivel: ![...document.querySelectorAll('iframe[src*="captcha" i]')].some(e => e.getClientRects().length) };
    }, plano.tipo, plano.campo);
    if (!Object.values(preflight).every(Boolean)) throw Error('FORMULARIO_NAO_CONFERIDO');
    await page.select('#tipoDocumento', plano.tipo);
    // O campo do CPF só aparece depois da troca do tipo (Blazor); digitar em campo oculto não pega.
    await page.waitForSelector(plano.campo, { visible: true, timeout: 10000 });
    await page.type(plano.campo, plano.documento_base);
    // Compara só dígitos: o campo pode aplicar máscara.
    if (!(await page.evaluate((campo, base) => (document.querySelector(campo)?.value ?? '').replace(/\D/g, '') === base
      && !document.querySelector('#btnEmitir')?.disabled, plano.campo, plano.documento_base))) throw Error('ALVO_NAO_CONFERIDO');
    await marcarInicio({ ...plano, instante: new Date().toISOString() });
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout }), page.click('#btnEmitir')]);
    if (page.url().split('?')[0] !== `${origem}${RAIZ}/EmitirECND/CertidaoEmitida`) throw Error('RETORNO_NAO_CONFERIDO');
    // Com débito vinculado o SIDEB não emite: volta `resultado=Positiva` e não há PDF para baixar
    // (medido em 07/12/2026 no lote 1268). É resposta da origem, não ato a conferir.
    const retorno = new URL(page.url()).searchParams;
    const resultado = retorno.get('resultado');
    const base = plano.documento_base;
    if (resultado === 'Positiva') return conferirPositiva(page, retorno, base);
    if (!['Negativa', RESULTADO_CPEN].includes(resultado)) throw Error('RESULTADO_DESCONHECIDO');

    const cpen = resultado === RESULTADO_CPEN;
    const texto = await page.evaluate(() => document.body?.innerText ?? '');
    const textoConfere = cpen
      ? /certidão positiva (?:de efeito negativo|com efeitos? de negativa)\s+emitida com sucesso/i.test(texto)
      : /certidão emitida com sucesso/i.test(texto);
    const dataHora = retorno.get('dataHora') ?? '';
    if (!textoConfere || !texto.includes(base)
      || (cpen && (retorno.get('cnpj') !== base || !dataHoraValida(dataHora)))) throw Error('RESULTADO_NAO_CONFERIDO');
    const link = await localizarDownload(page, timeout, cpen);
    if (!link) return {
      resultado_origem: resultado, documento_base_origem: base, data_emissao_origem: dataHora,
      cliques_emitir: 1, cliques_baixar: 0,
    };
    const contexto = conferirDownload(link, base, origem, cpen ? retorno : null);
    cdp = await page.target().createCDPSession();
    let concluir;
    const original = new Promise(resolve => { concluir = resolve; });
    timer = setTimeout(() => concluir(null), timeout);
    cdp.on('Fetch.requestPaused', async e => {
      try {
        if (e.request.url === link && e.request.method === 'GET') {
          if (e.responseStatusCode !== 200) { concluir(null);return; }
          const b = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(b.body, b.base64Encoded ? 'base64' : 'utf8');
          concluir(bytes.length <= 5 * 1024 * 1024 && bytes.subarray(0, 5).toString() === '%PDF-' ? bytes : null);
        }
      } catch { concluir(null); }
      finally { await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    });
    await cdp.send('Fetch.enable', { patterns: [{ urlPattern: `${origem}${RAIZ}/EmitirECND/BaixarCertidao*`, requestStage: 'Response' }] });
    await page.click('[data-oficialdata-sp-baixar="1"]');
    const bytes = await original;
    if (!bytes) throw Error('DOCUMENTO_NAO_CAPTURADO_SEM_REPETICAO');
    return { bytes, sha256: createHash('sha256').update(bytes).digest('hex'), ...contexto, resultado_origem: resultado,
      cliques_emitir: 1, cliques_baixar: 1 };
  } finally {
    clearTimeout(timer);page.off('dialog', dialogo);
    await cdp?.send('Fetch.disable').catch(() => {});await cdp?.detach().catch(() => {});
  }
}
