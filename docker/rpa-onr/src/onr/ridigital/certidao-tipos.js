import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';

import { config } from '../../config.js';

import { matriculaCertidao } from './certidao-ato.js';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { URL_ASSISTENTE, UFS_CERTIDAO, creditosDaTela, enviarPassoPagoCertidao, layout, lerConfirmacaoCertidao, mesmaCidade, normal, reais }
  from './certidao-formulario.js';
import { diaDeHoje } from './certidao-dia.js';
import { lerConfirmacaoCadeia } from './cadeia-pedido.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';
import { rotaPedidoCE } from './ce-pedido.js';
import { enviarAnexos, validarAnexos } from './anexos-onr.js';

/**
 * Certidões da Certidão Digital POR TIPO (ônus, vintenária, transcrição, documento arquivado, propriedade,
 * pacto, condomínio, Livro 3, situação jurídica, agronegócio). Medição de 01/12/2026, R$ 0:
 * docs/provedores/onr/produtos-novos.md § "Formulário da Certidão Digital por tipo".
 *
 * O inteiro teor (tipo 3) e a cadeia dominial (18) têm robô próprio, no ar, e NÃO passam por aqui: este
 * módulo só importa peças puras deles. O corpo do pedido traz campos SEMÂNTICOS; o nome no portal sai
 * sempre deste catálogo, nunca do corpo.
 */

const digitos = (s) => String(s ?? '').replace(/\D/g, '');
const mascaraCpf = (d) => d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4');
const mascaraCnpj = (d) => d.replace(/^(\w{2})(\w{3})(\w{3})(\w{4})(\d{2})$/, '$1.$2.$3/$4-$5');

function cpfValido(d) {
  if (!/^\d{11}$/.test(d) || /^(\d)\1{10}$/.test(d)) return false;
  const dv = (n) => { let s = 0; for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i); const r = (s * 10) % 11; return r === 10 ? 0 : r; };
  return dv(9) === Number(d[9]) && dv(10) === Number(d[10]);
}

/** CNPJ numérico ou alfanumérico (2026): o valor de cada caractere é o código ASCII menos 48. */
function cnpjValido(d) {
  if (!/^[0-9A-Z]{12}\d{2}$/.test(d) || /^(\d)\1{13}$/.test(d)) return false;
  const dv = (n) => {
    const pesos = n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const s = pesos.reduce((t, p, i) => t + (d.charCodeAt(i) - 48) * p, 0);
    const r = s % 11;
    return r < 2 ? 0 : 11 - r;
  };
  return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
}

const documento = (s) => String(s ?? '').toUpperCase().replace(/[^0-9A-Z]/g, '');
const documentoValido = (d) => (d.length === 11 ? cpfValido(d) : cnpjValido(d));
const mascaraDocumento = (d) => (d.length === 11 ? mascaraCpf(d) : mascaraCnpj(d));
const nome = (s) => String(s ?? '').toUpperCase().replace(/\s+/g, ' ').trim();
const data = (s) => {
  const t = String(s ?? '').trim();
  const iso = t.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  const br = iso ? `${iso[3]}/${iso[2]}/${iso[1]}` : t;
  const m = br.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
  if (!m) return null;
  const d = new Date(Date.UTC(Number(m[3]), Number(m[2]) - 1, Number(m[1])));
  // 31/02 não existe: a data tem de voltar igual depois de virar data de verdade.
  return d.getUTCFullYear() === Number(m[3]) && d.getUTCMonth() === Number(m[2]) - 1 && d.getUTCDate() === Number(m[1]) ? br : null;
};
/** Número como a pessoa escreve (pontos, espaços, hífen); letra ou barra é outro dado, nunca "só os dígitos". */
const numero = (v, max) => {
  const t = String(v ?? '').trim();
  if (!/^\d[\d.\s-]*$/.test(t)) return null;
  const d = digitos(t);
  return d.length >= 1 && d.length <= max && Number(d) > 0 ? String(Number(d)) : null;
};

