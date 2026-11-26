import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, FalhaRpa } from '../../erros.js';
import { redigir } from './redigir.js';
import { matriculaCertidao } from './certidao-ato.js';

/**
 * Pedido da certidão de inteiro teor no assistente do RI Digital (F4). Medido em 2026-10-13 até a
 * confirmação, R$ 0 (docs/provedores/onr/pedido-proprio-certidao-plano.md): `Formulario.aspx`, postbacks
 * WebForms completos, cada GET recomeça do passo 1. Tudo por fetch + DOMParser na página autenticada:
 * scripts da origem são lidos, nunca executados, e nada é clicado.
 */
export const URL_ASSISTENTE = 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx';
const PASTA = 'app/private/rpa/ridigital/pedido-certidao';

/** Ids e nomes do mapa do passo 1, como o portal os escreve (AM 3 e AP 4: ordem diferente da VM). */
export const UFS_CERTIDAO = Object.freeze({
  AC: [1, 'Acre'], AL: [2, 'Alagoas'], AM: [3, 'Amazonas'], AP: [4, 'Amapá'], BA: [5, 'Bahia'],
  CE: [6, 'Ceará'], DF: [7, 'Distrito Federal'], ES: [8, 'Espirito Santo'], GO: [9, 'Goiás'],
  MA: [10, 'Maranhão'], MG: [11, 'Minas Gerais'], MS: [12, 'Mato Grosso do Sul'], MT: [13, 'Mato Grosso'],
  PA: [14, 'Pará'], PB: [15, 'Paraiba'], PE: [16, 'Pernambuco'], PI: [17, 'Piauí'], PR: [18, 'Paraná'],
  RJ: [19, 'Rio de Janeiro'], RN: [20, 'Rio Grande do Norte'], RO: [21, 'Rondônia'], RR: [22, 'Roraima'],
  RS: [23, 'Rio Grande so Sul'], SC: [24, 'Santa Catarina'], SE: [25, 'Sergipe'], SP: [26, 'São Paulo'],
  TO: [27, 'Tocantins'],
});

export const normal = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().replace(/\s+/g, ' ').trim();
/**
 * Capital no RI Digital (medido em 25/11/2026, lote #1176): os formulários listam a capital paulista como
 * "SÃO PAULO - CAPITAL", mas a grade da confirmação e o catálogo do cliente escrevem "SÃO PAULO". O sufixo
 * não distingue cidade nenhuma, então as comparações de cidade o ignoram nos dois lados.
 */
export const semCapital = (s) => normal(s).replace(/\s*-\s*CAPITAL$/, '');
export const mesmaCidade = (a, b) => semCapital(a) === semCapital(b);
const digitos = matriculaCertidao;
export const reais = (s) => {
  const m = String(s ?? '').match(/^\s*R\$\s*(\d{1,3}(?:\.\d{3})*|\d+),(\d{2})\s*$/);
  return m ? Number(`${m[1].replace(/\./g, '')}.${m[2]}`) : NaN;
};
export const layout = (m) => new FalhaRpa(CODIGO.FORMA_INESPERADA, `LAYOUT_DESCONHECIDO: ${m}`);

export const texto = (html) => String(html ?? '')
  .replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ')
  .replace(/<[^>]+>/g, ' ')
  .replace(/&nbsp;/g, ' ').replace(/&#39;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>')
  .replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(Number(n))).replace(/&amp;/g, '&')
  .replace(/\s+/g, ' ').trim();

