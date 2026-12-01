import { createHash } from 'node:crypto';

import { matriculaCertidao } from './certidao-ato.js';
import { layout, lerConfirmacaoCertidao, mesmaCidade, normal, reais } from './certidao-formulario.js';
import { lerConfirmacaoCadeia } from './cadeia-pedido.js';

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
  return iso ? `${iso[3]}/${iso[2]}/${iso[1]}` : t;
};

/** Normalizador e validador de cada campo semântico: devolve o valor limpo ou `null` (inválido). */
const CAMPOS = Object.freeze({
  matricula: (v) => { const m = matriculaCertidao(v); return /^(?:\d{1,7}|\d{16})$/.test(m) && Number(m) > 0 ? m : null; },
  transcricao: (v) => (/^\d{1,9}$/.test(digitos(v)) && Number(digitos(v)) > 0 ? String(Number(digitos(v))) : null),
  ato: (v) => (/^\d{1,6}$/.test(digitos(v)) && Number(digitos(v)) > 0 ? String(Number(digitos(v))) : null),
  protocolo: (v) => (/^\d{1,12}$/.test(digitos(v)) && Number(digitos(v)) > 0 ? String(Number(digitos(v))) : null),
  registro: (v) => (/^\d{1,9}$/.test(digitos(v)) && Number(digitos(v)) > 0 ? String(Number(digitos(v))) : null),
  livro: (v) => (/^[0-9A-Z-]{1,10}$/.test(nome(v)) ? nome(v) : null),
  data: (v) => (/^\d{2}\/\d{2}\/\d{4}$/.test(data(v)) ? data(v) : null),
  data_casamento: (v) => (/^\d{2}\/\d{2}\/\d{4}$/.test(data(v)) ? data(v) : null),
  nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  documento: (v) => (documentoValido(documento(v)) ? documento(v) : null),
  tipo_pessoa: (v) => (['PF', 'PJ'].includes(nome(v)) ? nome(v) : null),
  conjuge1_nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  conjuge2_nome: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  conjuge1_cpf: (v) => (cpfValido(digitos(v)) ? digitos(v) : null),
  conjuge2_cpf: (v) => (cpfValido(digitos(v)) ? digitos(v) : null),
  condominio: (v) => (nome(v).length >= 3 && nome(v).length <= 150 ? nome(v) : null),
  produto: (v) => { const p = String(v ?? '').trim(); return p.length >= 2 && p.length <= 60 && !/[<>"]/.test(p) ? p : null; },
  safra: (v) => (/^\d{4}\/\d{4}$/.test(String(v ?? '').trim()) ? String(v).trim() : null),
});

/** Rótulo de cada tipo como `normal()` o deixa (é assim que a grade e o `ddlTipoCertidao` são conferidos). */
export const ROTULO_TIPO = Object.freeze({
  1: 'POSITIVA/NEGATIVA DE PROPRIEDADE', 2: 'VINTENARIA', 4: 'TRANSCRICAO', 5: 'PACTO ANTENUPCIAL',
  6: 'ONUS E ALIENACOES', 7: 'DOCUMENTO ARQUIVADO', 8: 'CONVENCAO DE CONDOMINIO', 9: 'LIVRO 3 - GARANTIAS',
  10: 'OUTROS REGISTROS LIVRO 3 - AUXILIAR', 21: 'CERTIDAO DA SITUACAO JURIDICA ATUALIZADA DO IMOVEL', 22: 'CERTIDAO AGRONEGOCIO',
});

/** Rótulo da opção do `ddlPedidoPor` como o portal escreve (medido); compara-se sempre por `normal()`. */
export const ROTULO_PEDIDO_POR = Object.freeze({
  4: 'Nº de Matrícula/CNM', 5: 'Nº de Transcrição', 6: 'Nome da Pessoa Física ou Jurídica', 7: 'Nº de Registro',
  8: 'Nome dos Pactuantes', 10: 'Nº do Protocolo', 11: 'Nº do Registro do Livro 3', 12: 'Nome do Condomínio', 15: 'Busca de Garantias',
});

const tela = (prefixo, botao, portal, { obrigatorios, opcionais = [], medido = false, postback = null, soCpf = false }) => Object.freeze({
  tela: prefixo, botao: `${prefixo}:${botao}`, portal, obrigatorios, opcionais, medido, soCpf, ...(postback ? { postback } : {}),
});

const porMatricula = (medido) => tela('PorMatriculaComComplemento', 'btnGoNext', (c) => ({ hdnTags: c.matricula }),
  { obrigatorios: ['matricula'], medido });
const porRegistroAto = (medido = false) => tela('PorRegistroAto', 'btnGerar4', (c) => ({
  'PorRegistroAto:txtRegistro': c.registro, ...(c.ato ? { 'PorRegistroAto:txtRegistroAto': c.ato } : {}) }),
  { obrigatorios: ['registro'], opcionais: ['ato'], medido });
const porTranscricao = (prefixo, medido) => tela(prefixo, 'btnGerar', (c) => ({
  [`${prefixo}:txtTranscricao`]: c.transcricao, ...(c.data ? { [`${prefixo}:txtData`]: c.data } : {}),
  ...(c.livro ? { [`${prefixo}:txtLivro`]: c.livro } : {}) }),
  { obrigatorios: ['transcricao'], opcionais: ['data', 'livro'], medido });
const porPessoaGarantia = (medido) => tela('PorTipoPessoaGarantia', 'btnGerar4', (c) => ({
  'PorTipoPessoaGarantia:ddlTipoPessoa': '1', 'PorTipoPessoaGarantia:txtNome': c.nome, 'PorTipoPessoaGarantia:txtCpf': mascaraCpf(c.documento) }),
  { obrigatorios: ['nome', 'documento'], medido, soCpf: true });

/**
 * Catálogo FECHADO `tipo/pedido_por` → tela. `medido` = andou até a confirmação em 01/12/2026: só esses
 * vão ao ato pago. Os demais o preparo (R$ 0) aceita, para serem provados antes.
 */
export const PARES = Object.freeze({
  '6/4': porMatricula(true),
  '21/4': porMatricula(true),
  '2/4': tela('PorMatriculaVintenaria', 'btnGerar', (c) => ({ 'PorMatriculaVintenaria:txtMatricula': c.matricula }),
    { obrigatorios: ['matricula'], medido: true }),
  '7/4': tela('PorMatriculaAto', 'btnGerar', (c) => ({ 'PorMatriculaAto:txtMatricula': c.matricula, 'PorMatriculaAto:txtAto': c.ato }),
    { obrigatorios: ['matricula', 'ato'], medido: true }),
  '7/10': tela('PorProtocolo', 'btnGerar4', (c) => ({ 'PorProtocolo:txtProtocolo': c.protocolo }), { obrigatorios: ['protocolo'] }),
  '7/11': porRegistroAto(), '8/11': porRegistroAto(), '9/11': porRegistroAto(), '10/11': porRegistroAto(), '22/11': porRegistroAto(),
  '6/5': porTranscricao('PorTranscricao', false),
  '2/5': porTranscricao('PorTranscricao', false),
  '4/5': porTranscricao('PorTranscricaoComComplemento', true),
  '1/6': tela('PorTipoPessoa', 'btnGerar4', (c) => (c.tipo_pessoa === 'PJ'
    ? { 'PorTipoPessoa:ddlTipoPessoa': '2', 'PorTipoPessoa:txtRazao': c.nome, 'PorTipoPessoa:txtCNPJ': mascaraCnpj(c.documento) }
    : { 'PorTipoPessoa:ddlTipoPessoa': '1', 'PorTipoPessoa:txtNome': c.nome, 'PorTipoPessoa:txtCpf': mascaraCpf(c.documento) }),
  { obrigatorios: ['tipo_pessoa', 'nome', 'documento'], medido: true,
    postback: { evento: 'PorTipoPessoa$ddlTipoPessoa', campo: 'PorTipoPessoa:ddlTipoPessoa', quando: { tipo_pessoa: 'PJ' } } }),
  '9/6': porPessoaGarantia(false),
  '10/6': porPessoaGarantia(true),
  '5/7': tela('PorRegistroCasamento', 'btnGerar', (c) => ({ 'PorRegistroCasamento:txtRegistro': c.registro,
    ...(c.data_casamento ? { 'PorRegistroCasamento:txtDataCasamento': c.data_casamento } : {}) }),
  { obrigatorios: ['registro'], opcionais: ['data_casamento'], medido: true }),
  '5/8': tela('PorPactuantes', 'btnGerar', (c) => ({ 'PorPactuantes:txtConjuge1': c.conjuge1_nome, 'PorPactuantes:txtConjuge2': c.conjuge2_nome,
    ...(c.conjuge1_cpf ? { 'PorPactuantes:txtCPF1': mascaraCpf(c.conjuge1_cpf) } : {}),
    ...(c.conjuge2_cpf ? { 'PorPactuantes:txtCPF2': mascaraCpf(c.conjuge2_cpf) } : {}),
    ...(c.data_casamento ? { 'PorPactuantes:txtDtCasamento': c.data_casamento } : {}) }),
  { obrigatorios: ['conjuge1_nome', 'conjuge2_nome'], opcionais: ['conjuge1_cpf', 'conjuge2_cpf', 'data_casamento'] }),
  '8/12': tela('PorCondominio', 'btnGoNext', (c) => ({ 'PorCondominio:txtCondominio': c.condominio }),
    { obrigatorios: ['condominio'], medido: true }),
  '22/15': tela('PorBuscaDeGarantias', 'btnGerar', (c) => ({ 'PorBuscaDeGarantias:txtCPFCNPJDevedor': mascaraDocumento(c.documento),
    'PorBuscaDeGarantias:txtNomeDevedor': c.nome, 'PorBuscaDeGarantias:ddlProduto': c.produto, 'PorBuscaDeGarantias:txtSafraAno': c.safra }),
  { obrigatorios: ['documento', 'nome', 'produto', 'safra'], medido: true }),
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
  const campos = Object.fromEntries(Object.entries(v.campos).sort(([a], [b]) => a.localeCompare(b)).map(([k, x]) => [k, normal(x)]));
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