/** Normalizador e validador de cada campo semântico: devolve o valor limpo ou `null` (inválido). */
const CAMPOS = Object.freeze({
  matricula: (v) => {
    if (!/^\s*\d[\d.\s-]*$/.test(String(v ?? ''))) return null;
    const m = matriculaCertidao(v);
    return /^(?:\d{1,7}|\d{16})$/.test(m) && Number(m) > 0 ? m : null;
  },
  transcricao: (v) => numero(v, 9),
  ato: (v) => numero(v, 6),
  protocolo: (v) => numero(v, 12),
  registro: (v) => numero(v, 9),
  livro: (v) => (/^[0-9A-Z-]{1,10}$/.test(nome(v)) ? nome(v) : null),
  data: (v) => data(v),
  data_casamento: (v) => data(v),
  nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  documento: (v) => (documentoValido(documento(v)) ? documento(v) : null),
  tipo_pessoa: (v) => (['PF', 'PJ'].includes(nome(v)) ? nome(v) : null),
  conjuge1_nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  conjuge2_nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  conjuge1_cpf: (v) => (cpfValido(digitos(v)) ? digitos(v) : null),
  conjuge2_cpf: (v) => (cpfValido(digitos(v)) ? digitos(v) : null),
  condominio: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  produto: (v) => { const p = String(v ?? '').trim(); return p.length >= 2 && p.length <= 60 && !/[<>"]/.test(p) ? p : null; },
  safra: (v) => { const m = String(v ?? '').trim().match(/^(\d{4})\/(\d{4})$/); return m && Number(m[2]) === Number(m[1]) + 1 ? m[0] : null; },
  // Certidão por quesitos: as perguntas vão no campo "Observações" da tela (medido em 03/12/2026, sem limite
  // no HTML); 10 a 1500 caracteres, sem marcação.
  // Usucapião: `{caixa: {arquivo, sha256}}` no volume compartilhado; o envio ao ONR é do preparo (`anexos-onr.js`).
  anexos: (v) => validarAnexos(v),
  quesitos: (v) => {
    const t = String(v ?? '').replace(/\r\n?/g, '\n').trim();
    return t.length >= 10 && t.length <= 1500 && !/[<>]/.test(t) ? t : null;
  },
});

/** Rótulo de cada tipo como `normal()` o deixa (é assim que a grade e o `ddlTipoCertidao` são conferidos). */
export const ROTULO_TIPO = Object.freeze({
  1: 'POSITIVA/NEGATIVA DE PROPRIEDADE', 2: 'VINTENARIA', 4: 'TRANSCRICAO', 5: 'PACTO ANTENUPCIAL',
  6: 'ONUS E ALIENACOES', 7: 'DOCUMENTO ARQUIVADO', 8: 'CONVENCAO DE CONDOMINIO', 9: 'LIVRO 3 - GARANTIAS',
  10: 'OUTROS REGISTROS LIVRO 3 - AUXILIAR', 13: 'POR QUESITOS', 14: 'NEGATIVA DE PENHOR', 16: 'USUCAPIAO', 21: 'CERTIDAO DA SITUACAO JURIDICA ATUALIZADA DO IMOVEL', 22: 'CERTIDAO AGRONEGOCIO',
});

/** Rótulo da opção do `ddlPedidoPor` como o portal escreve (medido); compara-se sempre por `normal()`. */
export const ROTULO_PEDIDO_POR = Object.freeze({
  4: 'Nº de Matrícula/CNM', 5: 'Nº de Transcrição', 6: 'Nome da Pessoa Física ou Jurídica', 7: 'Nº de Registro',
  8: 'Nome dos Pactuantes', 10: 'Nº do Protocolo', 11: 'Nº do Registro do Livro 3', 12: 'Nome do Condomínio', 13: 'Para Fins de Usucapião', 15: 'Busca de Garantias',
});

const tela = (prefixo, botao, portal, { obrigatorios, opcionais = [], medido = false, postback = null, soCpf = false, aceitaCnm = false, anexos = false }) => Object.freeze({
  tela: prefixo, botao: `${prefixo}:${botao}`, portal, obrigatorios, opcionais, medido, soCpf, aceitaCnm, anexos, ...(postback ? { postback } : {}),
});

// Só esta tela mostra o CNS (`hdnIDCartorio`): é a única onde um CNM de 16 dígitos pode ser conferido.
const porMatricula = (medido) => tela('PorMatriculaComComplemento', 'btnGoNext', (c) => ({ hdnTags: c.matricula }),
  { obrigatorios: ['matricula'], medido, aceitaCnm: true });
const porRegistroAto = (medido = false) => tela('PorRegistroAto', 'btnGerar4', (c) => ({
  'PorRegistroAto:txtRegistro': c.registro, 'PorRegistroAto:txtRegistroAto': c.ato }),
  { obrigatorios: ['registro', 'ato'], medido });
const porRegistro = (medido = false) => tela('PorRegistro', 'btnGerar4', (c) => ({ 'PorRegistro:txtRegistro': c.registro }),
  { obrigatorios: ['registro'], medido });
const porTranscricao = (prefixo, medido) => tela(prefixo, 'btnGerar', (c) => ({
  [`${prefixo}:txtTranscricao`]: c.transcricao, ...(c.data ? { [`${prefixo}:txtData`]: c.data } : {}),
  ...(c.livro ? { [`${prefixo}:txtLivro`]: c.livro } : {}) }),
  { obrigatorios: ['transcricao'], opcionais: ['data', 'livro'], medido });
/** Quesitos: a mesma tela do par, com as perguntas no "Observações" dela (03/12/2026, 1º RI Florianópolis). */
const comQuesitos = (base) => Object.freeze({ ...base, portal: (c) => ({ ...base.portal(c), [`${base.tela}:txtObservacao`]: c.quesitos }),
  obrigatorios: [...base.obrigatorios, 'quesitos'] });
const porPessoaGarantia = (medido) => tela('PorTipoPessoaGarantia', 'btnGerar4', (c) => ({
  'PorTipoPessoaGarantia:ddlTipoPessoa': '1', 'PorTipoPessoaGarantia:txtNome': c.nome, 'PorTipoPessoaGarantia:txtCpf': mascaraCpf(c.documento) }),
  { obrigatorios: ['nome', 'documento'], medido, soCpf: true });

/**
 * Catálogo FECHADO `tipo/pedido_por` → tela. `medido` = chegou à confirmação ao vivo (R$ 0), pela medição
 * ou pelo próprio preparo: só esses vão ao ato pago (20 em 01/12/2026, mais 6 em 03/12/2026). Par novo nasce `false`
 * (padrão das fábricas) e o preparo o aceita, para provar antes.
 */
export const PARES = Object.freeze({
  '6/4': porMatricula(true),
  '21/4': porMatricula(true),
  '2/4': tela('PorMatriculaVintenaria', 'btnGerar', (c) => ({ 'PorMatriculaVintenaria:txtMatricula': c.matricula }),
    { obrigatorios: ['matricula'], medido: true }),
  '7/4': tela('PorMatriculaAto', 'btnGerar', (c) => ({ 'PorMatriculaAto:txtMatricula': c.matricula, 'PorMatriculaAto:txtAto': c.ato }),
    { obrigatorios: ['matricula', 'ato'], medido: true }),
  '7/10': tela('PorProtocolo', 'btnGerar4', (c) => ({ 'PorProtocolo:txtProtocolo': c.protocolo }), { obrigatorios: ['protocolo'], medido: true }),
  '7/11': porRegistroAto(true), '8/11': porRegistroAto(true), '22/11': porRegistroAto(true),
  '9/11': porRegistro(true), '10/11': porRegistro(true),
  '6/5': porTranscricao('PorTranscricao', true),
  '2/5': porTranscricao('PorTranscricao', true),
  '4/5': porTranscricao('PorTranscricaoComComplemento', true),
  '1/6': tela('PorTipoPessoa', 'btnGerar4', (c) => (c.tipo_pessoa === 'PJ'
    ? { 'PorTipoPessoa:ddlTipoPessoa': '2', 'PorTipoPessoa:txtRazao': c.nome, 'PorTipoPessoa:txtCNPJ': mascaraCnpj(c.documento) }
    : { 'PorTipoPessoa:ddlTipoPessoa': '1', 'PorTipoPessoa:txtNome': c.nome, 'PorTipoPessoa:txtCpf': mascaraCpf(c.documento) }),
  { obrigatorios: ['tipo_pessoa', 'nome', 'documento'], medido: true,
    postback: { evento: 'PorTipoPessoa$ddlTipoPessoa', campo: 'PorTipoPessoa:ddlTipoPessoa', quando: { tipo_pessoa: 'PJ' } } }),
  '9/6': porPessoaGarantia(true),
  '10/6': porPessoaGarantia(true),
  '5/7': tela('PorRegistroCasamento', 'btnGerar', (c) => ({ 'PorRegistroCasamento:txtRegistro': c.registro,
    ...(c.data_casamento ? { 'PorRegistroCasamento:txtDataCasamento': c.data_casamento } : {}) }),
  { obrigatorios: ['registro'], opcionais: ['data_casamento'], medido: true }),
  '5/8': tela('PorPactuantes', 'btnGerar', (c) => ({ 'PorPactuantes:txtConjuge1': c.conjuge1_nome, 'PorPactuantes:txtConjuge2': c.conjuge2_nome,
    'PorPactuantes:txtCPF1': mascaraCpf(c.conjuge1_cpf), 'PorPactuantes:txtCPF2': mascaraCpf(c.conjuge2_cpf),
    'PorPactuantes:txtDtCasamento': c.data_casamento }),
  // Sem os dois CPFs o portal recusa (medido ao vivo em 01/12/2026).
  { obrigatorios: ['conjuge1_nome', 'conjuge2_nome', 'data_casamento', 'conjuge1_cpf', 'conjuge2_cpf'], medido: true }),
  '8/12': tela('PorCondominio', 'btnGoNext', (c) => ({ 'PorCondominio:txtCondominio': c.condominio }),
    { obrigatorios: ['condominio'], medido: true }),
  '22/15': tela('PorBuscaDeGarantias', 'btnGerar', (c) => ({ 'PorBuscaDeGarantias:txtCPFCNPJDevedor': mascaraDocumento(c.documento),
    'PorBuscaDeGarantias:txtNomeDevedor': c.nome, 'PorBuscaDeGarantias:ddlProduto': c.produto, 'PorBuscaDeGarantias:txtSafraAno': c.safra }),
  { obrigatorios: ['documento', 'nome', 'produto', 'safra'], medido: true }),
  // Quesitos (13) e negativa de penhor (14): telas medidas em 03/12/2026 no 1º RI de Florianópolis e no de
  // Palmas, mesmas do ônus e do Livro 3; as cinco chegaram ao preço ao vivo no mesmo dia (R$ 0, tabelado:
  // 35,20 e 60,58). Usucapião (16) pede dez anexos (requerimento, planta, ART...) e fica fora deste catálogo.
  '13/4': comQuesitos(porMatricula(true)),
  '13/5': comQuesitos(porTranscricao('PorTranscricaoComComplemento', true)),
  '13/11': comQuesitos(porRegistro(true)),
  '14/6': porPessoaGarantia(true),
  '14/11': porRegistro(true),
  // Usucapião (16): tela `PorFinsDeUsucapiao` com dez caixas de anexo. Preço ao vivo com um anexo de teste em
  // 03/12/2026 (R$ 0): 1º RI de Florianópolis R$ 105,59 e 1º de Palmas R$ 60,58, tabelado. Os ids dos anexos só
  // existem depois do envio, então o portal sai do preparo, não daqui.
  '16/13': tela('PorFinsDeUsucapiao', 'btnGoNext', () => ({}), { obrigatorios: ['anexos'], medido: true, anexos: true }),
});

/** O alvo normalizado, ou `null`: par fora do catálogo, campo desconhecido, obrigatório ausente ou inválido. */
export function validarAlvoTipo(alvo) {
  const tipo = String(alvo?.tipo ?? '').trim();
  const pedidoPor = String(alvo?.pedido_por ?? '').trim();
  const par = PARES[`${tipo}/${pedidoPor}`];
  const uf = normal(alvo?.uf);
  const municipio = normal(alvo?.municipio);
  const cartorio = Number(alvo?.cartorio);
  const finalidade = String(alvo?.finalidade ?? '');
  const brutos = alvo?.campos;
  if (!par || !/^[A-Z]{2}$/.test(uf) || !municipio || !Number.isInteger(cartorio) || cartorio < 1 || cartorio > 99
    || !['1', '2', '3', '4', '5'].includes(finalidade) || !brutos || typeof brutos !== 'object' || Array.isArray(brutos)) return null;
  const aceitos = new Set([...par.obrigatorios, ...par.opcionais]);
  const campos = {};
  for (const [k, v] of Object.entries(brutos)) {
    if (!aceitos.has(k) || !CAMPOS[k]) return null;
    if (v === null || v === undefined || String(v).trim() === '') continue;
    const limpo = CAMPOS[k](v);
    if (limpo === null) return null;
    campos[k] = limpo;
  }
  if (par.obrigatorios.some((k) => campos[k] === undefined)) return null;
  if (par.soCpf && campos.documento?.length !== 11) return null;
  if (campos.matricula?.length === 16 && !par.aceitaCnm) return null;
  if (campos.tipo_pessoa && (campos.tipo_pessoa === 'PF') !== (campos.documento?.length === 11)) return null;
  return { uf, municipio, cartorio, tipo, pedido_por: pedidoPor, campos, finalidade,
    chave: String(alvo?.chave_idempotencia ?? ''), emolumento: alvo?.emolumento };
}

/** Os nomes e valores que o portal recebe na tela de digitação, só a partir do catálogo. */
export function camposDoPortal(v) {
  return PARES[`${v.tipo}/${v.pedido_por}`].portal(v.campos);
}

/** O mesmo pedido, para a intenção durável: máscara e caixa não mudam a identidade. */
export function identidadeTipo(v) {
  // Anexo entra pelo conteúdo (sha256): o mesmo arquivo noutro caminho é o mesmo pedido.
  const campos = Object.fromEntries(Object.entries(v.campos).sort(([a], [b]) => a.localeCompare(b)).map(([k, x]) => [k,
    k === 'anexos' ? JSON.stringify(Object.entries(x).sort(([a], [b]) => a.localeCompare(b)).map(([c, a]) => [c, a.sha256])) : normal(x)]));
  return createHash('sha256').update(JSON.stringify([v.uf, normal(v.municipio), Number(v.cartorio), v.tipo, v.pedido_por, campos, v.finalidade]))
    .digest('hex');
}

/**
 * Tela 5 nos dois formatos medidos: a do tabelado traz "Tipo de Certidão" e a linha de Total; a do
 * orçamento (R$ 0,00) não traz nenhum dos dois, igual à da cadeia dominial.
 */
export function lerConfirmacaoTipo(html) {
  const h = String(html ?? '');
  const comTipo = /<th[^>]*>\s*Tipo de Certid/i.test(h);
  const tela = comTipo ? lerConfirmacaoCertidao(h) : lerConfirmacaoCadeia(h);
  return { ...tela, comTipo };
}

/** Confere a tela 5 contra o pedido: UM item, deste cartório, deste tipo e deste pedido; diz o modo. */
export function validarConfirmacaoTipo(tela, v, { cartorioEscolhido = null } = {}) {
  if (tela.itens.length !== 1) throw layout(`carrinho com ${tela.itens.length} itens`);
  const [item] = tela.itens;
  const c = String(item.cartorio ?? '').match(/^\s*(\d+)\s*[º°]?\s*-\s*(.+?)\s*-\s*([A-Z]{2})\s*$/);
  if (!c || Number(c[1]) !== Number(v.cartorio) || c[3] !== v.uf || !mesmaCidade(c[2], v.municipio)
    || (cartorioEscolhido !== null && normal(item.cartorio) !== `${normal(cartorioEscolhido)} - ${v.uf}`)) {
    throw layout('cartório divergente na confirmação');
  }
  if (tela.comTipo && normal(item.tipo) !== ROTULO_TIPO[v.tipo]) throw layout('tipo de certidão divergente');
  const pedido = normal(item.pedido);
  const rotulo = normal(ROTULO_PEDIDO_POR[v.pedido_por]);
  if (!pedido.startsWith(rotulo)) throw layout('pedido divergente na confirmação');
  if (v.pedido_por === '4') {
    const numero = String(item.pedido).match(/Matr[ií]cula\s*\/\s*CNM\s*:\s*([\d.\-/]+)/i)?.[1];
    if (!numero || matriculaCertidao(numero) !== v.campos.matricula) throw layout('pedido divergente na confirmação (matrícula)');
  }
  if (!tela.concluir) throw layout('confirmação sem o botão de concluir');
  const valor = reais(item.valor);
  if (!Number.isFinite(valor) || valor < 0) throw layout('valor ilegível');
  if (valor === 0) {
    if (!tela.custas) throw layout('orçamento sem o aviso de custas');
    return { modo: 'orcamento', emolumento: 0, prazo: item.prazo, saldo: null, credito_disponivel: false, finalidades: tela.finalidades };
  }
  const total = reais(tela.total);
  const saldo = reais(tela.creditos);
  if (!Number.isFinite(total) || Math.round(total * 100) !== Math.round(valor * 100)) throw layout('total divergente');
  if (!Number.isFinite(saldo)) throw layout('créditos ilegíveis');
  return { modo: 'tabelado', emolumento: valor, prazo: item.prazo, saldo, credito_disponivel: tela.credito_disponivel, finalidades: tela.finalidades };
}

/** Portão do robô para os pedidos por tipo (tabelado e orçamento), lido a cada chamada. Padrão: desligado. */
export const certidaoTiposPermitida = () => (process.env.RPA_ONR_CERTIDAO_TIPOS_PERMITIR ?? 'false').toLowerCase() === 'true';

/**
 * Roda na página. Passos 1 a 5 do assistente até a confirmação, no molde do `andarAteConfirmacao` do inteiro
 * teor (que fica intocado): estado, condições, cidade, cartório, tipo + "pedido por" e a tela do par. Nenhum
 * POST aqui gasta; o nome de cada campo vem do catálogo.
 */
async function andarTipoAteConfirmacao({ url, uf, alvo }) {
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
  // O tipo varia por cartório: ausente é resposta (TIPO_INDISPONIVEL), não layout quebrado.
  const tipos = [...exigir(t, 'TipoCertidao:ddlTipoCertidao', 'tipo').querySelectorAll('option')];
  if (!tipos.some((o) => o.getAttribute('value') === alvo.tipo)) throw new Error('TIPO_INDISPONIVEL');
  opcao(t, 'TipoCertidao:ddlTipoCertidao', 'tipo', (o) => o.getAttribute('value') === alvo.tipo && n(o.textContent) === alvo.rotuloTipo);
  t = await enviar(t, { 'TipoCertidao:ddlTipoCertidao': alvo.tipo, __EVENTTARGET: 'TipoCertidao$ddlTipoCertidao', __EVENTARGUMENT: '' });
  const pedidos = [...exigir(t, 'TipoCertidao:ddlPedidoPor', 'pedido por').querySelectorAll('option')];
  if (!pedidos.some((o) => o.getAttribute('value') === alvo.pedido_por)) throw new Error('TIPO_INDISPONIVEL');
  opcao(t, 'TipoCertidao:ddlPedidoPor', 'pedido por', (o) => o.getAttribute('value') === alvo.pedido_por && n(o.textContent) === n(alvo.rotuloPedidoPor));
  const escolha = { 'TipoCertidao:ddlTipoCertidao': alvo.tipo, 'TipoCertidao:ddlPedidoPor': alvo.pedido_por };
  t = await enviar(t, { ...escolha, __EVENTTARGET: 'TipoCertidao$ddlPedidoPor', __EVENTARGUMENT: '' });
  if (el(t, 'TipoCertidao:ddlPedidoPor')?.querySelector('option[selected]')?.getAttribute('value') !== alvo.pedido_por) {
    throw new Error('LAYOUT_DESCONHECIDO: pedido por não ficou selecionado');
  }
  // Na grade do orçamento não há coluna de tipo: é aqui que se garante que o tipo pedido é o escolhido.
  if (el(t, 'TipoCertidao:ddlTipoCertidao')?.querySelector('option[selected]')?.getAttribute('value') !== alvo.tipo) {
    throw new Error('LAYOUT_DESCONHECIDO: tipo não ficou selecionado');
  }
  t = await enviar(t, { ...escolha, ...botao(t, 'TipoCertidao:btnGoNext', 'tipo') });

  // Tela do par: confere o botão e cada campo ANTES de enviar; select só com opção existente.
  exigir(t, alvo.botao, 'tela do pedido');
  const cns = el(t, 'PorMatriculaComComplemento:hdnIDCartorio')?.getAttribute('value') ?? null;
  if (alvo.postback) {
    exigir(t, alvo.postback.campo, 'tela do pedido');
    t = await enviar(t, { [alvo.postback.campo]: alvo.campos[alvo.postback.campo], __EVENTTARGET: alvo.postback.evento, __EVENTARGUMENT: '' });
  }
  for (const [nome, valor] of Object.entries(alvo.campos)) {
    const e = exigir(t, nome, 'tela do pedido');
    if (e.tagName === 'SELECT' && ![...e.querySelectorAll('option')].some((o) => o.getAttribute('value') === valor)) {
      throw new Error(`DADOS_RECUSADOS: opção inexistente em ${nome.split(':').pop()}`);
    }
  }
  t = await enviar(t, { ...alvo.campos, ...botao(t, alvo.botao, 'tela do pedido') });
  const form = t.doc.querySelector('form');
  if (!form || !el(t, 'Confirmacao:ddlTipoFinalidade')) {
    // Ficou na mesma tela: o portal recusou o dado (validador visível); senão, tela desconhecida.
    if (el(t, alvo.botao)) {
      const avisos = [...t.doc.querySelectorAll('span[id]')]
        .filter((s) => /_(rfv|rev|cv|val|lblMsg|lblMensagem|lblErro)/i.test(s.id) && !/hidden|none/i.test(s.getAttribute('style') ?? ''))
        .map((s) => s.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean);
      throw new Error(`DADOS_RECUSADOS: ${avisos.join(' · ').slice(0, 160) || 'o portal não aceitou os dados'}`);
    }
    throw new Error('LAYOUT_DESCONHECIDO: não chegou à confirmação');
  }
  return { url: t.url, html: t.html, campos: Object.fromEntries(campos(form)), cns, cartorio: cartorio.textContent.trim() };
}

/** R$ 0: anda até a confirmação deste par e confere a tela. `TIPO_INDISPONIVEL`/`DADOS_RECUSADOS` são respostas. */
export async function prepararCertidaoTipo(page, alvo, { enviar = enviarAnexos } = {}) {
  const v = validarAlvoTipo(alvo);
  if (!v) return { estado: 'PEDIDO_INVALIDO' };
  const uf = UFS_CERTIDAO[v.uf];
  if (!uf) throw layout('UF fora do mapa do assistente');
  const par = PARES[`${v.tipo}/${v.pedido_por}`];
  const portal = camposDoPortal(v);
  const postback = par.postback && Object.entries(par.postback.quando).every(([k, x]) => v.campos[k] === x)
    ? { evento: par.postback.evento, campo: par.postback.campo } : null;
  await page.goto(URL_ASSISTENTE, { waitUntil: 'domcontentloaded', timeout: 60000 });
  if (par.anexos) {
    // Antes de andar o formulário, na mesma sessão: cada anexo vira um id que vai no hidden da tela.
    const cookies = (await page.cookies('https://ridigital.org.br/FlashUpload/Uploadify.aspx')).map(({ name, value }) => `${name}=${value}`).join('; ');
    Object.assign(portal, await enviar(v.campos.anexos, { cookie: cookies }));
  }
  let r;
  try {
    r = await page.evaluate(andarTipoAteConfirmacao, { url: URL_ASSISTENTE, uf, alvo: {
      municipio: v.municipio, cartorio: v.cartorio, tipo: v.tipo, rotuloTipo: ROTULO_TIPO[v.tipo], pedido_por: v.pedido_por,
      rotuloPedidoPor: ROTULO_PEDIDO_POR[v.pedido_por], tela: par.tela, botao: par.botao, campos: portal, postback } });
  } catch (e) {
    const m = String(e?.message ?? e);
    if (/^TIPO_INDISPONIVEL/.test(m)) return { estado: 'TIPO_INDISPONIVEL' };
    if (/^DADOS_RECUSADOS/.test(m)) return { estado: 'DADOS_RECUSADOS', mensagem: m.replace(/^DADOS_RECUSADOS:\s*/, '').slice(0, 160) };
    if (/SESSAO_EXPIRADA/.test(m)) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'assistente de pedido mandou para o login');
    throw new FalhaRpa(/TIMEOUT/.test(m) ? CODIGO.TIMEOUT : CODIGO.FORMA_INESPERADA, m.slice(0, 200));
  }
  const cns = /^\d{6}$/.test(r.cns ?? '') ? r.cns : null;
  if (v.campos.matricula?.length === 16 && !(cns && v.campos.matricula.startsWith(cns))) throw layout('CNS divergente do CNM');
  const valores = validarConfirmacaoTipo(lerConfirmacaoTipo(r.html), v, { cartorioEscolhido: r.cartorio });
  // A tela crua vai junto: o "Concluir" acha o botão nela (o tabelado a recebe da etapa de créditos).
  return { estado: 'SUCESSO', ...valores, cns, tipo: v.tipo, pedido_por: v.pedido_por,
    medido: par.medido, tela: { url: r.url, html: r.html, campos: r.campos, cartorio: r.cartorio, emolumento: valores.emolumento } };
}

/** A rota de preparo, testável: alvo inválido nem entra na fila; a tela crua nunca sai do nó. */
export async function rotaPreparoTipo(corpo, { preparar }) {
  if (!validarAlvoTipo(corpo)) return { estado: 'PEDIDO_INVALIDO' };
  const { tela, ...resto } = await preparar(corpo);
  return resto;
}

/** Intenção durável dos pedidos por tipo, no volume do nó. Nunca expira: dúvida se reconcilia, não se repete. */
export const RAIZ_TIPOS = '/estado/onr/certidao-tipo/pedidos';
const PASTA_EVIDENCIA = 'app/private/rpa/ridigital/pedido-certidao';
const PROTOCOLO_CD = /^P\d{11}D$/;
const UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i;
const sha = (x) => createHash('sha256').update(JSON.stringify(x)).digest('hex');
const centavos = (x) => Math.round(Number(x) * 100);

/**
 * ATO PAGO do tabelado: "Saldo de Créditos" e "Concluir", só depois da intenção durável. Entre os dois cliques
 * a tela é conferida com a regra DESTE tipo (a do inteiro teor exige matrícula de inteiro teor e travaria o
 * ato no meio). Nunca repetir; resposta crua redigida para o disco.
 */
export async function protocolarTipo(page, v, tela, { chave, registrarProtocolo = async () => {},
  salvarEvidencia = async (etapa, html) => {
    await mkdir(`/dados/${PASTA_EVIDENCIA}`, { recursive: true });
    await writeFile(`/dados/${PASTA_EVIDENCIA}/tipo-${chave}-${etapa}.html`, redigir(html), { mode: 0o600 });
  } }) {
  if (tela?.url !== URL_ASSISTENTE) throw layout('URL da confirmação divergente');
  let atual = tela;
  const etapas = [];
  for (const etapa of ['credito', 'concluir']) {
    const r = await page.evaluate(enviarPassoPagoCertidao, { tela: atual, finalidade: String(v.finalidade), etapa });
    etapas.push(etapa);
    if (r.protocolo) await registrarProtocolo(r.protocolo);
    await salvarEvidencia(etapa, r.html);
    if (r.protocolo) return { protocolo: r.protocolo, saldo_depois: creditosDaTela(r.html), etapas };
    if (etapa === 'credito') {
      const conf = validarConfirmacaoTipo(lerConfirmacaoTipo(r.html), v, { cartorioEscolhido: tela.cartorio });
      if (conf.modo !== 'tabelado' || centavos(conf.emolumento) !== centavos(tela.emolumento)) throw layout('total mudou depois da escolha de créditos');
      atual = r;
    }
  }
  return { protocolo: null, etapas };
}

/**
 * Fronteira do pedido TABELADO, testada com dublês. Ordem: guardado → portão → preparo grátis → modo, cotação,
 * teto, saldo e crédito → reserva durável → o par pago → protocolo durável. Antes da reserva nada foi enviado.
 */
export async function executarPedidoTipo(alvo, d, { valorMaximo = null } = {}) {
  const v = validarAlvoTipo(alvo);
  const chave = String(alvo?.chave_idempotencia ?? '');
  if (!v || !UUID.test(chave)) return { estado: 'PEDIDO_INVALIDO' };
  if (!PARES[`${v.tipo}/${v.pedido_por}`].medido) return { estado: 'PAR_NAO_MEDIDO' };
  const identidade = identidadeTipo(v);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.protocolo ? 'JA_EXISTE' : 'AMBIGUO' };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  let preparo;
  try { preparo = await d.preparar(alvo); } catch (e) { return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) }; }
  if (['TIPO_INDISPONIVEL', 'DADOS_RECUSADOS'].includes(preparo?.estado)) {
    return { estado: preparo.estado, ...(preparo.mensagem ? { mensagem: preparo.mensagem } : {}) };
  }
  if (preparo?.estado !== 'SUCESSO') return { estado: 'NAO_ENVIADO', motivo: 'preparo sem sucesso' };
  if (preparo.modo !== 'tabelado') return { estado: 'MODO_DIVERGENTE' };
  const real = centavos(preparo.emolumento);
  if (!(real > 0) || real !== centavos(alvo.emolumento) || (Number.isFinite(valorMaximo) && real > centavos(valorMaximo))) {
    return { estado: 'COTACAO_DIVERGENTE', emolumento: preparo.emolumento };
  }
  if (!Number.isFinite(d.teto) || real > centavos(d.teto)) return { estado: 'TETO_EXCEDIDO' };
  if (!Number.isFinite(preparo.saldo) || centavos(preparo.saldo) < real) return { estado: 'SEM_SALDO', saldo: preparo.saldo };
  if (!preparo.credito_disponivel || !(preparo.finalidades ?? []).includes(v.finalidade)) return { estado: 'CREDITO_INDISPONIVEL' };
  if (d.diaAtual && d.diaAtual() !== d.dia) return { estado: 'NAO_ENVIADO', motivo: 'O dia mudou durante a preparação; nenhum ato enviado.' };
  if (preparo.tela?.url !== URL_ASSISTENTE) return { estado: 'NAO_ENVIADO', motivo: 'tela da confirmação fora do assistente' };
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['chave', chave]), chave_idempotencia: chave, cns: preparo.cns ?? null,
    alvo: { uf: v.uf, municipio: v.municipio, cartorio: v.cartorio, tipo: v.tipo, pedido_por: v.pedido_por }, finalidade: v.finalidade,
    modo: 'tabelado', dia: d.dia, saldo_antes: preparo.saldo, emolumento_cotado: real / 100, criado_em: new Date().toISOString() };
  // Reserva EXCLUSIVA e durável ANTES do 1º POST que pode debitar; quem impede dois pedidos iguais é o Laravel.
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  const registrarProtocolo = async (protocolo) => {
    if (!PROTOCOLO_CD.test(protocolo ?? '')) throw new Error('protocolo inválido');
    await d.gravar(chave, { ...intento, estado: 'PROTOCOLADO', protocolo });
  };
  let resultado = null;
  try { resultado = await d.protocolar(alvo, preparo, chave, registrarProtocolo); } catch { /* a intenção conserva a dúvida */ }
  let protocolo = resultado?.protocolo;
  if (!PROTOCOLO_CD.test(protocolo ?? '')) protocolo = (await d.ler(chave))?.protocolo;
  if (!PROTOCOLO_CD.test(protocolo ?? '')) return { ...intento, etapas: resultado?.etapas ?? [] };
  const aceito = { ...intento, estado: 'PROTOCOLADO', protocolo, etapas: resultado?.etapas ?? [] };
  await d.gravar(chave, aceito);
  const depois = resultado?.saldo_depois;
  if (Number.isFinite(depois)) {
    const delta = centavos(preparo.saldo - depois);
    aceito.saldo_depois = depois;
    aceito.emolumento_debitado = delta === real ? delta / 100 : null;
    aceito.debito_divergente = delta !== real;
    try { await d.gravar(chave, aceito); } catch { /* protocolo já salvo */ }
  }
  return aceito;
}

