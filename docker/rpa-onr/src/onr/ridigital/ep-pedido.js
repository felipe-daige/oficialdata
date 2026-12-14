import { createHash } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { config } from '../../config.js';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { diaDeHoje } from './certidao-dia.js';
import { UFS_CERTIDAO, layout, normal, reais, semCapital } from './certidao-formulario.js';
import { caiuNoLogin } from './paginas.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/**
 * e-Protocolo (versão antiga do RI Digital): apresentar um TÍTULO (escritura, instrumento particular, ordem judicial...)
 * para registro ou exame e cálculo no cartório. Medido em 03/12/2026, R$ 0, com a sessão própria, só a página 1
 * (`eProtocolo/frm_cadastro_contrato.aspx?UF=<id>&convenio=0&xml=0&idc=&r=&agb=&req=0`, abrir DIRETO: pelo mapa a troca
 * de estado trava o `page.evaluate`). Página 1: reCAPTCHA v2 comum (sitekey `6Lf36p0l...`, o token vem do Laravel e
 * entra por `correctCaptcha`), tipo de serviço, tipo do título, data/livro/folhas, partes (`AddOutorgante`/`AddOutorgado`
 * montam `hdnOutorgantes` = `CPF;doc;NOME;|`), cartório (`MontaComboCartorio(comarca, uf)` por AjaxPro), apresentante
 * (a casa, pré-preenchido), nota fiscal (dados do login) e o tabelionato (escritura pública). O campo de matrícula está
 * escondido nesta versão.
 *
 * 🔴 A página 4 (o que vem depois do clique pago) NUNCA foi vista. A 2 (anexar) e a 3 (confirmação, `frm_contrato_taxa.aspx`)
 * foram vistas em 08/12/2026 em provas R$ 0, e o robô segue o que elas mostraram. Só um protocolo real mostra o resto
 * (Felipe, 04/12/2026: "robô direto, se der algum problema nós consertamos"). Por isso cada uma é DETECTADA com guarda:
 * elemento esperado ausente = `layout(...)` com a tela guardada, ANTES de qualquer clique que pague. O único clique pago é
 * o "Concluir/Confirmar" da confirmação, atrás de portão + autorização + intenção durável, como os outros atos.
 */
export const UFS_EP = Object.freeze(['AL', 'AM', 'BA', 'CE', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RR',
  'RS', 'SC', 'SE', 'SP', 'TO']);
/** `dpdTp_Doc`, como a página 1 lista (Georreferenciamento fica fora: valor não medido). */
export const TIPOS_DOC_EP = Object.freeze({
  1: 'Escritura Pública', 2: 'Instrumento Particular', 4: 'Instrumento Particular com Força de Escritura Pública',
  5: 'Ordens Judiciais e Administrativas', 6: 'Instrumento Particular de Cancelamento de Garantias', 7: 'Requerimento Averbação',
  14: 'Cancelamento de Indisponibilidade', 18: 'Cancelamento de Ordens Judiciais e Administrativas', 9: 'Parcelamento do Solo/Loteamento',
  10: 'Incorporação/Especificação', 11: 'Retificação Administrativa', 12: 'Usucapião Extrajudicial', 13: 'Reurb',
});
export const SITEKEY_EP = '6Lf36p0lAAAAAPMFeQUMdI1OnjvxanEXI_jbD9bN';
export const RAIZ_EP = '/estado/onr/ep/pedidos';
export const PASTA_EP = '/dados/app/private/rpa/ridigital/ep';
export const urlPaginaEP = (uf) => `https://ridigital.org.br/eProtocolo/frm_cadastro_contrato.aspx?UF=${UFS_CERTIDAO[uf][0]}&convenio=0&xml=0&idc=&r=&agb=&req=0`;
export const epPermitido = () => process.env.RPA_ONR_EP_PERMITIR === 'true';

/** Cadastro da conta no RI Digital: a página 1 do e-Protocolo não puxa o telefone dele para o apresentante (07/12/2026). */
export const URL_CADASTRO_ONR = 'https://ridigital.org.br/Auth/frmMinhaConta.aspx?from=menu&cadastro=1&conta=1';

/** R$ 0, só leitura: DDD e telefone (ou celular) do cadastro da conta, só dígitos; `null` se o cadastro não tiver. */
export async function telefoneDaConta(page) {
  await page.goto(URL_CADASTRO_ONR, { waitUntil: 'domcontentloaded', timeout: 45000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'cadastro da conta mandou para o login');
  const t = await page.evaluate(() => {
    const v = (sel) => document.querySelector(sel)?.value ?? '';
    return v('#txtTelefone') ? { ddd: v('#txtDDDTel'), numero: v('#txtTelefone') } : { ddd: v('#txtDDDCel'), numero: v('#txtCelular') };
  });
  const ddd = String(t?.ddd ?? '').replace(/\D/g, '');
  const numero = String(t?.numero ?? '').replace(/\D/g, '');
  return /^\d{2,3}$/.test(ddd) && /^\d{8,9}$/.test(numero) ? { ddd, numero } : null;
}

const CHAVE = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
const PROTOCOLO = /^[A-Z]{0,3}\d{5,15}[A-Z]?$/;
const ARQUIVO = /^anexos-onr\/\d{1,10}\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.pdf$/;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const digitos = (s) => String(s ?? '').replace(/\D/g, '');
const texto = (html) => String(html ?? '').replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/gi, ' ').replace(/<[^>]+>/g, ' ')
  .replace(/&nbsp;/g, ' ').replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n))).replace(/\s+/g, ' ').trim();
