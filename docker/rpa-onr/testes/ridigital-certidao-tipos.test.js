import assert from 'node:assert/strict';
import test from 'node:test';

import { PARES, ROTULO_TIPO, camposDoPortal, identidadeTipo, validarAlvoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const base = { uf: 'ms', municipio: 'Dourados', cartorio: '1', finalidade: '2', chave_idempotencia: '00000000-0000-4000-8000-000000000001' };
const alvo = (tipo, pedido_por, campos, mais = {}) => ({ ...base, tipo, pedido_por, campos, ...mais });

test('par fora do catálogo é recusado', () => {
  assert.equal(validarAlvoTipo(alvo('3', '4', { matricula: '19097' })), null); // inteiro teor tem robô próprio
  assert.equal(validarAlvoTipo(alvo('18', '4', { matricula: '19097' })), null); // cadeia tem robô próprio
  assert.equal(validarAlvoTipo(alvo('6', '9', { endereco: 'x' })), null); // endereço fora desta leva
  assert.equal(validarAlvoTipo(alvo('99', '4', { matricula: '1' })), null);
});

test('campo que o par não conhece é recusado, nunca repassado ao portal', () => {
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097', 'Confirmacao:btnSaldoCreditos': 'x' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097', ato: '1' })), null);
});

test('obrigatório vazio, documento inválido, UF, cartório ou finalidade ruins são recusados', () => {
  assert.equal(validarAlvoTipo(alvo('7', '4', { matricula: '19097' })), null); // ato obrigatório
  assert.equal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO', documento: '111.111.111-11' })), null);
  assert.equal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'XX', nome: 'FULANO', documento: '529.982.247-25' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { uf: 'S1' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { cartorio: '0' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }, { finalidade: '9' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: 'abc' })), null);
  assert.equal(validarAlvoTipo(alvo('22', '15', { documento: '52998224725', nome: 'FULANO', produto: 'Arroz', safra: '2026' })), null);
  assert.equal(validarAlvoTipo(alvo('5', '8', { conjuge1_nome: 'FULANO', conjuge2_nome: 'BELTRANA', data_casamento: '20/05/2015' })), null); // sem CPFs
  assert.equal(validarAlvoTipo(alvo('7', '11', { registro: '1000' })), null); // ato obrigatório
  // Livro 3 auxiliar por nome: a tela medida só tem CPF (PJ não foi medida).
  assert.equal(validarAlvoTipo(alvo('10', '6', { nome: 'EMPRESA', documento: '63112970000107' })), null);
  assert.ok(validarAlvoTipo(alvo('10', '6', { nome: 'FULANO', documento: '52998224725' })));
});

test('normaliza o alvo: UF, documento e matrícula só com dígitos', () => {
  const v = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'pf', nome: ' Fulano  de Tal ', documento: '529.982.247-25' }));
  assert.deepEqual(v.campos, { tipo_pessoa: 'PF', nome: 'FULANO DE TAL', documento: '52998224725' });
  assert.equal(v.uf, 'MS');
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '019.097' })).campos.matricula, '19097');
});

test('campos do portal saem do catálogo, nunca do corpo', () => {
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('2', '4', { matricula: '19097' }))), { 'PorMatriculaVintenaria:txtMatricula': '19097' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('6', '4', { matricula: '19097' }))), { hdnTags: '19097' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('7', '4', { matricula: '19097', ato: '3' }))),
    { 'PorMatriculaAto:txtMatricula': '19097', 'PorMatriculaAto:txtAto': '3' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO', documento: '52998224725' }))),
    { 'PorTipoPessoa:ddlTipoPessoa': '1', 'PorTipoPessoa:txtNome': 'FULANO', 'PorTipoPessoa:txtCpf': '529.982.247-25' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PJ', nome: 'EMPRESA', documento: '63112970000107' }))),
    { 'PorTipoPessoa:ddlTipoPessoa': '2', 'PorTipoPessoa:txtRazao': 'EMPRESA', 'PorTipoPessoa:txtCNPJ': '63.112.970/0001-07' });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('22', '15', { documento: '52998224725', nome: 'FULANO', produto: 'Arroz', safra: '2025/2026' }))),
    { 'PorBuscaDeGarantias:txtCPFCNPJDevedor': '529.982.247-25', 'PorBuscaDeGarantias:txtNomeDevedor': 'FULANO',
      'PorBuscaDeGarantias:ddlProduto': 'Arroz', 'PorBuscaDeGarantias:txtSafraAno': '2025/2026' });
});