const CAMPOS_ESTADO_TIPO = ['chave_idempotencia', 'alvo', 'finalidade', 'cns', 'dia', 'saldo_antes', 'saldo_depois', 'emolumento_cotado',
  'emolumento_debitado', 'debito_divergente', 'protocolo', 'motivo', 'criado_em'];

/** Leitura local da intenção, sem portão nem autorização. `AUSENTE` não prova que o portal não recebeu nada. */
export async function estadoGuardadoTipo(chave, ler) {
  if (!UUID.test(String(chave ?? ''))) return null;
  const r = await ler(chave);
  if (!r) return { estado: 'AUSENTE', chave_idempotencia: chave };
  return { ...Object.fromEntries(CAMPOS_ESTADO_TIPO.filter((k) => Object.hasOwn(r, k)).map((k) => [k, r[k]])), estado: r.estado };
}

/** Deps reais do tabelado: preparo e o par pago na MESMA página, dentro da fila da conta. */
export const pedirCertidaoTipo = (page, alvo, { valorMaximo = null } = {}) => executarPedidoTipo(alvo, {
  ...estadoPedidosVm(RAIZ_TIPOS), permitir: certidaoTiposPermitida(), teto: config.onr.tetoEmolumento, dia: diaDeHoje(), diaAtual: diaDeHoje,
  preparar: (a) => prazoVm(() => prepararCertidaoTipo(page, a), 85000),
  protocolar: (a, preparo, chave, registrar) => prazoVm(() => protocolarTipo(page, validarAlvoTipo(a), preparo.tela,
    { chave, registrarProtocolo: registrar }), 130000),
}, { valorMaximo });

