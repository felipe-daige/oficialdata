import test from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir, mkdtemp, rm, utimes, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { registrarAl } from '../src/sefaz-al/arquivos.mjs';
import { resolverCaptchaAl } from '../src/sefaz-al/captcha.mjs';
import { observarEnunciadoAl, tabularRecusasAl } from '../src/sefaz-al/enunciados.mjs';

const recusa = 'ENUNCIADO_NAO_TRATAVEL';
const arrastar = 'Arraste o cano para ajudar o coelho a chegar ao outro lado';
const area = 'Selecione a área em destaque';
const naoPagar = () => assert.fail('sem reserva, classificação paga ou clique');
async function avaliar(driver) {
  return resolverCaptchaAl({}, { classificar: naoPagar, registrar: naoPagar, driver: {
    estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => false,
    ENUNCIADOS_TRATAVEIS: [{ re: /laços fechados/i }],
    lerRodada: naoPagar, responderDesafio: naoPagar, ...driver,
  } });
}

test('AL preserva a sequência recusada sem confundir leituras, sessões e desistências', async () => {
  let giro = 0;
  const a = await avaliar({
    enunciadoDe: async () => giro < 8 ? arrastar : area,
    recarregarDesafio: async () => { giro++;return true; },
  });
  const b = await avaliar({ enunciadoDe: async () => arrastar });
  assert.equal(giro, 8);
  for (const r of [a, b]) {
    assert.equal(r.estado, recusa);
    assert.deepEqual([r.tarefas, r.custo_usd, r.custo_parcial_usd], [0, 0, 0]);
  }
  assert.deepEqual(tabularRecusasAl([a, b]), {
    sessoes_recusadas: 2, sessoes_sem_registro: 0, leituras_sem_texto: 0,
    linhas: [
      { texto: arrastar, forma: 'arrastar', leituras: 9, sessoes: 2, finais: 1 },
      { texto: area, forma: 'área', leituras: 1, sessoes: 1, finais: 1 },
    ],
  });
});

test('AL não presume área a partir de canvas nem deduz um enunciado dos 17 resumos antigos', () => {
  // Mesma estrutura dos seis pedidos com recusa de 09 e 10/12. Os textos não foram preservados.
  const antigos = [[1, 3], ...Array(5).fill([1, 2, 3])].flat().map(sessao => ({
    sessao, estado: recusa, tarefas: 0, custo_usd: 0, custo_parcial_usd: 0,
  }));
  assert.deepEqual(tabularRecusasAl(antigos), {
    sessoes_recusadas: 17, sessoes_sem_registro: 17, leituras_sem_texto: 0, linhas: [],
  });
  const linhas = tabularRecusasAl([{ estado: recusa, enunciados_recusados: [
    { texto: 'Instrução desconhecida', forma: 'canvas' },
    { texto: 'Instrução desconhecida', forma: 'grade' },
  ] }]).linhas;
  assert.deepEqual(linhas.map(l => l.forma), ['canvas indeterminado', 'grade']);
});

test('AL não paga canvas imprevisto após troca de forma ou falha na releitura', async () => {
  for (const inicial of ['grade', null, 'canvas']) {
    let leituras = 0;
    const r = await avaliar({
      formaDoDesafio: async () => inicial, recarregarDesafio: async () => true,
      enunciadoDe: async () => leituras ? area : 'Clique nos laços fechados',
      lerRodada: async () => {
        if (++leituras === 1 && inicial === 'canvas') throw Error('sem imagem');
        return { forma: 'canvas', imagem: 'imagem' };
      },
    });
    assert.equal(r.estado, recusa);
    assert.equal(r.tarefas, 0);
    assert.deepEqual(r.enunciados_recusados, [{ forma: 'canvas', texto: area }]);
  }
});

test('AL recusa instrução vazia, regra ausente e arraste com palavras já conhecidas', async () => {
  for (const d of [
    { enunciadoDe: async () => { throw Error('detalhes do navegador'); } },
    { enunciadoDe: async () => 'Clique nos laços fechados', ENUNCIADOS_TRATAVEIS: undefined },
    { enunciadoDe: async () => 'Arraste os laços fechados' },
    { enunciadoDe: async () => ' ', formaDoDesafio: async () => 'grade', lerRodada: async () => ({ forma: 'grade' }) },
  ]) {
    const r = await avaliar(d);
    assert.equal(r.estado, recusa);
    assert.equal(r.custo_usd, 0);
    assert.equal(r.tarefas, 0);
    assert.doesNotMatch(JSON.stringify(r), /detalhes do navegador/);
  }
});

