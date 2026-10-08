/**
 * Pedido de certidão na JUCEES (Sigfácil/ES), na aba logada do Chrome do login gov.br — 2026-10-06.
 *
 * Roda dentro do rpa-1, sobre o Chrome que o `govbr-manter.mjs` mantém vivo (e reloga sozinho). O
 * cookie nunca sai do Chrome. Três subcomandos, um por etapa do pedido, para o 1º pedido pago ser
 * conduzido passo a passo:
 *
 *   guia    --porta P --cnpj C [--tipo inteiro-teor|simplificada] [--ato ARQUIVAMENTO] [--gerar]
 *           Sem --gerar: vai até a lista de arquivamentos e PARA (R$ 0, nada é criado).
 *           Com --gerar: confirma, gera o DUA e devolve valor + Pix copia-e-cola (quando a tela traz).
 *   listar  --porta P            Lista de Solicitações (protocolo, tipo, empresa, status).
 *   baixar  --porta P --protocolo X   Baixa o PDF da certidão liberada para /estado/jucees-pedidos/.
 *
 * Fluxo medido (docs/provedores/jucer/junta-comercial-ro.md §0):
 * - inteiro teor: `/certidao-online/inteiro-teor` (NIRE|CNPJ|nome + "boleto em nome de") → AVANÇAR →
 *   `/certidao-online/lista-arquivamento` (checkbox por ato, value `<arquivamento>_<cod>_<cod>`) →
 *   botão de confirmar → Resultado (DUA). R$ 16,74 por ato para empresário individual.
 * - simplificada: `/s/consultaprevia/` → passo 2 (dados cadastrais) → AVANÇAR → DUA. R$ 91,56.
 * 🔴 Clique é mouse real (`Input.dispatchMouseEvent`): `element.click()` não sai do passo 1.
 * 🔴 Guia em nome da EMPRESA PAGADORA (decisão do dono 2026-10-06): "OUTROS" + CNPJ da OficialData.
 *
 * Toda tela relevante vai para `/estado/jucees-pedidos/<carimbo>/` (HTML, texto e PNG): a do DUA
 * não se reproduz, e é dela que sai o mapeamento definitivo do 1º pedido.
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { conectar } from './cdp-cru.mjs';

const BASE = 'https://www.simplifica.es.gov.br';
const PAGADOR = { nome: 'F D D SERVICOS LTDA', documento: '63112970000107' };
const DIR = '/estado/jucees-pedidos';

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const arg = (n, d = null) => { const i = process.argv.indexOf(`--${n}`); return i > 0 ? process.argv[i + 1] : d; };
const flag = (n) => process.argv.includes(`--${n}`);
const log = (m) => console.error(`[jucees] ${new Date().toISOString()} ${m}`);
const digitos = (s) => String(s ?? '').replace(/\D/g, '');

/**
 * Payload Pix (EMV "copia e cola"), lido campo a campo (id 2 dígitos + tamanho 2 dígitos + valor)
 * a partir de `000201` até o CRC (`63` `04`). Regex não serve: o nome do recebedor tem espaços e o
 * texto `6304` pode aparecer dentro de outro campo. Quebra de linha da tela é removida antes; espaço
 * não, porque faz parte do payload.
 */
export const extrairPix = (texto) => {
  const t = String(texto ?? '').replace(/[\r\n]+/g, '');
  for (let ini = t.indexOf('000201'); ini >= 0; ini = t.indexOf('000201', ini + 1)) {
    let i = ini;
    while (i + 4 <= t.length) {
      const id = t.slice(i, i + 2);
      const tam = Number(t.slice(i + 2, i + 4));
      if (!/^\d{2}$/.test(id) || !/^\d{2}$/.test(t.slice(i + 2, i + 4))) break;
      i += 4 + tam;
      if (i > t.length) break;
      if (id === '63' && tam === 4) return /^[0-9A-Fa-f]{4}$/.test(t.slice(i - 4, i)) ? t.slice(ini, i) : null;
    }
  }
  return null;
};

/** Maior "R$ x,yy" da tela de resultado — o total da guia. */
export const extrairValor = (texto) => {
  const valores = [...String(texto ?? '').matchAll(/R\$\s*([\d.]+,\d{2})/g)]
    .map((m) => Number(m[1].replace(/\./g, '').replace(',', '.')));
  return valores.length ? Math.max(...valores) : null;
};