const antes = (motivo) => Object.assign(new Error(motivo), { antesDoClique: true });

function cpfValido(d) {
  if (!/^\d{11}$/.test(d) || /^(\d)\1{10}$/.test(d)) return false;
  const dv = (n) => { let s = 0; for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i); const r = (s * 10) % 11; return r === 10 ? 0 : r; };
  return dv(9) === Number(d[9]) && dv(10) === Number(d[10]);
}
function cnpjValido(d) {
  if (!/^\d{14}$/.test(d) || /^(\d)\1{13}$/.test(d)) return false;
  const dv = (n) => { const p = n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const r = p.reduce((t, x, i) => t + Number(d[i]) * x, 0) % 11; return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
}
const mascara = (d) => (d.length === 11 ? d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4') : d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5'));
const data = (s) => {
  const m = String(s ?? '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
  if (!m) return null;
  const d = new Date(Date.UTC(Number(m[3]), Number(m[2]) - 1, Number(m[1])));
  return d.getUTCDate() === Number(m[1]) && d.getUTCMonth() === Number(m[2]) - 1 && d <= new Date() ? m[0] : null;
};
const textoCurto = (s, max) => { const t = String(s ?? '').replace(/\s+/g, ' ').trim(); return t.length <= max && !/[<>;|]/.test(t) ? t : null; };
const partes = (lista) => {
  if (!Array.isArray(lista) || lista.length > 20) return null;
  const limpas = [];
  for (const p of lista) {
    const d = digitos(p?.documento);
    const nome = textoCurto(String(p?.nome ?? '').toUpperCase(), 150);
    if (!(d.length === 11 ? cpfValido(d) : cnpjValido(d)) || !nome || nome.length < 3) return null;
    limpas.push({ documento: d, nome });
  }
  return limpas;
};

/** Alvo limpo ou `null`. Escritura pública exige partes dos dois lados e o tabelionato (a tela marca com *). */
export function validarAlvoEP(a) {
  const uf = normal(a?.uf);
  const municipio = String(a?.municipio ?? '').trim();
  const cartorio = Number(String(a?.cartorio ?? '').trim());
  const servico = String(a?.servico ?? '');
  const tipo = String(a?.tipo_documento ?? '');
  const dataTitulo = data(a?.data_titulo);
  const livro = a?.livro ? textoCurto(a.livro, 20) : '';
  const folhas = a?.folhas ? textoCurto(a.folhas, 20) : '';
  const outorgantes = partes(a?.outorgantes ?? []);
  const outorgados = partes(a?.outorgados ?? []);
  const anexo = a?.anexo;
  if (!UFS_EP.includes(uf) || !municipio || !Number.isInteger(cartorio) || cartorio < 1 || cartorio > 99 || !['1', '2'].includes(servico)
    || !Object.hasOwn(TIPOS_DOC_EP, tipo) || !dataTitulo || livro === null || folhas === null || !outorgantes || !outorgados
    || !anexo || !ARQUIVO.test(String(anexo.arquivo ?? '')) || !/^[0-9a-f]{64}$/.test(String(anexo.sha256 ?? ''))) return null;
  let tabeliao = null;
  if (tipo === '1') {
    const t = a?.tabeliao ?? {};
    tabeliao = { data_lavratura: data(t.data_lavratura), livro: t.livro ? textoCurto(t.livro, 20) : '', folha: t.folha ? textoCurto(t.folha, 20) : '',
      cns: t.cns ? (/^\d{1,8}$/.test(digitos(t.cns)) ? digitos(t.cns) : null) : '', uf: normal(t.uf), comarca: t.comarca ? textoCurto(t.comarca, 100) : '',
      cidade: t.cidade ? textoCurto(t.cidade, 100) : '', nome: textoCurto(t.nome, 100) };
    if (outorgantes.length === 0 || outorgados.length === 0 || !tabeliao.data_lavratura || !Object.hasOwn(UFS_CERTIDAO, tabeliao.uf)
      || !tabeliao.nome || Object.values(tabeliao).some((v) => v === null)) return null;
  }
  return { uf, municipio, cartorio, servico, tipo_documento: tipo, data_titulo: dataTitulo, livro, folhas, outorgantes, outorgados, tabeliao,
    anexo: { arquivo: anexo.arquivo, sha256: anexo.sha256 } };
}

/** O script de envio do arquivo e o hidden que recebe o id, lidos da configuração `uploadifive` da página 2. */
export function acharEnvioEP(html) {
  const h = String(html ?? '');
  const script = h.match(/['"]uploadScript['"]\s*:\s*['"]([^'"]+)['"]/)?.[1] ?? null;
  // 08/12/2026, página real: `.value += data` (o campo junta anexos por vírgula), ~750 caracteres depois do início do bloco,
  // e antes dele um `.value = "0"` no caminho de erro, que não é o campo de sucesso.
  const campo = h.match(/onUploadComplete['"]?\s*:\s*function\s*\([^)]*\)\s*\{[\s\S]{0,1500}?getElementById\(\s*['"]([\w$:]+)['"]\s*\)\.value\s*\+?=\s*data\b/)?.[1]
    ?? h.match(/onUploadComplete[\s\S]{0,400}?\$\(\s*['"]#([\w$:-]+)['"]\s*\)\.val\(\s*data\s*\)/)?.[1] ?? null;
  return script && campo ? { script, campo } : null;
}

/**
 * O botão que sai da página 2. A tela real (08/12/2026) tem o submit "Avançar" do formulário E um "Prosseguir" type=button
 * no modal de boleto, escondido: entre os que se parecem com "avançar", vale o submit. Mais de um candidato = nulo (para).
 */
export function botaoAvancarEP(html) {
  const h = String(html ?? '').replace(/<script\b[\s\S]*?<\/script>/gi, ' ');
  const botoes = [...h.matchAll(/<input\b[^>]*>/gi)].map(([b]) => ({
    id: b.match(/\bid="([\w$:]+)"/)?.[1] ?? null,
    tipo: (b.match(/\btype="(\w+)"/i)?.[1] ?? '').toLowerCase(),
    rotulo: (b.match(/\bvalue="([^"]*)"/)?.[1] ?? '').trim(),
  })).filter((b) => b.id && /^(Prosseguir|Avançar|Continuar|Próximo)/i.test(b.rotulo));
  const submits = botoes.filter((b) => b.tipo === 'submit');
  const candidatos = submits.length > 0 ? submits : botoes;
  return candidatos.length === 1 ? candidatos[0].id : null;
}

/**
 * Página 2 depois do postback que registra o anexo (6ª prova, 08/12/2026): a grade mostra "N item(ns) novo(s)" e aparece um
 * "Prosseguir" submit, que leva à confirmação. Sem item registrado, nulo: o robô não sai da página 2 sem título.
 */
export function prosseguirComAnexoEP(html) {
  const h = String(html ?? '').replace(/<script\b[\s\S]*?<\/script>/gi, ' ');
  if (!/id="lblTotalArquivos"[^>]*>\s*[1-9]\d*\s+ite(?:m|ns)\b/i.test(h)) return null;
  const botao = [...h.matchAll(/<input\b[^>]*>/gi)].map(([b]) => b)
    .filter((b) => /\btype="submit"/i.test(b) && /\bvalue="\s*Prosseguir\s*"/i.test(b));
  return botao.length === 1 ? (botao[0].match(/\bid="([\w$:]+)"/)?.[1] ?? null) : null;
}

/** Créditos do ONR que não cobrem a prenotação: o ONR avisa num alerta no "Prosseguir" da página 1 (07/12/2026). */
const SEM_SALDO = /saldo insuficiente/i;

/**
 * Confirmação (`frm_contrato_taxa.aspx`, medida em 08/12/2026): o valor é o `lblValorTotal` (prenotação + ISS), NUNCA "o maior R$
 * da tela", porque o saldo de créditos aparece na mesma página e é maior. O botão que paga é o "Prosseguir" (ou um "Concluir/
 * Confirmar/Finalizar"), único entre os submits. Qualquer peça ausente = tela não reconhecida, sem clique.
 */
export function lerConfirmacaoEP(html) {
  const h = String(html ?? '').replace(/<script\b[\s\S]*?<\/script>/gi, ' ');
  const naTaxa = /frm_contrato_taxa\.aspx/i.test(h) && /Confirme abaixo as informa/i.test(h);
  const total = h.match(/id="lblValorTotal"[^>]*>\s*(R\$\s*[\d.]+,\d{2})\s*</i)?.[1];
  const valor = total ? reais(total) : NaN;
  const botoes = [...h.matchAll(/<input\b[^>]*>/gi)].map(([b]) => b)
    .filter((b) => /\btype="submit"/i.test(b) && /\bvalue="\s*(Prosseguir|Concluir|Confirmar|Finalizar)[^"]*"/i.test(b));
  const id = botoes.length === 1 ? (botoes[0].match(/\bid="([\w$:]+)"/)?.[1] ?? null) : null;
  if (!naTaxa || !id || !Number.isFinite(valor) || !(valor > 0)) throw layout('confirmação do e-Protocolo não reconhecida');
  return { valor, botao: id };
}

/** Protocolo/número da prenotação na tela depois do clique pago, só quando inequívoco. */
export function lerProtocoloEP(html) {
  const t = texto(html);
  const achado = t.match(/(?:Protocolo|Prenota[çc][ãa]o|N[ºo°] do (?:pedido|t[íi]tulo))\s*(?:n[ºo°])?\s*[:\-]?\s*([A-Z]{0,3}\d{5,15}[A-Z]?)\b/i)?.[1]?.toUpperCase();
  return achado && PROTOCOLO.test(achado) ? achado : null;
}

const comNavegacao = async (page, acao, timeout = 30000) => {
  const [r] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout }).catch(() => null), acao()]);
  await new Promise((ok) => setTimeout(ok, 800));
  return r;
};

async function guardar(chave, nome, html, avisos = []) {
  await mkdir(PASTA_EP, { recursive: true });
  await writeFile(`${PASTA_EP}/${chave}-${nome}.html`, `${redigir(html)}\n<!-- avisos: ${redigir(JSON.stringify(avisos))} -->`, { mode: 0o600 });
}

/** Envia o título pelo script da página 2 (Node, sessão da página). Hash conferido antes. Devolve o id. */
export async function enviarTituloEP(page, envio, anexo, { diretorioBase = '/dados/app/private', fetchImpl = fetch } = {}) {
  const bytes = await readFile(join(diretorioBase, anexo.arquivo)).catch(() => null);
  if (!bytes) throw antes('título não encontrado no volume');
  if (createHash('sha256').update(bytes).digest('hex') !== anexo.sha256) throw antes('título divergente do enviado pelo cliente');
  if (bytes.subarray(0, 5).toString('latin1') !== '%PDF-') throw antes('título não é PDF');
  const url = new URL(envio.script, page.url()).href;
  if (!url.startsWith('https://ridigital.org.br/')) throw antes('envio do título fora do RI Digital');
  const cookie = (await page.cookies(url)).map(({ name, value }) => `${name}=${value}`).join('; ');
  const corpo = new FormData();
  corpo.append('Filedata', new Blob([bytes], { type: 'application/pdf' }), 'titulo.pdf');
  const r = await fetchImpl(url, { method: 'POST', body: corpo, redirect: 'manual', headers: { Cookie: cookie }, signal: AbortSignal.timeout(180000) })
    .catch(() => { throw antes('falha de transporte no envio do título'); });
  const id = r.ok ? (await r.text()).trim() : '';
  if (!/^\d{3,15}$/.test(id)) throw antes(`o ONR não aceitou o título (HTTP ${r.status})`);
  return id;
}

/**
 * R$ 0: preenche a página 1, passa pelo envio do título e para na confirmação, lendo a prenotação. Passar da página 1
 * já cria o protocolo em rascunho no ONR (sem custo): por isso só roda com título e partes reais do cliente.
 */
export async function prepararEP(page, alvo, { enviar = enviarTituloEP, chave = 'sem-chave', soPagina1 = false, telefone = null, pausaMs = 500 } = {}) {
  const v = validarAlvoEP(alvo);
  const token = String(alvo?.captcha_token ?? '');
  if (!v || token.length < 20) return { estado: 'PEDIDO_INVALIDO' };
  const avisos = [];
  const aoDialogo = async (d) => { avisos.push(String(d.message?.() ?? '').slice(0, 300)); await d.dismiss?.().catch?.(() => {}); };
  page.on('dialog', aoDialogo);
  try {
    const fone = telefone ? await telefone(page) : null;
    if (telefone && !fone) return { estado: 'DADOS_RECUSADOS', mensagem: 'o cadastro da conta no RI Digital está sem telefone, e o e-Protocolo exige' };
    await page.goto(urlPaginaEP(v.uf), { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'e-Protocolo mandou para o login');
    const comarcas = await page.$$eval('#dpdcomarca option', (os) => os.map((o) => [o.value, o.textContent.trim()])).catch(() => null);
    if (!comarcas) throw layout('página 1 do e-Protocolo sem a lista de cidades');
    const exata = comarcas.filter(([valor, nome]) => valor && valor !== '0' && normal(nome) === normal(v.municipio));
    const cidades = [...new Map(exata.length ? exata : comarcas.filter(([valor, nome]) => valor && valor !== '0' && semCapital(nome) === semCapital(v.municipio))).keys()];
    if (cidades.length === 0) return { estado: 'CIDADE_INDISPONIVEL' };
    if (cidades.length > 1) throw layout('cidade ambígua no e-Protocolo');
    // Captcha resolvido fora (Laravel): entra pelo mesmo callback que o widget chamaria.
    await page.evaluate((t) => { const c = document.querySelector('#g-recaptcha-response'); if (c) c.value = t; window.correctCaptcha?.(t); }, token);
    await page.evaluate(([comarca, ufId]) => { document.querySelector('#dpdcomarca').value = comarca; window.MontaComboCartorio(comarca, ufId); },
      [cidades[0], UFS_CERTIDAO[v.uf][0]]);
    let cartorios = [];
    for (let i = 0; i < 40 && cartorios.length === 0; i++) {
      await new Promise((ok) => setTimeout(ok, pausaMs));
      cartorios = await page.$$eval('#dpd_cartorios option', (os) => os.map((o) => [o.value, o.textContent.trim()]).filter(([x]) => x)).catch(() => []);
    }
    // 08/12/2026: lista vazia é o ONR lento (a prova seguinte passou no mesmo cartório), não "cartório não recebe".
    if (cartorios.length === 0) throw new FalhaRpa(CODIGO.TIMEOUT, 'a lista de cartórios do e-Protocolo não carregou', { recuperavel: true });
    const alvoCartorio = cartorios.filter(([, nome]) => Number(nome.match(/^(\d{1,2})\s*[º°]/)?.[1]) === v.cartorio);
    if (alvoCartorio.length !== 1) return { estado: 'CARTORIO_INDISPONIVEL' };
    const r1 = await page.evaluate((d) => {
      const $ = window.jQuery;
      const pos = (sel, valor) => { const e = document.querySelector(sel); if (!e) return false; e.value = valor; e.dispatchEvent(new Event('change', { bubbles: true })); return true; };
      const faltou = [];
      for (const [sel, valor] of [['#dpd_cartorios', d.cartorio], ['#dpdTP_Servico', d.servico], ['#dpdTp_Doc', d.tipo], ['#txtDataTitulo', d.data],
        ['#txtLivro', d.livro], ['#txtFolha', d.folhas]]) if (!pos(sel, valor)) faltou.push(sel);
      for (const p of d.outorgantes) { $('#txtCPFOutorgante').val(p.documento); $('#txtNomeOutorgante').val(p.nome); window.AddOutorgante(); }
      for (const p of d.outorgados) { $('#txtCPFOutorgado').val(p.documento); $('#txtNomeOutorgado').val(p.nome); window.AddOutorgado(); }
      const apresentante = document.querySelector('#rbApresentanteUsuario');
      if (apresentante) apresentante.click(); else faltou.push('#rbApresentanteUsuario');
      const nf = document.querySelector('input[name="opcoes-nota-fiscal"][value="carrega-login"]');
      if (nf) nf.click(); else faltou.push('nota fiscal');
      if (d.tabeliao) {
        for (const [sel, valor] of [['#txtDataLavratura', d.tabeliao.data_lavratura], ['#txtLivro1', d.tabeliao.livro], ['#txtFolha1', d.tabeliao.folha],
          ['#txt_CNSTabeliao', d.tabeliao.cns], ['#dpd_estadoTabeliao', d.tabeliao.ufId], ['#txt_ComarcaTabeliao', d.tabeliao.comarca],
          ['#txt_CidadeTabeliao', d.tabeliao.cidade], ['#txt_NomeNumeroTabelionato', d.tabeliao.nome]]) if (!pos(sel, valor)) faltou.push(sel);
      }
      return { faltou, outorgantes: $('#hdnOutorgantes').val(), outorgados: $('#hdnOutorgados').val() };
    }, { cartorio: alvoCartorio[0][0], servico: v.servico, tipo: v.tipo_documento, data: v.data_titulo, livro: v.livro, folhas: v.folhas,
      outorgantes: v.outorgantes.map((p) => ({ documento: mascara(p.documento), nome: p.nome })),
      outorgados: v.outorgados.map((p) => ({ documento: mascara(p.documento), nome: p.nome })),
      tabeliao: v.tabeliao ? { ...v.tabeliao, ufId: String(UFS_CERTIDAO[v.tabeliao.uf][0]) } : null });
    if (r1.faltou.length) throw layout(`página 1 do e-Protocolo sem: ${r1.faltou.join(', ')}`);
    if ((r1.outorgantes.match(/\|/g) ?? []).length !== v.outorgantes.length || (r1.outorgados.match(/\|/g) ?? []).length !== v.outorgados.length) {
      return { estado: 'DADOS_RECUSADOS', mensagem: avisos.join(' · ').slice(0, 200) || 'partes recusadas pela página' };
    }
    // O apresentante vem do cadastro, menos o telefone. `dadosApresentante` (o clique no "próprio usuário") preenche os campos
    // DEPOIS do clique e apagava o telefone posto junto (prova da API, 07/12/2026): espera o e-mail aparecer, põe o telefone se
    // estiver vazio e confere que ficou.
    if (fone) {
      for (let i = 0; i < 10; i++) {
        const email = await page.$$eval('#txt_email', (es) => es.map((e) => e.value).filter(Boolean)).catch(() => []);
        if (email.length) break;
        await new Promise((ok) => setTimeout(ok, 500));
      }
      await new Promise((ok) => setTimeout(ok, 500));
      const ficou = await page.evaluate((f) => {
        for (const [sel, valor] of [['#txt_ddd', f.ddd], ['#txt_telefone', f.numero]]) {
          const e = document.querySelector(sel);
          if (e && !e.value) { e.value = valor; e.dispatchEvent(new Event('change', { bubbles: true })); }
        }
        return { ddd: document.querySelector('#txt_ddd')?.value ?? '', numero: document.querySelector('#txt_telefone')?.value ?? '' };
      }, fone);
      if (!ficou?.ddd || !ficou?.numero) throw layout('página 1 do e-Protocolo não guardou o telefone do apresentante');
    }
    // Medição R$ 0: a página 1 preenchida e conferida, SEM o "Prosseguir" (que cria o rascunho no ONR).
    if (soPagina1) return { estado: 'PAGINA1_OK', cartorio: alvoCartorio[0][1], outorgantes: r1.outorgantes, outorgados: r1.outorgados };
    const url1 = page.url();
    await comNavegacao(page, () => page.click('#bt_prosseguir'), 60000);
    let html = await page.content();
    if (page.url() === url1 && /id="bt_prosseguir"/.test(html)) {
      await guardar(chave, 'pagina1', html, avisos);
      return { estado: 'DADOS_RECUSADOS', mensagem: avisos.join(' · ').slice(0, 200) || 'o ONR não aceitou os dados da página 1' };
    }
    const semSaldo = avisos.find((a) => SEM_SALDO.test(a));
    if (semSaldo) {
      await guardar(chave, 'pagina1', html, avisos);
      throw new FalhaRpa(CODIGO.DESCONHECIDO, `SALDO_INSUFICIENTE: o ONR pediu mais créditos antes da página 2 (${semSaldo.slice(0, 200)})`);
    }
    // Página 2: o envio do título. A partir daqui o rascunho existe no ONR (sem custo).
    const envio = acharEnvioEP(html);
    if (!envio) { await guardar(chave, 'pagina2', html, avisos); throw layout('página 2 do e-Protocolo sem o envio do título'); }
    const id = await enviar(page, envio, v.anexo);
    await page.evaluate(([campo, valor]) => { const e = document.getElementById(campo) ?? document.getElementsByName(campo)[0]; if (e) e.value = valor; }, [envio.campo, id]);
    const avancar = botaoAvancarEP(html);
    if (!avancar) { await guardar(chave, 'pagina2', html, avisos); throw layout('página 2 do e-Protocolo sem um único botão de avançar'); }
    // O "Avançar" fica num <span style="display: none">: o site o aciona por script depois do envio
    // (`$("#btnConfirmar").trigger("click")`), e clique de mouse em elemento escondido falha. Mesmo caminho do site.
    await comNavegacao(page, () => page.evaluate(({ botao }) => { const b = document.getElementById(botao); if (!b) return false; b.click(); return true; }, { botao: avancar }), 60000);
    html = await page.content();
    // Esse "Avançar" só registra o anexo: a página 2 volta com a grade e o "Prosseguir" visível que leva à confirmação.
    // Sem a grade, segue para a leitura da confirmação, que guarda a tela e para se não for ela.
    const prosseguir = prosseguirComAnexoEP(html);
    if (prosseguir) {
      await comNavegacao(page, () => page.click(`#${prosseguir}`), 60000);
      html = await page.content();
    }
    let conf;
    try { conf = lerConfirmacaoEP(html); } catch (e) { await guardar(chave, 'pagina3', html, avisos); throw e; }
    await guardar(chave, 'confirmacao', html, avisos);
    return { estado: 'SUCESSO', valor: conf.valor, botao: conf.botao, uf: v.uf, cartorio: v.cartorio };
  } finally {
    page.off('dialog', aoDialogo);
  }
}

/** O clique pago na confirmação que o `prepararEP` deixou na tela. Depois dele, toda dúvida é AMBIGUO. */
export async function protocolarEP(page, alvo, cotacao, { registrar = async () => {} } = {}) {
  const rotulo = await page.$eval(`#${cotacao.botao}`, (el) => (el.value || el.textContent || '').trim()).catch(() => null);
  if (!/\/eProtocolo\/frm_contrato_taxa\.aspx/i.test(page.url()) || !/^(Prosseguir|Concluir|Confirmar|Finalizar)/i.test(rotulo ?? '')) {
    throw antes('a tela não é a confirmação do e-Protocolo');
  }
  // "Deseja a certidão do inteiro teor do registro?" vem marcado "Sim" e o cartório a cobra depois, à parte: só com pedido expresso.
  const escolha = alvo?.inteiro_teor === true ? '1' : '2';
  const ficou = await page.evaluate(({ valor }) => {
    const s = document.querySelector('#dpdCertIntTeor');
    if (!s) return null;
    s.value = valor;
    s.dispatchEvent(new Event('change', { bubbles: true }));
    return s.value;
  }, { valor: escolha });
  if (ficou !== null && ficou !== escolha) throw antes('não deu para escolher a certidão de inteiro teor');
  await comNavegacao(page, () => page.click(`#${cotacao.botao}`), 90000);
  const html = await page.content();
  const protocolo = lerProtocoloEP(html);
  if (protocolo) await registrar({ protocolo });
  await guardar(alvo.chave_idempotencia, 'depois-do-pagamento', html);
  return { protocolo };
}

/** Fronteira testável: validação, cotação, portão, teto, saldo e intenção durável ANTES do clique. */
export async function executarPedidoEP(alvo, d) {
  const chave = String(alvo?.chave_idempotencia ?? '');
  const v = validarAlvoEP(alvo);
  const autorizado = Number(alvo?.valor_autorizado);
  if (!CHAVE.test(chave) || !v || !Number.isFinite(autorizado) || !(autorizado > 0)) return { estado: 'PEDIDO_INVALIDO' };
  const limite = Number.isFinite(d.valorMaximo) ? Math.min(autorizado, d.valorMaximo) : autorizado;
  const identidade = sha([v.uf, semCapital(v.municipio), v.cartorio, v.servico, v.tipo_documento, v.data_titulo, v.anexo.sha256,
    v.outorgantes, v.outorgados, alvo?.inteiro_teor === true]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.estado === 'PROTOCOLADO' ? 'JA_EXISTE' : existente.estado };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  let cotacao;
  try { cotacao = await d.preparar(alvo); } catch (e) { return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) }; }
  if (cotacao?.estado !== 'SUCESSO') return { estado: 'NAO_ENVIADO', motivo: String(cotacao?.estado ?? 'sem cotação') };
  if (!(cotacao.valor > 0) || cotacao.valor > limite + 0.009) return { estado: 'COTACAO_DIVERGENTE', valor: cotacao?.valor ?? null };
  if (cotacao.valor > d.teto) return { estado: 'ACIMA_DO_TETO', valor: cotacao.valor };
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['ep', identidade, d.dia]), chave_idempotencia: chave, dia: d.dia,
    uf: v.uf, cartorio: v.cartorio, valor: cotacao.valor, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  let atual = intento;
  const registrar = async (dados) => {
    if (dados?.protocolo !== undefined && !PROTOCOLO.test(String(dados.protocolo))) return;
    atual = { ...atual, ...dados, estado: 'AMBIGUO' };
    await d.gravar(chave, atual);
  };
  let aceito;
  try { aceito = await d.protocolar(alvo, cotacao, chave, registrar); } catch (e) {
    if (e?.antesDoClique) {
      const desistiu = { ...intento, estado: 'NAO_ENVIADO', motivo: String(e.message ?? '').slice(0, 200) };
      await d.liberar(chave, desistiu);
      return desistiu;
    }
    return (await d.ler(chave).catch(() => null)) ?? atual;
  }
  if (!PROTOCOLO.test(aceito?.protocolo ?? '')) {
    await d.gravar(chave, { ...atual, estado: 'AMBIGUO' });
    return { ...atual, estado: 'AMBIGUO' };
  }
  const concluido = { ...atual, estado: 'PROTOCOLADO', protocolo: aceito.protocolo };
  await d.gravar(chave, concluido);
  return concluido;
}