export const estadoTipo = (chave) => estadoGuardadoTipo(chave, estadoPedidosVm(RAIZ_TIPOS).ler);

/** Pedido de ORÇAMENTO: só o "Concluir" (R$ 0 no portal, medido na cadeia em 18/11/2026). Nunca repetir. */
export async function protocolarOrcamentoTipo(page, v, tela, { chave, registrarProtocolo = async () => {},
  salvarEvidencia = async (html) => {
    await mkdir(`/dados/${PASTA_EVIDENCIA}`, { recursive: true });
    await writeFile(`/dados/${PASTA_EVIDENCIA}/tipo-${chave}-orcamento.html`, redigir(html), { mode: 0o600 });
  } }) {
  if (tela?.url !== URL_ASSISTENTE) throw layout('URL da confirmação divergente');
  const r = await page.evaluate(enviarPassoPagoCertidao, { tela, finalidade: String(v.finalidade), etapa: 'concluir' });
  if (r.protocolo) await registrarProtocolo(r.protocolo);
  await salvarEvidencia(r.html);
  return { protocolo: r.protocolo ?? null };
}

/**
 * Fronteira do pedido de ORÇAMENTO (vintenária, propriedade, agronegócio e o que a tela der a R$ 0,00), no
 * molde da cadeia dominial: a tela tem de estar em modo orçamento; um "Concluir" por chave; intenção antes.
 * A leitura do orçamento e a quitação da cadeia conferem matrícula e ainda não servem a estes tipos.
 */