/** Tela 5, pura sobre o HTML: itens da grade, total, créditos, finalidades e o que a tela oferece. */
export function lerConfirmacaoCertidao(html) {
  const h = String(html ?? '');
  const i = h.indexOf('id="Confirmacao_gdvConfirmacao"');
  if (i < 0) throw layout('confirmação sem a grade de itens');
  const inicio = h.lastIndexOf('<table', i);
  const fim = h.indexOf('</table>', i);
  const linhas = [...h.slice(inicio, fim).matchAll(/<tr[^>]*>([\s\S]*?)<\/tr>/gi)]
    .map((tr) => [...tr[1].matchAll(/<t[dh][^>]*>([\s\S]*?)<\/t[dh]>/gi)].map((c) => texto(c[1])));
  const cabecalho = linhas.shift() ?? [];
  const col = (nome) => cabecalho.findIndex((c) => normal(c) === nome);
  const idx = { cartorio: col('NOME DO CARTORIO - UF'), tipo: col('TIPO DE CERTIDAO'), pedido: col('TIPO DO PEDIDO'),
    prazo: col('PRAZO'), valor: col('VALOR') };
  if (Object.values(idx).some((n) => n < 0)) throw layout('grade da confirmação com colunas desconhecidas');
  const itens = linhas.filter((l) => normal(l[idx.prazo]) !== 'TOTAL' && l.some(Boolean)).map((l) => ({
    cartorio: l[idx.cartorio], tipo: l[idx.tipo], pedido: l[idx.pedido], prazo: l[idx.prazo], valor: l[idx.valor] }));
  const total = linhas.find((l) => normal(l[idx.prazo]) === 'TOTAL')?.[idx.valor] ?? null;
  const select = h.match(/<select[^>]*name="Confirmacao:ddlTipoFinalidade"[\s\S]*?<\/select>/i)?.[0] ?? '';
  return {
    itens,
    total,
    creditos: h.match(/<strong>\s*Cr[ée]ditos:\s*<\/strong>\s*(R\$\s*[\d.]+,\d{2})/i)?.[1] ?? null,
    finalidades: [...select.matchAll(/<option[^>]*value="([^"]*)"/gi)].map((m) => m[1]).filter((v) => v !== '-1'),
    credito_disponivel: /__doPostBack\((?:&#39;|')Confirmacao\$btnSaldoCreditos(?:&#39;|')/.test(h),
    concluir: /name="Confirmacao:btnConcluirPedido"/.test(h),
  };
}

/** Confere a tela 5 contra o alvo: UM item, deste cartório, deste tipo, desta matrícula, total igual. */
export function validarConfirmacaoCertidao(tela, alvo, { cartorioEscolhido = null } = {}) {
  if (tela.itens.length !== 1) throw layout(`carrinho com ${tela.itens.length} itens`);
  const [item] = tela.itens;
  const cartorio = item.cartorio.match(/^\s*(\d+)\s*[º°]?\s*-\s*(.+?)\s*-\s*([A-Z]{2})\s*$/);
  if (!cartorio || Number(cartorio[1]) !== Number(alvo.cartorio) || cartorio[3] !== normal(alvo.uf)
    || !mesmaCidade(cartorio[2], alvo.municipio)
    || (cartorioEscolhido !== null && normal(item.cartorio) !== `${normal(cartorioEscolhido)} - ${normal(alvo.uf)}`)) {
    throw layout('cartório divergente na confirmação');
  }
  if (normal(item.tipo) !== 'MATRICULA - INTEIRO TEOR') throw layout('tipo de certidão divergente');
  const matricula = item.pedido.match(/Matr[ií]cula\s*\/\s*CNM\s*:\s*([\d.\-/]+)/i)?.[1];
  if (!matricula || digitos(matricula) !== digitos(alvo.matricula)) throw layout('matrícula divergente');
  const valor = reais(item.valor);
  const total = reais(tela.total);
  const saldo = reais(tela.creditos);
  if (!Number.isFinite(valor) || valor <= 0 || Math.round(valor * 100) !== Math.round(total * 100)) throw layout('valor ilegível ou total divergente');
  if (!Number.isFinite(saldo)) throw layout('créditos ilegíveis');
  if (!tela.concluir) throw layout('confirmação sem o botão de concluir');
  return { saldo, emolumento: valor, credito_disponivel: tela.credito_disponivel, finalidades: tela.finalidades };
}

/** Roda na página. Passos 1 a 5 do assistente, só até a confirmação: nenhum POST aqui gasta. */
async function andarAteConfirmacao({ url, uf, alvo, tipo }) {
  const n = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().replace(/\s+/g, ' ').trim();
  const ler = async (u, corpo = null) => {
    let r;
    try {
      r = await fetch(u, { credentials: 'include', cache: 'no-store', signal: AbortSignal.timeout(25000),
        ...(corpo ? { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo } : {}) });
    } catch { throw new Error(`TIMEOUT no assistente ${corpo ? 'POST' : 'GET'}`); }
    if (!r.ok || new URL(r.url).origin !== 'https://ridigital.org.br' || /\/(Acesso|LoginGeral)\.aspx/i.test(r.url)) {
      throw new Error('SESSAO_EXPIRADA ou assistente recusado');
    }
    const html = await r.text();
    return { url: r.url, html, doc: new DOMParser().parseFromString(html, 'text/html') };
  };
  const el = (t, nome) => [...t.doc.querySelectorAll('[name]')].find((e) => e.getAttribute('name') === nome) ?? null;
  const exigir = (t, nome, passo) => {
    const e = el(t, nome);
    if (!e) throw new Error(`LAYOUT_DESCONHECIDO: ${passo} sem ${nome}`);
    return e;
  };
  const campos = (form) => {
    const p = new URLSearchParams();
    for (const e of form.querySelectorAll('input[name], select[name], textarea[name]')) {
      const tipo = (e.getAttribute('type') ?? '').toLowerCase();
      if (['submit', 'image', 'button', 'reset', 'file'].includes(tipo)) continue;
      if (['checkbox', 'radio'].includes(tipo) && !e.hasAttribute('checked')) continue;
      if (e.tagName === 'SELECT') {
        const o = e.querySelector('option[selected]') ?? e.querySelector('option');
        if (o) p.set(e.getAttribute('name'), o.getAttribute('value') ?? '');
        continue;
      }
      p.set(e.getAttribute('name'), e.getAttribute('value') ?? '');
    }
    return p;
  };
  const enviar = async (t, extra) => {
    const form = t.doc.querySelector('form');
    if (!form) throw new Error('LAYOUT_DESCONHECIDO: tela sem formulário');
    const p = campos(form);
    for (const [k, v] of Object.entries(extra)) p.set(k, v);
    const acao = new URL(form.getAttribute('action') || t.url, t.url).href;
    if (!acao.startsWith('https://ridigital.org.br/CertidaoDigital/')) throw new Error('LAYOUT_DESCONHECIDO: ação fora do assistente');
    return ler(acao, p);
  };
  const botao = (t, nome, passo) => ({ [nome]: exigir(t, nome, passo).getAttribute('value') ?? '' });
  // A lista de cidades repete a cidade no topo como atalho, com o MESMO valor (medido em 2026-10-13):
  // conta-se por valor, e dois valores diferentes com o mesmo nome continuam sendo ambiguidade.
  const opcao = (t, nome, passo, casa) => {
    const opcoes = [...new Map([...(exigir(t, nome, passo).querySelectorAll('option'))]
      .filter((o) => (o.getAttribute('value') ?? '-1') !== '-1' && casa(o)).map((o) => [o.getAttribute('value'), o])).values()];
    if (opcoes.length !== 1) throw new Error(`LAYOUT_DESCONHECIDO: ${passo} com ${opcoes.length} opções para o alvo`);
    return opcoes[0];
  };

  let t = await ler(url);
  exigir(t, 'Estado:txtEstado', 'estado');
  t = await enviar(t, { 'Estado:txtEstado': `${uf[0]}|${uf[1]}`, ...botao(t, 'Estado:btnClick', 'estado') });
  exigir(t, 'Contrato:ckbConcordar', 'condições');
  t = await enviar(t, { 'Contrato:ckbConcordar': 'on', ...botao(t, 'Contrato:btnGoNext', 'condições') });
  // Nome exato primeiro; sem ele, o mesmo nome com o sufixo " - CAPITAL" que o portal usa (ver semCapital).
  const capital = (s) => n(s).replace(/\s*-\s*CAPITAL$/, '');
  const listaCidades = [...exigir(t, 'Cartorio:ddlCidade', 'cidade').querySelectorAll('option')];
  const exata = listaCidades.some((o) => (o.getAttribute('value') ?? '-1') !== '-1' && n(o.textContent) === n(alvo.municipio));
  const cidade = opcao(t, 'Cartorio:ddlCidade', 'cidade',
    (o) => (exata ? n(o.textContent) === n(alvo.municipio) : capital(o.textContent) === capital(alvo.municipio)));
  t = await enviar(t, { 'Cartorio:ddlCidade': cidade.getAttribute('value'), __EVENTTARGET: 'Cartorio$ddlCidade', __EVENTARGUMENT: '' });
  const cartorio = opcao(t, 'Cartorio:ddlCartorio', 'cartório',
    (o) => Number(n(o.textContent).match(/^(\d+)\s*[º°O]?\s*-/)?.[1]) === Number(alvo.cartorio));
  t = await enviar(t, { 'Cartorio:ddlCidade': cidade.getAttribute('value'), 'Cartorio:ddlCartorio': cartorio.getAttribute('value'),
    ...botao(t, 'Cartorio:btnGoNext', 'cartório') });
  // Tipo que varia por cartório (cadeia dominial, 18): ausência é resposta, não layout quebrado.
  if (tipo.opcional && ![...exigir(t, 'TipoCertidao:ddlTipoCertidao', 'tipo').querySelectorAll('option')]
    .some((o) => o.getAttribute('value') === tipo.valor)) throw new Error('TIPO_INDISPONIVEL');
  opcao(t, 'TipoCertidao:ddlTipoCertidao', 'tipo', (o) => o.getAttribute('value') === tipo.valor && n(o.textContent).startsWith(tipo.rotulo)
    && (tipo.opcional || n(o.textContent) === tipo.rotulo));
  // "Pedido por" só ganha opções depois do postback do tipo (medido em 2026-10-13); daí a escolha.
  t = await enviar(t, { 'TipoCertidao:ddlTipoCertidao': tipo.valor, __EVENTTARGET: 'TipoCertidao$ddlTipoCertidao', __EVENTARGUMENT: '' });
  opcao(t, 'TipoCertidao:ddlPedidoPor', 'pedido por', (o) => o.getAttribute('value') === '4' && /MATRICULA/.test(n(o.textContent)));
  t = await enviar(t, { 'TipoCertidao:ddlTipoCertidao': tipo.valor, 'TipoCertidao:ddlPedidoPor': '4', __EVENTTARGET: 'TipoCertidao$ddlPedidoPor', __EVENTARGUMENT: '' });
  const pedidoPor = el(t, 'TipoCertidao:ddlPedidoPor')?.querySelector('option[selected]');
  if (pedidoPor?.getAttribute('value') !== '4' || !/MATRICULA/.test(n(pedidoPor.textContent))) {
    throw new Error('LAYOUT_DESCONHECIDO: pedido por matrícula não ficou selecionado');
  }
  t = await enviar(t, { 'TipoCertidao:ddlTipoCertidao': tipo.valor, 'TipoCertidao:ddlPedidoPor': '4', ...botao(t, 'TipoCertidao:btnGoNext', 'tipo') });
  const cns = exigir(t, 'PorMatriculaComComplemento:hdnIDCartorio', 'matrículas').getAttribute('value') ?? '';
  exigir(t, 'hdnTags', 'matrículas');
  t = await enviar(t, { hdnTags: String(alvo.matricula).replace(/\D/g, ''), ...botao(t, 'PorMatriculaComComplemento:btnGoNext', 'matrículas') });
  const form = t.doc.querySelector('form');
  if (!form || !el(t, 'Confirmacao:ddlTipoFinalidade')) throw new Error('LAYOUT_DESCONHECIDO: não chegou à confirmação');
  return { url: t.url, html: t.html, campos: Object.fromEntries(campos(form)), cns, cartorio: cartorio.textContent.trim() };
}

export const TIPO_INTEIRO_TEOR = Object.freeze({ valor: '3', rotulo: 'MATRICULA - INTEIRO TEOR', opcional: false });

/** R$ 0: os passos 1 a 5 com o tipo pedido; devolve a tela de confirmação crua, sem conferir valores. */
export async function andarCertidao(page, alvo, tipo = TIPO_INTEIRO_TEOR) {
  const uf = UFS_CERTIDAO[String(alvo.uf ?? '').toUpperCase()];
  if (!uf) throw layout('UF fora do mapa do assistente');
  await page.goto(URL_ASSISTENTE, { waitUntil: 'domcontentloaded', timeout: 60000 });
  let r;
  try { r = await page.evaluate(andarAteConfirmacao, { url: URL_ASSISTENTE, uf, alvo: {
    municipio: alvo.municipio, cartorio: alvo.cartorio, matricula: alvo.matricula }, tipo }); }
  catch (e) {
    const m = String(e?.message ?? e);
    if (/SESSAO_EXPIRADA/.test(m)) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'assistente de pedido mandou para o login');
    throw new FalhaRpa(/TIMEOUT/.test(m) ? CODIGO.TIMEOUT : CODIGO.FORMA_INESPERADA, m.slice(0, 200));
  }
  if (!/^\d{6}$/.test(r.cns)) throw layout('CNS da serventia ilegível');
  return r;
}

/** R$ 0: anda até a confirmação e confere o que a tela diz contra o alvo. */
export async function prepararFormularioCertidao(page, alvo) {
  const r = await andarCertidao(page, alvo);
  const valores = validarConfirmacaoCertidao(lerConfirmacaoCertidao(r.html), alvo, { cartorioEscolhido: r.cartorio });
  if (digitos(alvo.matricula).length === 16 && !digitos(alvo.matricula).startsWith(r.cns)) throw layout('CNS divergente do CNM');
  return { ...valores, cns: r.cns, url: r.url, tela: { url: r.url, campos: r.campos, cartorio: r.cartorio, emolumento: valores.emolumento } };
}

/**
 * Roda na página: o PAR pago — escolher "Saldo de Créditos" e concluir. Não medido de propósito
 * (exigiria gastar): quem chama já gravou a intenção. Devolve as duas respostas cruas para o disco.
 */
export async function enviarPassoPagoCertidao({ tela, finalidade, etapa }) {
  const post = async (u, p) => {
    const r = await fetch(u, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: p, signal: AbortSignal.timeout(60000) });
    const html = await r.text();
    if (!r.ok || new URL(r.url).origin !== 'https://ridigital.org.br' || /\/(Acesso|LoginGeral)\.aspx/i.test(r.url)) {
      throw new Error('Resposta do ato sem confirmação autenticada');
    }
    return { url: r.url, html, doc: new DOMParser().parseFromString(html, 'text/html') };
  };
  const campos = (form) => {
    const p = new URLSearchParams();
    for (const e of form.querySelectorAll('input[name], select[name], textarea[name]')) {
      const tipo = (e.getAttribute('type') ?? '').toLowerCase();
      if (['submit', 'image', 'button', 'reset', 'file'].includes(tipo)) continue;
      if (['checkbox', 'radio'].includes(tipo) && !e.hasAttribute('checked')) continue;
      if (e.tagName === 'SELECT') {
        const o = e.querySelector('option[selected]') ?? e.querySelector('option');
        if (o) p.set(e.getAttribute('name'), o.getAttribute('value') ?? '');
        continue;
      }
      p.set(e.getAttribute('name'), e.getAttribute('value') ?? '');
    }
    return p;
  };
  // UM protocolo distinto na tela, ou nenhum: dois números diferentes não dizem qual é o nosso.
  const protocolo = (html) => {
    const unicos = [...new Set(html.match(/\bP\d{11}D\b/g) ?? [])];
    return unicos.length === 1 ? unicos[0] : null;
  };
  const p = new URLSearchParams(tela.campos);
  p.set('Confirmacao:ddlTipoFinalidade', finalidade);
  let acao = tela.url;
  if (etapa === 'credito') {
    p.set('__EVENTTARGET', 'Confirmacao$btnSaldoCreditos');
    p.set('__EVENTARGUMENT', '');
  } else {
    const doc = new DOMParser().parseFromString(tela.html, 'text/html');
    const botao = [...doc.querySelectorAll('[name]')].find(e => e.getAttribute('name') === 'Confirmacao:btnConcluirPedido');
    const form = doc.querySelector('form');
    if (!botao || botao.hasAttribute('disabled') || !form) throw new Error('Concluir ausente ou desabilitado');
    const alvoPostback = (botao.getAttribute('onclick') ?? '').match(/__doPostBack\('([^']+)'\s*,\s*'([^']*)'\)/);
    if ((botao.getAttribute('type') ?? '').toLowerCase() === 'submit') {
      p.set('Confirmacao:btnConcluirPedido', botao.getAttribute('value') ?? '');
      p.set('__EVENTTARGET', '');
      p.set('__EVENTARGUMENT', '');
    } else if (alvoPostback && alvoPostback[1] === 'Confirmacao$btnConcluirPedido' && alvoPostback[2] === '') {
      p.set('__EVENTTARGET', alvoPostback[1]);
      p.set('__EVENTARGUMENT', '');
    } else throw new Error('Ação de concluir desconhecida');
    acao = new URL(form.getAttribute('action') || tela.url, tela.url).href;
  }
  if (!acao.startsWith('https://ridigital.org.br/CertidaoDigital/')) throw new Error('Ação fora do assistente');
  const r = await post(acao, p);
  const form = r.doc.querySelector('form');
  return { url: r.url, html: r.html, protocolo: protocolo(r.html), campos: form ? Object.fromEntries(campos(form)) : {} };
}