/** Escolhe o ato: o pedido, ou o mais recente (1º da lista, que vem em ordem decrescente de data). */
export const escolherAto = (atos, pedido) => {
  if (!atos.length) return null;
  if (!pedido) return atos[0];
  return atos.find((a) => a.arquivamento === String(pedido)) ?? null;
};

const abrir = async (porta) => {
  const nav = await conectar({ porta: Number(porta) });
  const page = await nav.newPage();
  const s = page.sessao;
  await page.bringToFront();
  const clicar = async (expr) => {
    const r = await page.avaliar(`(()=>{const e=${expr};if(!e)return null;e.scrollIntoView({block:"center"});const b=e.getBoundingClientRect();return {x:b.x+b.width/2,y:b.y+b.height/2}})()`);
    if (!r) return false;
    for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased']) {
      await s.cmd('Input.dispatchMouseEvent', { type, x: r.x, y: r.y, button: 'left', clickCount: 1 });
      await dormir(90);
    }
    return true;
  };
  const digitar = async (seletor, texto) => {
    if (!(await clicar(`document.querySelector(${JSON.stringify(seletor)})`))) throw new Error(`campo ausente: ${seletor}`);
    await page.avaliar(`(()=>{const e=document.querySelector(${JSON.stringify(seletor)});e.select&&e.select()})()`);
    // Tecla a tecla: o campo do pagador tem máscara CPF↔CNPJ que decide pelo tamanho a cada tecla;
    // colar tudo de uma vez deixa a máscara de CPF e o portal acusa "Quantidade inválida de dígitos".
    for (const c of String(texto)) {
      await s.cmd('Input.insertText', { text: c });
      await dormir(45 + Math.random() * 40);
    }
    await dormir(400);
  };
  const texto = () => page.avaliar('document.body ? document.body.innerText : ""').catch(() => '');
  const fechar = async () => { await page.close().catch(() => undefined); await nav.disconnect(); };
  return { page, s, clicar, digitar, texto, fechar };
};