test('PJ por nome exige o postback do tipo de pessoa antes dos campos', () => {
  assert.deepEqual(PARES['1/6'].postback, { evento: 'PorTipoPessoa$ddlTipoPessoa', campo: 'PorTipoPessoa:ddlTipoPessoa', quando: { tipo_pessoa: 'PJ' } });
});

test('só o que chegou à confirmação ao vivo pode ser pedido pago', () => {
  const medidos = Object.entries(PARES).filter(([, p]) => p.medido).map(([k]) => k).sort();
  const novos = ['13/4', '13/5', '13/11', '14/6', '14/11'];
  // 20 chegaram ao preço ao vivo em 01/12; quesitos e penhor, em 03/12 (Florianópolis e Palmas)
  assert.deepEqual(medidos, Object.keys(PARES).sort());
  assert.equal(medidos.length, 26); // + usucapião, com anexo de teste, em 03/12
  assert.ok(novos.every((k) => PARES[k]?.medido === true));
  assert.ok(Object.keys(PARES).every((k) => ROTULO_TIPO[k.split('/')[0]]));
});

test('quesitos: matrícula, transcrição e registro levam as perguntas às Observações da tela', () => {
  const q = 'Há hipoteca ou penhora vigente sobre o imóvel?';
  assert.equal(ROTULO_TIPO[13], 'POR QUESITOS');
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('13', '4', { matricula: '19.097', quesitos: q }))),
    { hdnTags: '19097', 'PorMatriculaComComplemento:txtObservacao': q });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('13', '5', { transcricao: '1234', quesitos: q }))),
    { 'PorTranscricaoComComplemento:txtTranscricao': '1234', 'PorTranscricaoComComplemento:txtObservacao': q });
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('13', '11', { registro: '55', quesitos: q }))),
    { 'PorRegistro:txtRegistro': '55', 'PorRegistro:txtObservacao': q });
  assert.equal(PARES['13/4'].aceitaCnm, true);
});

test('quesitos sem pergunta, curtos demais, longos demais ou com marcação são recusados', () => {
  assert.equal(validarAlvoTipo(alvo('13', '4', { matricula: '19097' })), null);
  assert.equal(validarAlvoTipo(alvo('13', '4', { matricula: '19097', quesitos: 'ônus?' })), null);
  assert.equal(validarAlvoTipo(alvo('13', '4', { matricula: '19097', quesitos: 'a'.repeat(1501) })), null);
  assert.equal(validarAlvoTipo(alvo('13', '4', { matricula: '19097', quesitos: 'Existe <b>ônus</b> no imóvel?' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19097', quesitos: 'Existe ônus no imóvel?' })), null);
  const v = validarAlvoTipo(alvo('13', '4', { matricula: '19097', quesitos: '  Existe ônus?\r\nE ações reais?  ' }));
  assert.equal(v.campos.quesitos, 'Existe ônus?\nE ações reais?');
});

test('negativa de penhor: por nome com CPF e por registro do Livro 3', () => {
  assert.equal(ROTULO_TIPO[14], 'NEGATIVA DE PENHOR');
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('14', '6', { nome: 'Fulano de Tal', documento: '529.982.247-25' }))),
    { 'PorTipoPessoaGarantia:ddlTipoPessoa': '1', 'PorTipoPessoaGarantia:txtNome': 'FULANO DE TAL', 'PorTipoPessoaGarantia:txtCpf': '529.982.247-25' });
  assert.equal(validarAlvoTipo(alvo('14', '6', { nome: 'Empresa', documento: '63112970000107' })), null);
  assert.deepEqual(camposDoPortal(validarAlvoTipo(alvo('14', '11', { registro: '77' }))), { 'PorRegistro:txtRegistro': '77' });
});

test('identidade ignora máscara e muda com o que muda o pedido', () => {
  const a = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'PF', nome: 'Fulano', documento: '529.982.247-25' }));
  const b = validarAlvoTipo(alvo('1', '6', { tipo_pessoa: 'pf', nome: 'FULANO', documento: '52998224725' }));
  assert.equal(identidadeTipo(a), identidadeTipo(b));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, finalidade: '1' }));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, cartorio: 2 }));
  assert.notEqual(identidadeTipo(a), identidadeTipo({ ...a, campos: { ...a.campos, documento: '11144477735' } }));
});