/** Créditos do cabeçalho de uma tela do assistente (o saldo depois do ato), ou `null`. */
export const creditosDaTela = (html) => {
  const valor = reais(String(html ?? '').match(/<strong>\s*Cr[ée]ditos:\s*<\/strong>\s*(R\$\s*[\d.]+,\d{2})/i)?.[1]);
  return Number.isFinite(valor) ? valor : null;
};

/** ATO PAGO: só depois da intenção durável. Nunca repetir; resposta crua vai redigida para o disco. */
export async function protocolarFormularioCertidao(page, alvo, tela, { chave, registrarProtocolo = async () => {},
  salvarEvidencia = async (etapa, html) => {
    await mkdir(`/dados/${PASTA}`, { recursive: true });
    await writeFile(`/dados/${PASTA}/${chave}-${etapa}.html`, redigir(html), { mode: 0o600 });
  } }) {
  if (tela?.url !== URL_ASSISTENTE) throw layout('URL da confirmação divergente');
  const etapas = [];
  let atual = tela;
  for (const etapa of ['credito', 'concluir']) {
    const r = await page.evaluate(enviarPassoPagoCertidao, { tela: atual, finalidade: String(alvo.finalidade), etapa });
    etapas.push(etapa);
    // O protocolo vale mais que o diagnóstico: não o perder se o arquivo de evidência falhar.
    if (r.protocolo) await registrarProtocolo(r.protocolo);
    await salvarEvidencia(etapa, r.html);
    if (r.protocolo) return { protocolo: r.protocolo, saldo_depois: creditosDaTela(r.html), etapas };
    if (etapa === 'credito') {
      const confirmacao = validarConfirmacaoCertidao(lerConfirmacaoCertidao(r.html), alvo, { cartorioEscolhido: tela.cartorio });
      if (Math.round(confirmacao.emolumento * 100) !== Math.round(tela.emolumento * 100)) throw layout('total mudou depois da escolha de créditos');
      atual = r;
    }
  }
  return { protocolo: null, etapas };
}