export async function executarOrcamentoTipo(alvo, d) {
  const v = validarAlvoTipo(alvo);
  const chave = String(alvo?.chave_idempotencia ?? '');
  if (!v || !UUID.test(chave)) return { estado: 'PEDIDO_INVALIDO' };
  if (!PARES[`${v.tipo}/${v.pedido_por}`].medido) return { estado: 'PAR_NAO_MEDIDO' };
  const identidade = identidadeTipo(v);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.protocolo ? 'JA_EXISTE' : 'AMBIGUO' };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  let preparo;
  try { preparo = await d.preparar(alvo); } catch (e) { return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) }; }
  if (['TIPO_INDISPONIVEL', 'DADOS_RECUSADOS'].includes(preparo?.estado)) {
    return { estado: preparo.estado, ...(preparo.mensagem ? { mensagem: preparo.mensagem } : {}) };
  }
  if (preparo?.estado !== 'SUCESSO') return { estado: 'NAO_ENVIADO', motivo: 'preparo sem sucesso' };
  // Valor na confirmação = este tipo é cobrado na hora neste cartório: não é o fluxo de orçamento.
  if (preparo.modo !== 'orcamento' || preparo.emolumento !== 0) return { estado: 'COTACAO_DIVERGENTE', emolumento: preparo.emolumento };
  if (!(preparo.finalidades ?? []).includes(v.finalidade)) return { estado: 'NAO_ENVIADO', motivo: 'finalidade fora da tela' };
  // O "Concluir" é achado na tela crua: sem ela, ou com o botão desabilitado, nada pode ser enviado.
  const concluir = String(preparo.tela?.html ?? '').match(/<input[^>]*name="Confirmacao:btnConcluirPedido"[^>]*>/i)?.[0];
  if (preparo.tela?.url !== URL_ASSISTENTE || !concluir || /\bdisabled\b/i.test(concluir)) {
    return { estado: 'NAO_ENVIADO', motivo: 'confirmação sem o "Concluir" habilitado' };
  }
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['chave', chave]), chave_idempotencia: chave, cns: preparo.cns ?? null,
    alvo: { uf: v.uf, municipio: v.municipio, cartorio: v.cartorio, tipo: v.tipo, pedido_por: v.pedido_por }, finalidade: v.finalidade,
    modo: 'orcamento', dia: d.dia, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  const registrar = async (protocolo) => {
    if (!PROTOCOLO_CD.test(protocolo ?? '')) throw new Error('protocolo inválido');
    await d.gravar(chave, { ...intento, estado: 'PROTOCOLADO', protocolo });
  };
  let protocolo;
  try { protocolo = (await d.protocolar(alvo, preparo, chave, registrar))?.protocolo; } catch { /* a intenção conserva a dúvida */ }
  if (!PROTOCOLO_CD.test(protocolo ?? '')) protocolo = (await d.ler(chave))?.protocolo;
  if (!PROTOCOLO_CD.test(protocolo ?? '')) return intento;
  const aceito = { ...intento, estado: 'PROTOCOLADO', protocolo };
  await d.gravar(chave, aceito);
  return aceito;
}