// ---- Task 2: confirmação nos dois modos (telas reais de 01/12/2026, Dourados, redigidas) ----
import { readFileSync } from 'node:fs';
import { lerConfirmacaoTipo, validarConfirmacaoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const fixture = (n) => readFileSync(new URL(`./fixtures/ridigital-certidao-tipo-${n}.html`, import.meta.url), 'utf8');
const v = (tipo, pp, campos, mais = {}) => validarAlvoTipo(alvo(tipo, pp, campos, mais));
const conf = (n, alvoV, opc) => validarConfirmacaoTipo(lerConfirmacaoTipo(fixture(n)), alvoV, opc);

test('tabelado: valor, prazo, saldo e crédito da tela', () => {
  const r = conf('6-4', v('6', '4', { matricula: '19097' }), { cartorioEscolhido: '01º - DOURADOS' });
  assert.deepEqual({ ...r, finalidades: r.finalidades.length },
    { modo: 'tabelado', emolumento: 57.57, prazo: '5 Dia(s) útel(eis)', saldo: 222.4, credito_disponivel: true, finalidades: 5 });
  assert.equal(conf('21-4', v('21', '4', { matricula: '19097' })).emolumento, 87.05);
  assert.equal(conf('5-7', v('5', '7', { registro: '1234' })).modo, 'tabelado');
});

test('orçamento: R$ 0,00, aviso de custas e concluir', () => {
  for (const [n, a] of [['2-4', v('2', '4', { matricula: '19097' })],
    ['1-6', v('1', '6', { tipo_pessoa: 'PF', nome: 'FULANO DE TAL', documento: '52998224725' })],
    ['22-15', v('22', '15', { documento: '52998224725', nome: 'FULANO DE TAL', produto: 'Arroz', safra: '2025/2026' })]]) {
    const r = conf(n, a);
    assert.equal(r.modo, 'orcamento', n);
    assert.equal(r.emolumento, 0, n);
  }
});

test('confirmação que não é do pedido para tudo', () => {
  const onus = v('6', '4', { matricula: '19097' });
  assert.throws(() => conf('6-4', { ...onus, cartorio: 2 }), /cartório divergente/);
  assert.throws(() => conf('6-4', { ...onus, municipio: 'CAMPO GRANDE' }), /cartório divergente/);
  assert.throws(() => conf('6-4', v('21', '4', { matricula: '19097' })), /tipo de certidão divergente/);
  assert.throws(() => conf('6-4', v('6', '4', { matricula: '19098' })), /pedido divergente/);
  assert.throws(() => conf('2-4', v('2', '4', { matricula: '19098' })), /pedido divergente/);
  assert.throws(() => conf('1-6', v('8', '12', { condominio: 'EDIFICIO X' })), /pedido divergente/);
  assert.throws(() => conf('6-4', onus, { cartorioEscolhido: '02º - DOURADOS' }), /cartório divergente/);
});

test('dois itens no carrinho, orçamento sem custas ou sem concluir: para', () => {
  const h = fixture('6-4');
  const ini = h.indexOf('<tr>', h.indexOf('id="Confirmacao_gdvConfirmacao"'));
  const fim = h.indexOf('</tr>', ini) + 5;
  const dois = h.slice(0, fim) + h.slice(ini, fim) + h.slice(fim);
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(dois), v('6', '4', { matricula: '19097' })), /itens/);
  const semCustas = fixture('2-4').replace('id="Confirmacao_pnlInformarCustas"', 'id="x"');
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(semCustas), v('2', '4', { matricula: '19097' })), /custas/);
  const semConcluir = fixture('2-4').replaceAll('Confirmacao:btnConcluirPedido', 'x');
  assert.throws(() => validarConfirmacaoTipo(lerConfirmacaoTipo(semConcluir), v('2', '4', { matricula: '19097' })), /concluir/);
});

// ---- Task 3: preparo (R$ 0) ----
import { prepararCertidaoTipo, rotaPreparoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const pagina = (resposta) => {
  const chamadas = { goto: 0, evaluate: [] };
  return { chamadas, goto: async () => { chamadas.goto += 1; },
    evaluate: async (_fn, arg) => { chamadas.evaluate.push(arg); if (resposta instanceof Error) throw resposta; return resposta; } };
};
const onusDourados = alvo('6', '4', { matricula: '19097' });

test('rota de preparo recusa o alvo inválido sem abrir página', async () => {
  let abriu = 0;
  const r = await rotaPreparoTipo(alvo('6', '4', { matricula: '19097', hdnTags: '1' }), { preparar: async () => { abriu += 1; } });
  assert.deepEqual(r, { estado: 'PEDIDO_INVALIDO' });
  assert.equal(abriu, 0);
});

test('rota de preparo devolve o preço e nunca a tela crua', async () => {
  const r = await rotaPreparoTipo(onusDourados, { preparar: async (v) => ({ estado: 'SUCESSO', modo: 'tabelado', emolumento: 57.57, tela: { html: 'x' }, cns: '062661', tipo: v.tipo }) });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.tipo, '6');
  assert.equal(r.tela, undefined);
});