const CAMPOS_ESTADO = ['chave_idempotencia', 'uf', 'cartorio', 'valor', 'protocolo', 'motivo', 'dia', 'criado_em'];

export async function estadoGuardadoEP(chave, ler) {
  if (!CHAVE.test(String(chave ?? ''))) return null;
  const r = await ler(chave);
  if (!r) return { estado: 'AUSENTE', chave_idempotencia: chave };
  return { ...Object.fromEntries(CAMPOS_ESTADO.filter((k) => Object.hasOwn(r, k)).map((k) => [k, r[k]])), estado: r.estado };
}

/** Deps reais: cotação e clique na mesma página; ato só com portão, autorização e intenção gravada. */
export const pedirEP = (page, alvo, { valorMaximo = null } = {}) => executarPedidoEP(alvo, {
  ...estadoPedidosVm(RAIZ_EP), permitir: epPermitido(), teto: config.onr.tetoEmolumento, dia: diaDeHoje(), valorMaximo,
  preparar: (a) => prazoVm(() => prepararEP(page, a, { chave: String(a.chave_idempotencia), telefone: telefoneDaConta }), 200000),
  protocolar: (a, cotacao, _chave, registrar) => prazoVm(() => protocolarEP(page, a, cotacao, { registrar }), 120000),
});