/**
 * O que já existe para a chave responde ANTES do portão, e só se for o MESMO pedido (alvo e rota): outra
 * matrícula com a mesma chave nunca recebe o protocolo alheio. `null` = siga para o pedido.
 */
export async function conferirGuardadoTipo(corpo, ler, modo) {
  const chave = String(corpo?.chave_idempotencia ?? '');
  if (!UUID.test(chave)) return { estado: 'PEDIDO_INVALIDO' };
  const v = validarAlvoTipo(corpo);
  const r = await ler(chave);
  if (r) {
    if (!v || r.identidade !== identidadeTipo(v) || (r.modo ?? 'tabelado') !== modo) return { estado: 'CHAVE_DIVERGENTE' };
    const guardado = await estadoGuardadoTipo(chave, async () => r);
    return { ...guardado, estado: r.protocolo ? 'JA_EXISTE' : r.estado };
  }
  return v ? null : { estado: 'PEDIDO_INVALIDO' };
}

/** Rota do tabelado: o guardado confere identidade; depois a `rotaPedidoCE` (portão, autorização com valor, fila). */
export async function rotaPedidoTipo(corpo, { ler, permitido, autorizar, fila, pedir, abandonada }) {
  const pronto = await conferirGuardadoTipo(corpo, ler, 'tabelado');
  if (pronto) return pronto;
  return rotaPedidoCE(corpo, { permitido, guardado: async () => ({ estado: 'AUSENTE' }), autorizar, fila, pedir, abandonada });
}