test('preparo leva à página só o que o catálogo manda e confere a confirmação', async () => {
  const p = pagina({ url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('6-4'), campos: {}, cns: '062661', cartorio: '01º - DOURADOS' });
  const r = await prepararCertidaoTipo(p, onusDourados);
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.emolumento, 57.57);
  assert.equal(r.cns, '062661');
  const arg = p.chamadas.evaluate[0];
  assert.deepEqual(arg.alvo.campos, { hdnTags: '19097' });
  assert.equal(arg.alvo.tela, 'PorMatriculaComComplemento');
  assert.equal(arg.alvo.botao, 'PorMatriculaComComplemento:btnGoNext');
  assert.equal(arg.alvo.rotuloTipo, 'ONUS E ALIENACOES');
  assert.deepEqual(arg.uf, [12, 'Mato Grosso do Sul']);
});

test('cartório sem o tipo e dado recusado pelo portal são respostas, não falhas', async () => {
  assert.deepEqual(await prepararCertidaoTipo(pagina(new Error('TIPO_INDISPONIVEL')), onusDourados), { estado: 'TIPO_INDISPONIVEL' });
  assert.deepEqual(await prepararCertidaoTipo(pagina(new Error('DADOS_RECUSADOS: CPF inválido')), onusDourados),
    { estado: 'DADOS_RECUSADOS', mensagem: 'CPF inválido' });
  await assert.rejects(prepararCertidaoTipo(pagina(new Error('SESSAO_EXPIRADA ou assistente recusado')), onusDourados), /login/);
  await assert.rejects(prepararCertidaoTipo(pagina(new Error('LAYOUT_DESCONHECIDO: x')), onusDourados), /LAYOUT_DESCONHECIDO/);
  // Tela de outro tipo: a confirmação confere e para.
  await assert.rejects(prepararCertidaoTipo(pagina({ url: 'u', html: fixture('21-4'), campos: {}, cns: '062661', cartorio: '01º - DOURADOS' }), onusDourados),
    /tipo de certidão divergente/);
});

// ---- Task 4: pedido tabelado (ato pago), só com dublês ----
import { estadoGuardadoTipo, executarPedidoTipo, protocolarTipo } from '../src/onr/ridigital/certidao-tipos.js';

const CHAVE = '00000000-0000-4000-8000-0000000000a1';
const pedidoOnus = { ...alvo('6', '4', { matricula: '19097' }), chave_idempotencia: CHAVE, emolumento: 57.57 };
const preparoOk = (mais = {}) => ({ estado: 'SUCESSO', modo: 'tabelado', emolumento: 57.57, saldo: 222.4, credito_disponivel: true,
  finalidades: ['1', '2', '3', '4', '5'], cns: '062661',
  tela: { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('6-4'), campos: {}, cartorio: '01º - DOURADOS', emolumento: 57.57 }, ...mais });
const deps = (mais = {}) => {
  const disco = new Map();
  const log = [];
  return { log, disco, permitir: true, teto: 150, dia: '20261201', diaAtual: () => '20261201',
    ler: async (k) => disco.get(k) ?? null,
    reservar: async (k, v) => { log.push('reservar'); if (disco.has(k)) return false; disco.set(k, v); return true; },
    gravar: async (k, v) => { disco.set(k, v); },
    preparar: async () => { log.push('preparar'); return preparoOk(); },
    protocolar: async (_a, _p, _c, registrar) => { log.push('protocolar'); await registrar('P26120100001D'); return { protocolo: 'P26120100001D', saldo_depois: 164.83 }; },
    ...mais };
};

test('pedido tabelado feliz: reserva antes do único clique e protocolo durável', async () => {
  const d = deps();
  const r = await executarPedidoTipo(pedidoOnus, d);
  assert.equal(r.estado, 'PROTOCOLADO');
  assert.equal(r.protocolo, 'P26120100001D');
  assert.equal(r.emolumento_debitado, 57.57);
  assert.deepEqual(d.log, ['preparar', 'reservar', 'protocolar']);
  assert.equal(d.disco.get(CHAVE).protocolo, 'P26120100001D');
});

