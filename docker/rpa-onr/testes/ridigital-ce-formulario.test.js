import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import { cePermitido, cidadeCE, escolherCartoriosCE, lerCartoriosCE, lerCidadesCE, prepararCE, saldoCE, totalNaTelaCE } from '../src/onr/ridigital/ce-formulario.js';

const fixture = (n) => readFileSync(new URL(`./fixtures/${n}`, import.meta.url), 'utf8');
const SP2 = fixture('ridigital-ce-sp-passo2.html');
const SP3 = fixture('ridigital-ce-sp-passo3.html');
const SP4 = fixture('ridigital-ce-sp-passo4.html');
const MS3 = fixture('ridigital-ce-ms-passo3.html');
const MS4 = fixture('ridigital-ce-ms-passo4.html');

test('cidades: capital com sufixo, acento e nome parecido não se confundem', () => {
  const l = lerCidadesCE(SP2);
  assert.ok(l.length > 200, String(l.length));
  assert.equal(cidadeCE(l, 'São Paulo').nome, 'SÃO PAULO - CAPITAL');
  assert.equal(cidadeCE(l, 'sao paulo - capital').id, cidadeCE(l, 'SÃO PAULO').id);
  assert.equal(cidadeCE(l, 'AGUAÍ').nome, 'AGUAÍ');
  assert.throws(() => cidadeCE(l, 'PAULO'), /LAYOUT_DESCONHECIDO|cidade/);
  assert.throws(() => cidadeCE(l, 'Cidade Que Não Existe'), /cidade/);
  assert.throws(() => lerCidadesCE('<p>x</p>'), /LAYOUT_DESCONHECIDO/);
});

test('cartórios de São Paulo e de Campo Grande, com valor e ISS medidos', () => {
  const sp = lerCartoriosCE(SP3);
  assert.equal(sp.length, 18);
  assert.deepEqual([sp[0].cidade, sp[0].numero, sp[0].valor, sp[0].iss, sp[0].total], ['SÃO PAULO', 1, 7.53, 0.09, 7.62]);
  assert.equal(sp[17].numero, 18);
  const ms = lerCartoriosCE(MS3);
  assert.equal(ms.length, 3);
  assert.deepEqual([ms[2].cidade, ms[2].numero, ms[2].total], ['CAMPO GRANDE', 3, 17.47]);
});

test('tela sem grade é layout desconhecido', () => {
  assert.throws(() => lerCartoriosCE('<p>outra</p>'), /LAYOUT_DESCONHECIDO/);
});

test('linha sem ISS legível ou sem valor não vira cartório grátis', () => {
  assert.throws(() => lerCartoriosCE(MS3.replace('data-iss="0.5700"', 'data-iss=""')), /LAYOUT_DESCONHECIDO/);
  assert.throws(() => lerCartoriosCE(MS3.replace('R$ 16,90', 'sob consulta')), /LAYOUT_DESCONHECIDO/);
});

test('total em centavos, sem erro de ponto flutuante', () => {
  const sp = lerCartoriosCE(SP3);
  assert.equal(escolherCartoriosCE(sp, 'São Paulo', ['1']).total, 7.62);
  assert.equal(escolherCartoriosCE(sp, 'São Paulo', ['1', '2']).total, 15.24);
  assert.equal(escolherCartoriosCE(sp, 'São Paulo', [...Array(18).keys()].map((i) => String(i + 1))).total, 137.16);
  assert.equal(escolherCartoriosCE(lerCartoriosCE(MS3), 'campo grande', ['03']).total, 17.47);
});

test('pedido com cartório ausente, repetido, vazio ou ordinal duplicado na lista é recusado inteiro', () => {
  const ms = lerCartoriosCE(MS3);
  assert.throws(() => escolherCartoriosCE(ms, 'Campo Grande', ['1', '9']), /cartório/);
  assert.throws(() => escolherCartoriosCE(ms, 'Campo Grande', ['1', '01']), /repetido/);
  assert.throws(() => escolherCartoriosCE(ms, 'Campo Grande', []), /cartório/);
  assert.throws(() => escolherCartoriosCE(ms, 'Dourados', ['1']), /cartório/);
  assert.throws(() => escolherCartoriosCE([...ms, ms[0]], 'Campo Grande', ['1']), /duplicado/);
});