/** Rota do orçamento: guardado, portão, autorização fora e DENTRO da fila, e quem desistiu antes não pede. */
export async function rotaOrcamentoTipo(corpo, { ler, permitido, autorizar, fila, pedir, abandonada = () => false }) {
  const pronto = await conferirGuardadoTipo(corpo, ler, 'orcamento');
  if (pronto) return pronto;
  if (!permitido()) return { estado: 'PROTOCOLO_DESLIGADO' };
  const aut = await autorizar();
  if (!aut.ok) return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
  return fila(async () => {
    if (abandonada()) return { estado: 'ABANDONADO', motivo: 'quem chamou desistiu antes do pedido' };
    const de = await autorizar();
    if (!de.ok) return { estado: 'NAO_AUTORIZADO', motivo: de.motivo };
    return pedir(corpo);
  });
}

/** Intenção crua (com identidade): só para a conferência das rotas, nunca para a resposta. */
export const lerIntencaoTipo = (chave) => estadoPedidosVm(RAIZ_TIPOS).ler(chave);

export const pedirOrcamentoTipo = (page, alvo) => executarOrcamentoTipo(alvo, {
  ...estadoPedidosVm(RAIZ_TIPOS), permitir: certidaoTiposPermitida(), dia: diaDeHoje(),
  preparar: (a) => prazoVm(() => prepararCertidaoTipo(page, a), 85000),
  protocolar: (a, preparo, chave, registrar) => prazoVm(() => protocolarOrcamentoTipo(page, validarAlvoTipo(a), preparo.tela,
    { chave, registrarProtocolo: registrar }), 90000),
});