export const estadoEP = (chave) => estadoGuardadoEP(chave, (k) => estadoPedidosVm(RAIZ_EP).ler(k));

/**
 * "Listagem de Títulos e-Protocolo", medida a R$ 0 em 06/12/2026 com a sessão própria e nenhum título nosso. Sem
 * `convenio=0&xml=0` o portal manda ao "Acesso Conveniado" com o alerta "Sua sessão expirou!". Filtro pelo número em
 * `txtNumero`; as datas (`txtDataDe`/`txtDataAte`) vêm preenchidas com os últimos 90 dias.
 */
export const URL_LISTAGEM_EP = 'https://ridigital.org.br/eProtocolo/listagem_contratos.aspx?convenio=0&xml=0';

/** O portal só mostra pedidos de 2022 em diante ("finalizados até 31/12/2021 não estão disponíveis"). */
const LISTAGEM_DESDE = '01/01/2022';

/**
 * A tabela `Grid` pelas colunas do cabeçalho: Detalhes Pedido, Protocolo, Dt. Pedido, Status, Dt. Status, Pagamentos, Nota
 * Exigência e Mensagem. Linha com dados ainda não foi vista: nas três últimas colunas só se diz se a célula tem alguma ação
 * (link, imagem ou botão), sem adivinhar o que ela abre. O que não casa com o cabeçalho é ignorado.
 */