const guardar = async (aba, rotulo) => {
  const dir = `${DIR}/${Date.now()}-${rotulo}`;
  await mkdir(dir, { recursive: true });
  const html = await aba.page.avaliar('document.documentElement.outerHTML').catch(() => '');
  await writeFile(`${dir}/pagina.html`, html ?? '');
  await writeFile(`${dir}/texto.txt`, (await aba.texto()) ?? '');
  const png = await aba.s.cmd('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }).catch(() => null);
  if (png?.data) await writeFile(`${dir}/tela.png`, Buffer.from(png.data, 'base64'));
  return { dir, html: html ?? '' };
};

const exigirLogado = async (aba) => {
  const url = await aba.page.lerUrl();
  if (/acesso\.gov\.br|\/login/.test(url)) throw new Error('sessão da JUCEES caiu (foi ao login) — o keep-alive reloga; tente de novo em 5 min');
};

/** Preenche "Dados da Certidão" do inteiro teor e chega à lista de arquivamentos. */
const ateListaInteiroTeor = async (aba, cnpj) => {
  await aba.page.goto(`${BASE}/certidao-online/inteiro-teor`);
  await dormir(3500);
  await exigirLogado(aba);
  await aba.digitar('#certidao_consulta_nire_cnpj', cnpj);
  await aba.clicar('document.getElementById("certidao_consulta_nire_sacado_tipoSacado_2")'); // OUTROS
  await dormir(600);
  await aba.digitar('#certidao_consulta_nire_sacado_nome', PAGADOR.nome);
  await aba.digitar('#certidao_consulta_nire_sacado_cpfCnpj', PAGADOR.documento);
  // A ciência é `input[name=validate]` SEM id (procurar `#validate` acha nada). Clique real, confere,
  // e só então cai para o clique do próprio input.
  const marcado = () => aba.page.avaliar('document.querySelector("input[name=validate]").checked');
  if (!(await marcado())) await aba.clicar('document.querySelector("input[name=validate]")');
  await dormir(400);
  if (!(await marcado())) await aba.page.avaliar('document.querySelector("input[name=validate]").click()');
  if (!(await marcado())) throw new Error('não consegui marcar a declaração de ciência');
  await aba.clicar('[...document.querySelectorAll("a,button,input[type=submit]")].find(a=>/^Avan/i.test((a.innerText||a.value||"").trim()))');
  for (let i = 0; i < 15; i++) {
    await dormir(2000);
    if (/lista-arquivamento/.test(await aba.page.lerUrl()) && /Arquivamento/.test(await aba.texto())) break;
  }
  if (!/lista-arquivamento/.test(await aba.page.lerUrl())) {
    const ev = await guardar(aba, 'falha-dados');
    const erro = (await aba.texto()).match(/[^\n]*(obrigat|inválid|não encontrad|nao encontrad)[^\n]*/i)?.[0];
    throw new Error(`não chegou à lista de arquivamentos${erro ? `: ${erro.trim()}` : ''} (evidência ${ev.dir})`);
  }
  const empresa = await aba.page.avaliar(`(()=>{const t=document.body.innerText;return {razao:(t.match(/RAZÃO SOCIAL:\\s*([^\\n]+)/)||[])[1]||null,cnpj:(t.match(/CNPJ:\\s*([\\d./-]+)/)||[])[1]||null,nire:(t.match(/NIRE:\\s*(\\d+)/)||[])[1]||null}})()`);
  const atos = await aba.page.avaliar(`[...document.querySelectorAll("input[type=checkbox]")].filter(c=>/^\\d+_/.test(c.value)).map(c=>{const tr=c.closest("tr");const td=tr?[...tr.querySelectorAll("td")].map(x=>x.innerText.trim()):[];return {valor:c.value,arquivamento:c.value.split("_")[0],data:td.find(x=>/\\d{2}\\/\\d{2}\\/\\d{4}/.test(x))||null,ato:td[td.length-1]||null}})`);
  return { empresa, atos: atos ?? [] };
};

const guia = async () => {
  const cnpj = digitos(arg('cnpj'));
  const tipo = arg('tipo', 'inteiro-teor');
  if (cnpj.length !== 14) throw new Error('--cnpj com 14 dígitos');
  if (tipo !== 'inteiro-teor') throw new Error('por ora só --tipo inteiro-teor (o mais barato: R$ 16,74 por ato de empresário)');
  const aba = await abrir(arg('porta'));
  try {
    const { empresa, atos } = await ateListaInteiroTeor(aba, cnpj);
    const ato = escolherAto(atos, arg('ato'));
    if (!ato) throw new Error(`ato ${arg('ato') ?? '(mais recente)'} não está entre os ${atos.length} arquivamentos`);
    log(`${empresa.razao} · ${atos.length} arquivamentos · escolhido ${ato.arquivamento} (${ato.data} ${ato.ato})`);
    if (!flag('gerar')) {
      return { ok: true, etapa: 'lista', gerou: false, empresa, ato, atos: atos.slice(0, 15), aviso: 'nada foi criado; rode com --gerar para emitir o DUA' };
    }

    await aba.clicar(`[...document.querySelectorAll("input[type=checkbox]")].find(c=>c.value===${JSON.stringify(ato.valor)})`);
    await dormir(600);
    const marcados = await aba.page.avaliar('[...document.querySelectorAll("input[type=checkbox]")].filter(c=>/^\\d+_/.test(c.value)&&c.checked).map(c=>c.value)');
    if (marcados.length !== 1 || marcados[0] !== ato.valor) throw new Error(`seleção inesperada (${marcados.join(',')}) — nada foi enviado`);
    await guardar(aba, 'lista-selecionada');

    // O botão de confirmar da lista (medido: "Salvar"; aceita "Avançar"/"Gerar" se mudar).
    const foi = await aba.clicar('[...document.querySelectorAll("a,button,input[type=submit]")].filter(a=>a.offsetParent).find(a=>/^(Salvar|Avan|Gerar|Confirmar|Emitir)/i.test((a.innerText||a.value||"").trim()))');
    if (!foi) throw new Error('botão de confirmar não encontrado na lista de arquivamentos');
    let txt = '';
    for (let i = 0; i < 20; i++) {
      await dormir(2000);
      txt = await aba.texto();
      if (!/lista-arquivamento/.test(await aba.page.lerUrl()) || /DUA|Pix|PIX|boleto|Documento Único|valor total/i.test(txt)) break;
    }
    const ev = await guardar(aba, 'resultado');
    // O Pix pode estar no texto, num campo (copia e cola) ou num atributo.
    const campos = await aba.page.avaliar('[...document.querySelectorAll("input,textarea")].map(e=>e.value).join(" ")').catch(() => '');
    const pix = extrairPix(txt) ?? extrairPix(campos) ?? extrairPix(ev.html);
    const links = await aba.page.avaliar('[...document.querySelectorAll("a[href],iframe[src],embed[src],object[data]")].map(e=>e.href||e.src||e.data).filter(u=>/dua|boleto|guia|pdf|imprimir|sefaz|pix/i.test(u))').catch(() => []);
    return {
      ok: true, etapa: 'guia', gerou: true, empresa, ato,
      url: await aba.page.lerUrl(), valor: extrairValor(txt), pix, links, evidencia: ev.dir,
      aviso: pix ? 'confira valor e recebedor com `php artisan juntas:pagar-guia` (sem --confirmar) antes de pagar' : 'Pix não achado na tela — ver evidência e os links do DUA',
    };
  } finally {
    await aba.fechar();
  }
};

const listar = async () => {
  const aba = await abrir(arg('porta'));
  try {
    await aba.page.goto(`${BASE}/certidao-online/lista-solicitacao`);
    await dormir(5000);
    await exigirLogado(aba);
    const linhas = await aba.page.avaliar('[...document.querySelectorAll("table tr")].map(tr=>({celulas:[...tr.querySelectorAll("td")].map(td=>td.innerText.trim()),links:[...tr.querySelectorAll("a[href]")].map(a=>({texto:a.innerText.trim(),href:a.href}))})).filter(l=>l.celulas.length)');
    return { ok: true, solicitacoes: linhas ?? [] };
  } finally {
    await aba.fechar();
  }
};

const baixar = async () => {
  const protocolo = digitos(arg('protocolo'));
  if (!protocolo) throw new Error('--protocolo obrigatório');
  const aba = await abrir(arg('porta'));
  try {
    await aba.page.goto(`${BASE}/certidao-online/lista-solicitacao`);
    await dormir(5000);
    await exigirLogado(aba);
    const href = await aba.page.avaliar(`(()=>{const tr=[...document.querySelectorAll("table tr")].find(t=>t.innerText.replace(/\\D/g," ").includes(${JSON.stringify(protocolo)}));if(!tr)return null;const a=[...tr.querySelectorAll("a[href]")].find(a=>/download|baixar|pdf|certid|visualiz/i.test(a.href+a.innerText+a.title));return a?a.href:null})()`);
    if (!href) {
      const ev = await guardar(aba, `sem-link-${protocolo}`);
      return { ok: false, motivo: 'protocolo sem link de download (ainda não liberado?)', evidencia: ev.dir };
    }
    // Baixa DE DENTRO da aba (o cookie não sai do Chrome) e devolve em base64.
    const b64 = await aba.page.avaliar(`fetch(${JSON.stringify(href)},{credentials:"include"}).then(r=>r.arrayBuffer()).then(b=>{let s="";const u=new Uint8Array(b);for(let i=0;i<u.length;i++)s+=String.fromCharCode(u[i]);return btoa(s)})`);
    const buf = Buffer.from(b64 ?? '', 'base64');
    if (buf.subarray(0, 4).toString() !== '%PDF') {
      const ev = await guardar(aba, `nao-pdf-${protocolo}`);
      return { ok: false, motivo: 'o link não devolveu PDF', evidencia: ev.dir };
    }
    await mkdir(DIR, { recursive: true });
    const arquivo = `${DIR}/certidao-${protocolo}.pdf`;
    await writeFile(arquivo, buf);
    return { ok: true, arquivo, bytes: buf.length };
  } finally {
    await aba.fechar();
  }
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto) {
  const acao = { guia, listar, baixar }[process.argv[2]];
  if (!acao) {
    console.error('uso: jucees-pedido.mjs {guia|listar|baixar} --porta P [...]');
    process.exit(64);
  }
  acao()
    .then((r) => { console.log(JSON.stringify(r, null, 1)); process.exit(r.ok ? 0 : 2); })
    .catch((e) => { console.log(JSON.stringify({ ok: false, motivo: e.message })); process.exit(1); });
}