test('mesma chave: o guardado responde, sem novo preparo nem clique; outro alvo diverge', async () => {
  const d = deps();
  await executarPedidoTipo(pedidoOnus, d);
  d.log.length = 0;
  assert.equal((await executarPedidoTipo(pedidoOnus, d)).estado, 'JA_EXISTE');
  assert.equal((await executarPedidoTipo({ ...pedidoOnus, campos: { matricula: '19098' } }, d)).estado, 'CHAVE_DIVERGENTE');
  assert.deepEqual(d.log, []);
});

test('nada é preparado com alvo inválido ou portão fechado', async () => {
  const d = deps({ permitir: false });
  assert.equal((await executarPedidoTipo({ ...pedidoOnus, chave_idempotencia: 'x' }, deps())).estado, 'PEDIDO_INVALIDO');
  assert.equal((await executarPedidoTipo(pedidoOnus, d)).estado, 'PROTOCOLO_DESLIGADO');
  assert.deepEqual(d.log, []);
});

test('recusas antes da reserva: nada é reservado nem clicado', async (t) => {
  const casos = [
    [{ estado: 'TIPO_INDISPONIVEL' }, 'TIPO_INDISPONIVEL'],
    [{ estado: 'DADOS_RECUSADOS', mensagem: 'x' }, 'DADOS_RECUSADOS'],
    [preparoOk({ modo: 'orcamento', emolumento: 0 }), 'MODO_DIVERGENTE'],
    [preparoOk({ emolumento: 57.58 }), 'COTACAO_DIVERGENTE'],
    [preparoOk({ saldo: 10 }), 'SEM_SALDO'],
    [preparoOk({ credito_disponivel: false }), 'CREDITO_INDISPONIVEL'],
    [new Error('layout'), 'NAO_ENVIADO'],
  ];
  for (const [preparo, estado] of casos) {
    const d = deps({ preparar: async () => { if (preparo instanceof Error) throw preparo; return preparo; } });
    const r = await executarPedidoTipo(pedidoOnus, d);
    assert.equal(r.estado, estado, estado);
    assert.ok(!d.log.includes('reservar') && !d.log.includes('protocolar'), estado);
  }
  assert.equal((await executarPedidoTipo(pedidoOnus, deps({ teto: 50 }))).estado, 'TETO_EXCEDIDO');
  assert.equal((await executarPedidoTipo(pedidoOnus, deps(), { valorMaximo: 57.5 })).estado, 'COTACAO_DIVERGENTE');
});

test('falha depois da reserva fica em dúvida e nunca repete o clique', async () => {
  const d = deps({ protocolar: async () => { d.log.push('protocolar'); throw new Error('timeout'); } });
  assert.equal((await executarPedidoTipo(pedidoOnus, d)).estado, 'AMBIGUO');
  assert.equal((await executarPedidoTipo(pedidoOnus, d)).estado, 'AMBIGUO');
  assert.equal(d.log.filter((x) => x === 'protocolar').length, 1);
  const tomada = deps({ reservar: async () => false });
  assert.equal((await executarPedidoTipo(pedidoOnus, tomada)).estado, 'AMBIGUO');
});

test('protocolar confere a tela entre os dois cliques com a regra DO TIPO', async () => {
  const etapas = [];
  const page = { evaluate: async (_fn, a) => { etapas.push(a.etapa);
    return a.etapa === 'credito' ? { html: fixture('6-4'), protocolo: null, url: 'u', campos: {} } : { html: '<p>Protocolo P26120100001D</p>', protocolo: 'P26120100001D' }; } };
  const salvos = [];
  const r = await protocolarTipo(page, validarAlvoTipo(pedidoOnus), { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {}, cartorio: '01º - DOURADOS', emolumento: 57.57 },
    { chave: CHAVE, registrarProtocolo: async (p) => salvos.push(p), salvarEvidencia: async () => {} });
  assert.equal(r.protocolo, 'P26120100001D');
  assert.deepEqual(etapas, ['credito', 'concluir']);
  assert.deepEqual(salvos, ['P26120100001D']);
  // Total mudou depois de escolher créditos: para antes do "Concluir".
  const etapas2 = [];
  const mudou = { evaluate: async (_fn, a) => { etapas2.push(a.etapa); return { html: fixture('21-4'), protocolo: null }; } };
  await assert.rejects(protocolarTipo(mudou, validarAlvoTipo({ ...pedidoOnus, tipo: '21' }), { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {}, cartorio: '01º - DOURADOS', emolumento: 57.57 },
    { chave: CHAVE, salvarEvidencia: async () => {} }), /total mudou/);
  assert.deepEqual(etapas2, ['credito']);
});