export function lerListagemEP(html) {
  const tabelas = [...String(html ?? '').matchAll(/<table\b[\s\S]*?<\/table>/gi)].map((m) => m[0]);
  for (const tabela of tabelas) {
    const linhas = [...tabela.matchAll(/<tr\b[\s\S]*?<\/tr>/gi)].map((m) => [...m[0].matchAll(/<t[hd]\b[^>]*>([\s\S]*?)<\/t[hd]>/gi)].map((c) => c[1]));
    const i = linhas.findIndex((l) => l.some((c) => normal(texto(c)) === 'PROTOCOLO') && l.some((c) => normal(texto(c)) === 'STATUS'));
    if (i < 0) continue;
    const cab = linhas[i].map((c) => normal(texto(c)));
    const col = (nome) => cab.indexOf(nome);
    const [cp, cdp, cs, cds, cpg, cne, cm] = ['PROTOCOLO', 'DT. PEDIDO', 'STATUS', 'DT. STATUS', 'PAGAMENTOS', 'NOTA EXIGENCIA', 'MENSAGEM'].map(col);
    const acao = (celula) => celula !== undefined && /<(a|img|input|button)\b/i.test(celula);
    return linhas.slice(i + 1).filter((l) => l.length === cab.length && PROTOCOLO.test(texto(l[cp]).toUpperCase()))
      .map((l) => ({
        protocolo: texto(l[cp]).toUpperCase(),
        data_pedido: cdp >= 0 ? texto(l[cdp]) || null : null,
        status: cs >= 0 ? texto(l[cs]) || null : null,
        data_status: cds >= 0 ? texto(l[cds]) || null : null,
        pagamentos: acao(l[cpg]),
        nota_exigencia: acao(l[cne]),
        mensagem: acao(l[cm]),
      }));
  }
  return [];
}

