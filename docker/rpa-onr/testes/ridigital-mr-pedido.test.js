import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import { executarPedidoMR, estadoGuardadoMR, lerConfirmacaoMR, lerListagemMR, lerProtocoloMR, prepararMR, validarAlvoMR, validarConfirmacaoMR }
  from '../src/onr/ridigital/mr-pedido.js';

const fixture = (n) => readFileSync(new URL(`./fixtures/ridigital-mr-${n}.html`, import.meta.url), 'utf8');
const CHAVE = '00000000-0000-4000-8000-0000000000a1';
const alvo = (mais = {}) => ({ uf: 'sc', municipio: 'Florianópolis', cartorio: '1', matricula: '1.000', chave_idempotencia: CHAVE, valor_autorizado: 70.4, ...mais });

test('alvo: só as 15 UFs do mapa, cartório 1 a 99 e matrícula só com dígitos', () => {
  assert.deepEqual(validarAlvoMR(alvo()), { uf: 'SC', municipio: 'Florianópolis', cartorio: 1, matricula: '1000' });
  assert.equal(validarAlvoMR(alvo({ uf: 'AC' })), null);
  assert.equal(validarAlvoMR(alvo({ cartorio: '0' })), null);
  assert.equal(validarAlvoMR(alvo({ matricula: '12A' })), null);
  assert.equal(validarAlvoMR(alvo({ matricula: '0' })), null);
  assert.equal(validarAlvoMR(alvo({ municipio: ' ' })), null);
});

test('confirmação real: matrícula, cartório, cidade, período, valor e saldo', () => {
  assert.deepEqual(lerConfirmacaoMR(fixture('confirmacao')), { matricula: '1000', cartorio: 1, cidade: 'FLORIANÓPOLIS - CAPITAL',
    inicio: '04/12/2026', termino: '03/01/2027', valor: 70.4, saldo: 225.4 });
  assert.throws(() => lerConfirmacaoMR(fixture('form-cidade')), /Concluir/);
});

test('confirmação de outro pedido nunca é aceita', () => {
  const tela = lerConfirmacaoMR(fixture('confirmacao'));
  const v = validarAlvoMR(alvo());
  assert.equal(validarConfirmacaoMR(tela, v).valor, 70.4);
  assert.throws(() => validarConfirmacaoMR(tela, { ...v, matricula: '1001' }), /matrícula/);
  assert.throws(() => validarConfirmacaoMR(tela, { ...v, cartorio: 2 }), /cartório/);
  assert.throws(() => validarConfirmacaoMR(tela, { ...v, municipio: 'Joinville' }), /cidade/);
});

test('protocolo só quando a tela o mostra sem dúvida; a confirmação não tem protocolo', () => {
  assert.equal(lerProtocoloMR('<p>Pedido realizado com sucesso. Protocolo: MR0012345</p>'), 'MR0012345');
  assert.equal(lerProtocoloMR(fixture('confirmacao')), null);
  assert.equal(lerProtocoloMR('<p>Protocolo: aguarde</p>'), null);
});

test('listagem: lê pelas colunas do cabeçalho; vazia não inventa linha', () => {
  const html = `<table><tr><th>Detalhes</th><th>Pedido</th><th>Protocolo</th><th>Matrícula</th><th>Cartório</th><th>Status</th></tr>
    <tr><td><a>ver</a></td><td>03/12/2026</td><td>MR0012345</td><td>1000</td><td>01º - FLORIANÓPOLIS</td><td>Ativo</td></tr></table>`;
  assert.deepEqual(lerListagemMR(html), [{ protocolo: 'MR0012345', matricula: '1000', cartorio: '01º - FLORIANÓPOLIS', status: 'Ativo', pedido: '03/12/2026' }]);
  assert.deepEqual(lerListagemMR(`<table><tr><th>Detalhes</th><th>Pedido</th><th>Protocolo</th><th>Matrícula</th><th>Cartório</th><th>Status</th></tr>
    <tr><td colspan="6">Nenhum Registro Encontrado!</td></tr></table>`), []);
});

function paginaMR({ cidades = [['', ''], ['5', 'FLORIANÓPOLIS - CAPITAL'], ['1039', 'ABELARDO LUZ']], cartorios = [['', ''], ['1861', '01º'], ['1862', '02º']] } = {}) {
  const chamadas = { select: [], click: [], matricula: null };
  let url = 'about:blank';
  const page = {
    chamadas,
    goto: async (u) => { url = u; },
    url: () => url,
    waitForNavigation: async () => null,
    $$eval: async (sel) => (sel === '#dpdCidade option' ? cidades : cartorios),
    select: async (sel, val) => { chamadas.select.push([sel, val]); },
    $eval: async (sel, fn, arg) => { if (sel === '#txtMatricula') chamadas.matricula = arg; },
    click: async (sel) => { chamadas.click.push(sel); },
    content: async () => fixture('confirmacao'),
  };
  return page;
}