test('estado guardado: só lê', async () => {
  const disco = new Map([[CHAVE, { estado: 'PROTOCOLADO', protocolo: 'P26120100001D', identidade: 'x', alvo: {}, chave_idempotencia: CHAVE }]]);
  const ler = async (k) => disco.get(k) ?? null;
  assert.equal(await estadoGuardadoTipo('x', ler), null);
  assert.deepEqual(await estadoGuardadoTipo('00000000-0000-4000-8000-0000000000b2', ler), { estado: 'AUSENTE', chave_idempotencia: '00000000-0000-4000-8000-0000000000b2' });
  const r = await estadoGuardadoTipo(CHAVE, ler);
  assert.equal(r.protocolo, 'P26120100001D');
  assert.equal(r.identidade, undefined);
});

// ---- Task 5: pedido de orçamento (R$ 0 no portal; o cartório orça depois) ----
import { executarOrcamentoTipo, protocolarOrcamentoTipo, rotaOrcamentoTipo } from '../src/onr/ridigital/certidao-tipos.js';

const pedidoVintenaria = { ...alvo('2', '4', { matricula: '19097' }), chave_idempotencia: CHAVE };
const preparoOrc = (mais = {}) => ({ ...preparoOk({ modo: 'orcamento', emolumento: 0, saldo: null, credito_disponivel: false,
  tela: { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('2-4'), campos: {}, cartorio: '01º - DOURADOS', emolumento: 0 } }), ...mais });

test('orçamento feliz: reserva e um único "Concluir"', async () => {
  const d = deps({ preparar: async () => { d.log.push('preparar'); return preparoOrc(); } });
  const r = await executarOrcamentoTipo(pedidoVintenaria, d);
  assert.equal(r.estado, 'PROTOCOLADO');
  assert.deepEqual(d.log, ['preparar', 'reservar', 'protocolar']);
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, d)).estado, 'JA_EXISTE');
  assert.equal(d.log.filter((x) => x === 'protocolar').length, 1);
});

test('orçamento: tela com valor, portão, finalidade e chave divergente param antes', async () => {
  const comValor = deps({ preparar: async () => preparoOk() });
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, comValor)).estado, 'COTACAO_DIVERGENTE');
  assert.ok(!comValor.log.includes('reservar'));
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, deps({ permitir: false }))).estado, 'PROTOCOLO_DESLIGADO');
  const semFinalidade = deps({ preparar: async () => preparoOrc({ finalidades: ['1'] }) });
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, semFinalidade)).estado, 'NAO_ENVIADO');
  const d = deps({ preparar: async () => preparoOrc() });
  await executarOrcamentoTipo(pedidoVintenaria, d);
  assert.equal((await executarOrcamentoTipo({ ...pedidoVintenaria, campos: { matricula: '1' } }, d)).estado, 'CHAVE_DIVERGENTE');
});

test('orçamento clica só "Concluir"', async () => {
  const etapas = [];
  const page = { evaluate: async (_fn, a) => { etapas.push(a.etapa); return { html: '<p>P26120100002D</p>', protocolo: 'P26120100002D' }; } };
  const r = await protocolarOrcamentoTipo(page, validarAlvoTipo(pedidoVintenaria), { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {} },
    { chave: CHAVE, salvarEvidencia: async () => {} });
  assert.equal(r.protocolo, 'P26120100002D');
  assert.deepEqual(etapas, ['concluir']);
});


// ---- Correções da revisão de 01/12/2026 ----
import { rotaPedidoTipo } from '../src/onr/ridigital/certidao-tipos.js';

test('o preparo guarda a tela crua: sem ela o "Concluir" do orçamento não acha o botão', async () => {
  const p = pagina({ url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('2-4'), campos: {}, cns: null, cartorio: '01º - DOURADOS' });
  const r = await prepararCertidaoTipo(p, alvo('2', '4', { matricula: '19097' }));
  assert.equal(r.tela.html, fixture('2-4'));
});

