import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';
import { redigir } from './redigir.js';

/**
 * MEDIÇÃO do assistente de pedido de certidão (F4, 2026-10-13), R$ 0 por construção: anda pelos
 * passos do `Formulario.aspx` (o iframe `#framePage` de `CertidaoDigital/Default.aspx`) com os
 * campos e o botão que o chamador manda, e grava cada tela REDIGIDA no volume. Botão, evento ou
 * campo cujo nome ou rótulo possa gastar é recusado ANTES de qualquer envio — a medição para na
 * confirmação, nunca no protocolo. O saldo baixo da conta é rede extra, não a trava.
 */
const PASTA = 'app/private/rpa/ridigital/medir-pedido';
export const URL_FORMULARIO_CERTIDAO = 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx';
export const PROIBIDO = /conclu|confirm|finaliz|pagar|pagament|protocol|debit|compr|assin/i;
const NOME = /^[A-Za-z0-9_:$]{1,80}$/;

export function validarPassos(passos) {
  if (!Array.isArray(passos) || passos.length < 1 || passos.length > 10) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'medição: de 1 a 10 passos');
  }
  return passos.map((p, i) => {
    const botao = p?.botao == null ? null : String(p.botao);
    const evento = p?.evento == null ? null : String(p.evento);
    if ((botao === null) === (evento === null)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `medição: passo ${i + 1} precisa de botão OU evento`);
    }
    const alvo = botao ?? evento;
    if (!NOME.test(alvo) || PROIBIDO.test(alvo)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `medição: botão/evento do passo ${i + 1} recusado`);
    }
    const argumento = String(p?.argumento ?? '');
    if (argumento.length > 80 || PROIBIDO.test(argumento)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `medição: argumento do passo ${i + 1} recusado`);
    }
    const campos = Object.entries(p?.campos ?? {});
    if (campos.length > 20 || campos.some(([k, v]) => !NOME.test(k) || PROIBIDO.test(k) || String(v).length > 200)) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `medição: campos do passo ${i + 1} recusados`);
    }
    return { botao, evento, argumento, campos: Object.fromEntries(campos.map(([k, v]) => [k, String(v)])) };
  });
}