test('AL oculta dados sensíveis na coleta e na tabela e separa texto ausente de sessão antiga', async () => {
  const suspeitos = ['  ', 'Cookie privado', 'https://teste.invalid', 'Clique 000.000.000-00',
    'Clique AB.CDE.FGH/IJKL-00', 'Clique ABCDEFGHIJKL00', 'Clique ' + 'x'.repeat(350)];
  for (const texto of suspeitos) {
    const r = await avaliar({ enunciadoDe: async () => texto });
    assert.deepEqual(r.enunciados_recusados, [{ forma: 'canvas', texto: null }]);
    assert.equal(r.tarefas, 0);
  }
  const tabela = tabularRecusasAl([{ estado: recusa, enunciados_recusados: suspeitos.map(texto => ({ forma: 'canvas', texto })) }]);
  assert.equal(tabela.sessoes_sem_registro, 0);
  assert.equal(tabela.leituras_sem_texto, suspeitos.length);
  assert.equal(tabela.linhas[0].texto, null);
  assert.deepEqual(observarEnunciadoAl('canvas', '  Instrução\n  curta  '), { forma: 'canvas', texto: 'Instrução curta' });
  assert.equal(observarEnunciadoAl('canvas', 'Arraste itens 1 e 2').texto, 'Arraste itens 1 e 2');
});

test('AL conserva o custo da rodada anterior e não cria tarefa para a instrução recusada', async () => {
  let tarefas = 0, rodada = 0;
  const eventos = [];
  const driver = {
    ENUNCIADOS_TRATAVEIS: [{ re: /^Instrução conhecida$/ }],
    estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => false,
    lerRodada: async () => ({ forma: 'canvas', imagem: 'simulada' }),
    enunciadoDe: async () => rodada === 0 ? 'Instrução conhecida' : arrastar,
    responderDesafio: async () => { rodada++;return { estado: 'OUTRA_RODADA' }; },
  };
  const r = await resolverCaptchaAl({}, {
    driver, registrar: async tipo => eventos.push(tipo),
    classificar: async () => { tarefas++;return { resposta: [{}], custo_usd: '0.006' }; },
  });
  assert.equal(r.estado, recusa);
  assert.equal(tarefas, 1);
  assert.equal(eventos.filter(t => t === 'RESERVA_CLASSIFICACAO').length, 1);
  assert.equal(r.tarefas, 1);
  assert.equal(r.custo_usd, 0.006);
  assert.equal(r.custo_parcial_usd, 0.006);
  assert.deepEqual(r.enunciados_recusados, [{ forma: 'canvas', texto: arrastar }]);
});

test('AL relatório local só lê resumos cifrados no período de São Paulo e falha sem divulgar dados', async t => {
  const base = await mkdtemp(join(tmpdir(), 'al-resumos-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const token = 'chave-local-ficticia';
  const dir = join(base, 'a'.repeat(64));
  await mkdir(dir);
  const salvar = registrarAl(dir, token);
  await salvar('CLASSIFICACAO_SESSAO', { estado: recusa, enunciados_recusados: [{ forma: 'canvas', texto: area }] });
  await salvar('CLASSIFICACAO_SESSAO', { estado: recusa });
  await salvar('CLASSIFICACAO_SESSAO', { estado: 'TOKEN_NATIVO', enunciados_recusados: [{ forma: 'canvas', texto: arrastar }] });
  await writeFile(join(dir, '4-RESERVA_CLASSIFICACAO.enc'), 'inacessível ao relatório');
  await writeFile(join(dir, '5-CLASSIFICACAO_SESSAO.enc'), 'corrompido');
  const ajustar = async (i, data) => {
    const d = new Date(data);
    await utimes(i ? join(dir, i + '-CLASSIFICACAO_SESSAO.enc') : dir, d, d);
  };
  await ajustar(1, '2026-12-09T03:00:00Z');
  await ajustar(2, '2026-12-10T02:59:59Z');
  await ajustar(3, '2026-12-09T14:00:00Z');
  await ajustar(5, '2026-12-10T03:00:00Z');
  await ajustar(0, '2026-12-10T03:00:00Z');
  const cli = fileURLToPath(new URL('../ferramentas/sefaz-al-enunciados.mjs', import.meta.url));
  const executar = (...args) => spawnSync(process.execPath, [cli, ...args], {
    env: { RPA_SEFAZ_AL_ATOS_DIR: base, RPA_TOKEN: token }, encoding: 'utf8',
  });
  const ok = executar('2026-12-09', '2026-12-09');
  assert.ifError(ok.error);
  assert.equal(ok.status, 0);
  assert.deepEqual(JSON.parse(ok.stdout), {
    desde: '2026-12-09', ate: '2026-12-09', resumos: 3, sessoes_recusadas: 2, sessoes_sem_registro: 1,
    leituras_sem_texto: 0, linhas: [{ texto: area, forma: 'área', leituras: 1, sessoes: 1, finais: 1 }],
  });
  for (const erro of [executar('2026-12-10'), executar('2026-02-30'), executar('2026-12-10', '2026-12-09')]) {
    assert.ifError(erro.error);
    assert.equal(erro.status, 1);
    assert.equal(erro.stdout, '');
    assert.equal(erro.stderr.trim(), 'RESUMOS_AL_NAO_CONFERIDOS');
  }
});