test('pré-condição do clique falha ANTES da reserva, nunca vira dúvida eterna', async () => {
  const semHtml = deps({ preparar: async () => preparoOrc({ tela: { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {} } }) });
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, semHtml)).estado, 'NAO_ENVIADO');
  const desabilitado = deps({ preparar: async () => preparoOrc({ tela: { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {}, html: fixture('6-4') } }) });
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, desabilitado)).estado, 'NAO_ENVIADO');
  const outraUrl = deps({ preparar: async () => preparoOk({ tela: { url: 'https://x/', campos: {}, cartorio: '01º - DOURADOS', emolumento: 57.57 } }) });
  assert.equal((await executarPedidoTipo(pedidoOnus, outraUrl)).estado, 'NAO_ENVIADO');
  for (const d of [semHtml, desabilitado, outraUrl]) assert.ok(!d.log.includes('reservar'));
  const ok = deps({ preparar: async () => { ok.log.push('preparar'); return preparoOrc({ tela: { url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', campos: {}, html: fixture('2-4') } }); } });
  assert.equal((await executarOrcamentoTipo(pedidoVintenaria, ok)).estado, 'PROTOCOLADO');
});

const rotaBase = (guardados, mais = {}) => {
  const n = { fila: 0, autorizar: 0, pedir: 0 };
  return { n, ler: async (k) => guardados.get(k) ?? null, permitido: () => true,
    autorizar: async () => { n.autorizar += 1; return { ok: true, autorizacao: { valor_maximo: 57.57 } }; },
    fila: async (t) => { n.fila += 1; return t(); }, pedir: async () => { n.pedir += 1; return { estado: 'PROTOCOLADO' }; }, abandonada: () => false, ...mais };
};

test('rota: chave guardada com outro alvo ou outro modo é CHAVE_DIVERGENTE, nunca o protocolo alheio', async () => {
  const v = validarAlvoTipo(pedidoOnus);
  const guardado = { estado: 'PROTOCOLADO', protocolo: 'P26120100001D', identidade: identidadeTipo(v), modo: 'tabelado', chave_idempotencia: CHAVE };
  const g = new Map([[CHAVE, guardado]]);
  const r1 = await rotaPedidoTipo(pedidoOnus, rotaBase(g));
  assert.equal(r1.estado, 'JA_EXISTE');
  assert.equal(r1.protocolo, 'P26120100001D');
  assert.equal(r1.identidade, undefined);
  assert.equal((await rotaPedidoTipo({ ...pedidoOnus, campos: { matricula: '19098' } }, rotaBase(g))).estado, 'CHAVE_DIVERGENTE');
  assert.equal((await rotaPedidoTipo({ ...pedidoOnus, campos: { hdnTags: '1' } }, rotaBase(g))).estado, 'CHAVE_DIVERGENTE');
  assert.equal((await rotaOrcamentoTipo(pedidoOnus, rotaBase(g))).estado, 'CHAVE_DIVERGENTE'); // modo de outra rota
});

test('rota: alvo inválido sem guardado nem entra na fila', async () => {
  const b = rotaBase(new Map());
  assert.equal((await rotaPedidoTipo({ ...pedidoOnus, campos: { hdnTags: '1' } }, b)).estado, 'PEDIDO_INVALIDO');
  assert.equal((await rotaOrcamentoTipo({ ...pedidoVintenaria, campos: {} }, b)).estado, 'PEDIDO_INVALIDO');
  assert.equal(b.n.fila, 0);
});

test('rota do orçamento: portão, autorização fora e DENTRO da fila, e abandono', async () => {
  assert.equal((await rotaOrcamentoTipo(pedidoVintenaria, rotaBase(new Map(), { permitido: () => false }))).estado, 'PROTOCOLO_DESLIGADO');
  const negada = rotaBase(new Map(), { autorizar: async () => ({ ok: false, motivo: 'x' }) });
  assert.equal((await rotaOrcamentoTipo(pedidoVintenaria, negada)).estado, 'NAO_AUTORIZADO');
  assert.equal(negada.n.fila, 0);
  let vez = 0;
  const vence = rotaBase(new Map(), { autorizar: async () => ({ ok: (vez += 1) === 1 }) });
  assert.equal((await rotaOrcamentoTipo(pedidoVintenaria, vence)).estado, 'NAO_AUTORIZADO');
  assert.equal(vence.n.pedir, 0);
  const desistiu = rotaBase(new Map(), { abandonada: () => true });
  assert.equal((await rotaOrcamentoTipo(pedidoVintenaria, desistiu)).estado, 'ABANDONADO');
  assert.equal(desistiu.n.pedir, 0);
  const ok = rotaBase(new Map());
  assert.equal((await rotaOrcamentoTipo(pedidoVintenaria, ok)).estado, 'PROTOCOLADO');
  assert.equal(ok.n.autorizar, 2);
});

test('o pedido guardado diz o modo, e a mesma chave noutra rota diverge', async () => {
  const d = deps();
  await executarPedidoTipo(pedidoOnus, d);
  assert.equal(d.disco.get(CHAVE).modo, 'tabelado');
});

test('CNM de 16 dígitos: só na tela que mostra o CNS, e com o CNS do cartório', async () => {
  const cnm = '1234561234567890';
  assert.equal(validarAlvoTipo(alvo('2', '4', { matricula: cnm })), null);
  assert.equal(validarAlvoTipo(alvo('7', '4', { matricula: cnm, ato: '1' })), null);
  assert.ok(validarAlvoTipo(alvo('6', '4', { matricula: cnm })));
  const p = pagina({ url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('6-4'), campos: {}, cns: '062661', cartorio: '01º - DOURADOS' });
  await assert.rejects(prepararCertidaoTipo(p, alvo('6', '4', { matricula: cnm })), /CNS divergente/);
});

test('número com letra ou barra não vira outro número; data impossível e safra torta recusadas', () => {
  assert.equal(validarAlvoTipo(alvo('7', '4', { matricula: '19097', ato: 'R.3/19.097' })), null);
  assert.equal(validarAlvoTipo(alvo('4', '5', { transcricao: '4.567 L3' })), null);
  assert.equal(validarAlvoTipo(alvo('6', '4', { matricula: '19.097 A' })), null);
  assert.equal(validarAlvoTipo(alvo('5', '7', { registro: '12/34' })), null);
  assert.equal(validarAlvoTipo(alvo('4', '5', { transcricao: '4.567' })).campos.transcricao, '4567');
  assert.equal(validarAlvoTipo(alvo('5', '7', { registro: '1 234' })).campos.registro, '1234');
  assert.equal(validarAlvoTipo(alvo('5', '7', { registro: '1234', data_casamento: '31/02/2020' })), null);
  assert.equal(validarAlvoTipo(alvo('5', '7', { registro: '1234', data_casamento: '2015-05-20' })).campos.data_casamento, '20/05/2015');
  assert.equal(validarAlvoTipo(alvo('22', '15', { documento: '52998224725', nome: 'FULANO', produto: 'Arroz', safra: '2025/2027' })), null);
});

const anexoUsu = (sha = 'a'.repeat(64)) => ({ requerimento: { arquivo: 'anexos-onr/7/0b6f2c1e-4c3a-4f7e-9a2b-1c2d3e4f5a6b.pdf', sha256: sha } });

test('usucapião: só com anexos válidos, e a identidade segue o conteúdo, não o caminho', () => {
  assert.equal(ROTULO_TIPO[16], 'USUCAPIAO');
  const ok = validarAlvoTipo(alvo('16', '13', { anexos: anexoUsu() }));
  assert.ok(ok);
  assert.deepEqual(camposDoPortal(ok), {});
  assert.equal(validarAlvoTipo(alvo('16', '13', {})), null);
  assert.equal(validarAlvoTipo(alvo('16', '13', { anexos: { outro: anexoUsu().requerimento } })), null);
  assert.equal(validarAlvoTipo(alvo('16', '13', { anexos: anexoUsu(), matricula: '1' })), null);
  assert.notEqual(identidadeTipo(ok), identidadeTipo(validarAlvoTipo(alvo('16', '13', { anexos: anexoUsu('b'.repeat(64)) }))));
});

test('preparo da usucapião envia os anexos antes e leva os ids aos campos da tela', async () => {
  const usu = { ...alvo('16', '13', { anexos: anexoUsu() }), uf: 'SC', municipio: 'Florianópolis' };
  const p = pagina({ url: 'https://ridigital.org.br/CertidaoDigital/Formulario.aspx', html: fixture('16-13'), campos: {}, cns: null, cartorio: '01º - FLORIANÓPOLIS' });
  p.cookies = async () => [{ name: 'ASP.NET_SessionId', value: 'abc' }];
  const enviados = [];
  const r = await prepararCertidaoTipo(p, usu, { enviar: async (anexos, op) => { enviados.push({ anexos, op }); return { 'PorFinsDeUsucapiao:idRequerimento': '115440261' }; } });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.modo, 'tabelado');
  assert.equal(r.emolumento, 105.59);
  assert.deepEqual(Object.keys(enviados[0].anexos), ['requerimento']);
  assert.equal(enviados[0].op.cookie, 'ASP.NET_SessionId=abc');
  const arg = p.chamadas.evaluate.at(-1);
  assert.deepEqual(arg.alvo.campos, { 'PorFinsDeUsucapiao:idRequerimento': '115440261' });
  assert.equal(arg.alvo.tela, 'PorFinsDeUsucapiao');
  assert.equal(arg.alvo.rotuloPedidoPor, 'Para Fins de Usucapião');
});