/** Roda na página (mesma origem do portal): GET da 1ª tela e um POST por passo, sem eval. */
async function andar({ url, passos, proibido }) {
  const veta = new RegExp(proibido, 'i');
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const ler = async (u, corpo = null) => {
    const r = await fetch(u, { credentials: 'include', cache: 'no-store', signal: AbortSignal.timeout(30000),
      ...(corpo ? { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo } : {}) });
    const html = await r.text();
    return { url: r.url, status: r.status, html, doc: new DOMParser().parseFromString(html, 'text/html') };
  };
  const resumo = (t) => {
    const d = t.doc;
    const valor = (el) => { const v = el.getAttribute('value') ?? ''; return el.type === 'hidden' && v.length > 60 ? `<${v.length}>` : v; };
    const scripts = [...d.querySelectorAll('script:not([src])')].map((s) => s.textContent).join('\n');
    return {
      url: t.url, status: t.status,
      campos: [...d.querySelectorAll('input, textarea')].map((el) => [el.getAttribute('type'), el.getAttribute('name'), valor(el), el.checked || null, el.disabled || null]),
      listas: [...d.querySelectorAll('select')].map((el) => ({ name: el.getAttribute('name'), onchange: el.getAttribute('onchange'), total: el.options.length,
        opcoes: [...el.options].slice(0, 60).map((o) => [o.value, limpo(o.textContent), o.selected || null]) })),
      postbacks: [...new Set([...d.querySelectorAll('[href*="__doPostBack"], [onclick*="__doPostBack"], [onchange*="__doPostBack"]')]
        .map((el) => `${el.getAttribute('href') ?? ''} ${el.getAttribute('onclick') ?? ''} ${el.getAttribute('onchange') ?? ''}`.trim()))].slice(0, 60),
      alertas: [...new Set([...scripts.matchAll(/alert\([^)]{0,200}\)|redirecionar\w*\(\)|window\.top\.location[^;]{0,120}/g)].map((m) => m[0]))].slice(0, 20),
      texto: limpo(d.body?.textContent).slice(0, 3000),
    };
  };
  const dados = (form) => {
    const p = new URLSearchParams();
    for (const el of form.querySelectorAll('input[name], select[name], textarea[name]')) {
      const tipo = (el.getAttribute('type') ?? '').toLowerCase();
      if (['submit', 'image', 'button', 'reset', 'file'].includes(tipo)) continue;
      if (['checkbox', 'radio'].includes(tipo) && !el.hasAttribute('checked')) continue;
      if (el.tagName === 'SELECT') {
        const o = el.querySelector('option[selected]') ?? el.querySelector('option');
        if (o) p.set(el.getAttribute('name'), o.getAttribute('value') ?? limpo(o.textContent));
        continue;
      }
      p.set(el.getAttribute('name'), tipo === 'checkbox' || tipo === 'radio' ? (el.getAttribute('value') ?? 'on') : (el.getAttribute('value') ?? el.textContent ?? ''));
    }
    return p;
  };
  const paginas = [];
  let t = await ler(url);
  paginas.push({ passo: 0, ...resumo(t), html: t.html });
  for (const [i, passo] of passos.entries()) {
    const form = t.doc.querySelector('form');
    if (!form) { paginas.push({ passo: i + 1, erro: 'tela sem formulário' }); break; }
    const corpo = dados(form);
    for (const [k, v] of Object.entries(passo.campos)) corpo.set(k, v);
    if (passo.botao) {
      const el = [...form.querySelectorAll('[name]')].find((e) => e.getAttribute('name') === passo.botao);
      const rotulo = el ? `${el.getAttribute('value') ?? ''} ${el.textContent ?? ''} ${el.getAttribute('title') ?? ''}` : '';
      if (!el) { paginas.push({ passo: i + 1, erro: `botão ausente: ${passo.botao}` }); break; }
      if (veta.test(rotulo)) { paginas.push({ passo: i + 1, erro: `botão com rótulo que pode gastar: ${limpo(rotulo)}` }); break; }
      corpo.set(passo.botao, el.getAttribute('value') ?? '');
    } else {
      corpo.set('__EVENTTARGET', passo.evento);
      corpo.set('__EVENTARGUMENT', passo.argumento);
    }
    const acao = new URL(form.getAttribute('action') || t.url, t.url).href;
    if (!acao.startsWith('https://ridigital.org.br/CertidaoDigital/')) { paginas.push({ passo: i + 1, erro: `ação fora do assistente: ${acao}` }); break; }
    t = await ler(acao, corpo);
    paginas.push({ passo: i + 1, ...resumo(t), html: t.html });
    if (/\/(Acesso|LoginGeral)\.aspx/i.test(t.url)) break;
  }
  return paginas;
}

export async function medirPedidoCertidao(page, { passos }) {
  const validos = validarPassos(passos);
  const inicio = Date.now();
  await page.goto(URL_FORMULARIO_CERTIDAO, { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'o assistente de pedido mandou para o login');
  const paginas = await page.evaluate(andar, { url: URL_FORMULARIO_CERTIDAO, passos: validos, proibido: PROIBIDO.source });
  const nome = new Date().toISOString().replace(/[:.]/g, '-');
  await mkdir(`/dados/${PASTA}`, { recursive: true });
  const telas = [];
  for (const p of paginas) {
    const { html, ...resto } = p;
    if (html) await writeFile(`/dados/${PASTA}/${nome}-passo-${p.passo}.html`, redigir(html));
    telas.push(resto);
  }
  await writeFile(`/dados/${PASTA}/${nome}.json`, redigir(JSON.stringify(telas, null, 2)));
  return { estado: ESTADO.SUCESSO, telas: telas.length, ultima: telas.at(-1)?.url ?? null,
    erro: telas.find((t) => t.erro)?.erro ?? null, json: `${PASTA}/${nome}.json`, duracao_ms: Date.now() - inicio };
}