test('total que a tela do CPF mostra e saldo da conta', () => {
  assert.equal(totalNaTelaCE(SP4), 15.24);
  assert.equal(totalNaTelaCE(MS4), 17.47);
  assert.equal(saldoCE(SP3), 100);
  assert.equal(saldoCE('<p>sem crédito</p>'), null);
  assert.throws(() => totalNaTelaCE('<p>x</p>'), /LAYOUT_DESCONHECIDO/);
});

/** Página de mentira: o conteúdo avança a cada clique em Prosseguir. */
const cena = (telas) => {
  const passos = []; let i = 0; let travada = false;
  const page = { url: () => 'https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=MS',
    goto: async () => { assert.equal(travada, true, 'navegou sem a trava de rede'); }, content: async () => telas[i] };
  return { page, passos, deps: {
    travar: async () => { travada = true; return () => []; },
    passo: async (_p, p) => { passos.push(p); if (p.acao === 'clicar') i += 1; } } };
};

test('prepara com a trava ligada, marca só o pedido e não toca no CPF', async () => {
  const c = cena([SP2, SP3, SP4]);
  const r = await prepararCE(c.page, { uf: 'SP', municipio: 'São Paulo', cartorios: ['1', '2'] }, c.deps);
  assert.deepEqual([r.estado, r.total, r.cartorios.length, r.saldo], ['SUCESSO', 15.24, 2, 100]);
  const marcados = c.passos.filter((p) => /gridCartorios/.test(p.seletor)).map((p) => p.seletor);
  assert.deepEqual(marcados, ['#gridCartorios__ctl2_chkCartorio', '#gridCartorios__ctl3_chkCartorio']);
  assert.ok(c.passos.every((p) => !/CPF|Finalizar/i.test(JSON.stringify(p))));
});

test('total da tela diferente da soma para antes de devolver cotação', async () => {
  const c = cena([SP2, SP3, MS4]);
  await assert.rejects(prepararCE(c.page, { uf: 'SP', municipio: 'São Paulo', cartorios: ['1', '2'] }, c.deps), /LAYOUT_DESCONHECIDO/);
});

test('cidade da grade diferente da pedida é recusada', async () => {
  const c = cena([SP2, MS3, MS4]);
  await assert.rejects(prepararCE(c.page, { uf: 'SP', municipio: 'São Paulo', cartorios: ['1'] }, c.deps), /cartório/);
});

test('requisição paga abortada durante a cotação vira falha, nunca sucesso calado', async () => {
  const c = cena([SP2, SP3, SP4]);
  c.deps.travar = async () => () => ['https://ridigital.org.br/CE/WS_CadastraPesquisaCartorio.aspx'];
  c.page.goto = async () => {};
  await assert.rejects(prepararCE(c.page, { uf: 'SP', municipio: 'São Paulo', cartorios: ['1', '2'] }, c.deps), /ato pago/);
});

test('identidade é o ordinal escrito, não a posição: grade com buraco (01, 02, 04)', () => {
  const comBuraco = MS3.replace('03º Cartório', '04º Cartório');
  const l = lerCartoriosCE(comBuraco);
  assert.throws(() => escolherCartoriosCE(l, 'Campo Grande', ['3']), /cartório 3 ausente/);
  assert.equal(escolherCartoriosCE(l, 'Campo Grande', ['4']).escolhidos[0].id, l[2].id);
});

test('portão do ato pago nasce desligado', () => {
  const antes = process.env.RPA_ONR_CE_PERMITIR;
  try {
    delete process.env.RPA_ONR_CE_PERMITIR; assert.equal(cePermitido(), false);
    process.env.RPA_ONR_CE_PERMITIR = 'qualquer'; assert.equal(cePermitido(), false);
    process.env.RPA_ONR_CE_PERMITIR = 'TRUE'; assert.equal(cePermitido(), true);
  } finally { if (antes === undefined) delete process.env.RPA_ONR_CE_PERMITIR; else process.env.RPA_ONR_CE_PERMITIR = antes; }
});