test('preparo anda até a confirmação pelo link direto (convenio=0) e nunca clica em Concluir', async () => {
  const p = paginaMR();
  const r = await prepararMR(p, alvo());
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.valor, 70.4);
  assert.equal(p.url(), 'https://ridigital.org.br/MR/frmSolicitacaoMR.aspx?UF=24&convenio=0');
  assert.deepEqual(p.chamadas.select, [['#dpdCidade', '5'], ['#dpdCartorio', '1861']]);
  assert.equal(p.chamadas.matricula, '1000');
  assert.deepEqual(p.chamadas.click, ['#btnGerar']);
  assert.deepEqual(await prepararMR(paginaMR(), alvo({ municipio: 'Lages' })), { estado: 'CIDADE_INDISPONIVEL' });
  assert.deepEqual(await prepararMR(paginaMR(), alvo({ cartorio: 3 })), { estado: 'CARTORIO_INDISPONIVEL' });
  assert.deepEqual(await prepararMR(paginaMR(), alvo({ uf: 'AC' })), { estado: 'PEDIDO_INVALIDO' });
});

function deps(mais = {}) {
  const disco = new Map();
  const log = { preparar: 0, protocolar: 0, reservas: 0 };
  return {
    log, disco,
    ler: async (k) => disco.get(k) ?? null,
    reservar: async (k, v) => { log.reservas += 1; if (disco.has(k)) return false; disco.set(k, v); return true; },
    gravar: async (k, v) => { disco.set(k, v); },
    liberar: async (k, v) => { disco.set(k, v); },
    permitir: true, teto: 300, dia: '2026-12-04', valorMaximo: 70.4,
    preparar: async () => { log.preparar += 1; return { estado: 'SUCESSO', valor: 70.4, saldo: 225.4, inicio: '04/12/2026', termino: '03/01/2027' }; },
    protocolar: async (_a, _c, _k, registrar) => { log.protocolar += 1; await registrar({ protocolo: 'MR0012345' }); return { protocolo: 'MR0012345' }; },
    ...mais,
  };
}

test('pedido feliz: reserva antes do único clique e o protocolo fica guardado; a mesma chave não clica de novo', async () => {
  const d = deps();
  const r = await executarPedidoMR(alvo(), d);
  assert.equal(r.estado, 'PROTOCOLADO');
  assert.equal(r.protocolo, 'MR0012345');
  assert.equal(d.log.protocolar, 1);
  const de = await executarPedidoMR(alvo(), d);
  assert.equal(de.estado, 'JA_EXISTE');
  assert.equal(d.log.protocolar, 1);
  assert.equal((await executarPedidoMR(alvo({ matricula: '2000' }), d)).estado, 'CHAVE_DIVERGENTE');
  assert.equal((await estadoGuardadoMR(CHAVE, d.ler)).protocolo, 'MR0012345');
});

test('portão, valor acima do autorizado, teto e caixa do ONR param antes de reservar', async () => {
  for (const [mais, estado] of [[{ permitir: false }, 'PROTOCOLO_DESLIGADO'], [{ valorMaximo: 50 }, 'COTACAO_DIVERGENTE'],
    [{ teto: 60 }, 'ACIMA_DO_TETO'], [{ preparar: async () => ({ estado: 'SUCESSO', valor: 70.4, saldo: 10 }) }, 'SALDO_INSUFICIENTE'],
    [{ preparar: async () => ({ estado: 'CARTORIO_INDISPONIVEL' }) }, 'NAO_ENVIADO']]) {
    const d = deps(mais);
    assert.equal((await executarPedidoMR(alvo(), d)).estado, estado);
    assert.equal(d.log.reservas, 0);
    assert.equal(d.log.protocolar, 0);
  }
  assert.equal((await executarPedidoMR(alvo({ valor_autorizado: 0 }), deps())).estado, 'PEDIDO_INVALIDO');
  assert.equal((await executarPedidoMR(alvo({ chave_idempotencia: 'x' }), deps())).estado, 'PEDIDO_INVALIDO');
});

test('falha antes do clique solta a reserva; depois do clique, sem protocolo, fica AMBIGUO para sempre', async () => {
  const antes = deps({ protocolar: async () => { throw Object.assign(new Error('tela errada'), { antesDoClique: true }); } });
  assert.equal((await executarPedidoMR(alvo(), antes)).estado, 'NAO_ENVIADO');
  const depois = deps({ protocolar: async () => ({ protocolo: null, avisos: [] }) });
  assert.equal((await executarPedidoMR(alvo(), depois)).estado, 'AMBIGUO');
  assert.equal((await executarPedidoMR(alvo(), depois)).estado, 'AMBIGUO');
  const caiu = deps({ protocolar: async () => { throw new Error('timeout depois do clique'); } });
  assert.equal((await executarPedidoMR(alvo(), caiu)).estado, 'AMBIGUO');
});