/** R$ 0: a listagem, opcionalmente filtrada por protocolo. Sessão caída é falha, nunca "nenhum pedido". */
export async function listarEP(page, { protocolo = null } = {}) {
  const numero = protocolo === null ? null : String(protocolo).trim().toUpperCase();
  if (numero !== null && !PROTOCOLO.test(numero)) return { estado: 'PEDIDO_INVALIDO' };
  const avisos = [];
  const aoDialogo = async (d) => { avisos.push(String(d.message?.() ?? '').slice(0, 200)); await d.dismiss?.().catch?.(() => {}); };
  page.on('dialog', aoDialogo);
  try {
    await page.goto(URL_LISTAGEM_EP, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (caiuNoLogin(page.url()) || /DefaultConvenio/i.test(page.url()) || avisos.some((a) => /sess[aã]o expirou/i.test(a))) {
      throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'listagem do e-Protocolo mandou para o login (Acesso Conveniado)');
    }
    if (numero !== null) {
      await page.evaluate(({ numero: n, de }) => {
        document.querySelector('#txtNumero').value = n;
        document.querySelector('#txtDataDe').value = de;
      }, { numero, de: LISTAGEM_DESDE });
      await comNavegacao(page, () => page.click('#btnFiltrar'));
    }
    const html = await page.content();
    if (!/Listagem de T[íi]tulos e-Protocolo/i.test(html) || !/id="Grid"/i.test(html)) throw layout('listagem do e-Protocolo desconhecida');
    return { estado: 'SUCESSO', pedidos: lerListagemEP(html) };
  } finally {
    page.off?.('dialog', aoDialogo);
  }
}
