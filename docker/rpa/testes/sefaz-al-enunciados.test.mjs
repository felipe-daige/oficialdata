import test from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir, mkdtemp, rm, utimes, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import { registrarAl } from '../src/sefaz-al/arquivos.mjs';
import { resolverCaptchaAl } from '../src/sefaz-al/captcha.mjs';
import { criarClassificadorAl } from '../src/sefaz-al/classificador.mjs';
import { observarEnunciadoAl, tabularRecusasAl } from '../src/sefaz-al/enunciados.mjs';

const recusa = 'ENUNCIADO_NAO_TRATAVEL';
const arrastar = 'Arraste o cano para ajudar o coelho a chegar ao outro lado';
const nave = 'Por favor, arraste a nave espacial até à estrela';
const desporto = 'Selecione o item relacionado com desporto e jogos';
const rodas = 'Toque nos itens com o mesmo número de rodas que o exemplo';
const outraComparacao = 'Encontre todos os objetos com o mesmo número de rodas que o exemplo';
const veiculos = 'Selecione os veículos com o mesmo número de rodas que o exemplo';
const barco = 'Selecione todas as imagens com um barco';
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

test('AL journal de 09/12, 14h08–14h10, separa as 21 recusas intermediárias dos três encerramentos', () => {
  // A oitava leitura de cada sessão é GIROS_ESGOTADOS. As formas vêm do relato da operação.
  const sequencias = [
    [nave, nave, nave, desporto, desporto, nave, desporto, rodas],
    [desporto, arrastar, arrastar, desporto, desporto, nave, arrastar, rodas],
    [desporto, rodas, rodas, arrastar, rodas, nave, nave, desporto],
  ];
  const sessoes = sequencias.map(textos => ({
    estado: recusa,
    enunciados_recusados: textos.map(texto => ({
      texto, forma: [desporto, rodas].includes(texto) ? 'grade' : 'canvas',
    })),
  }));
  assert.deepEqual(tabularRecusasAl(sessoes).linhas, [
    { texto: desporto, forma: 'grade', leituras: 8, sessoes: 3, finais: 1 },
    { texto: nave, forma: 'arrastar', leituras: 7, sessoes: 3, finais: 0 },
    { texto: rodas, forma: 'grade', leituras: 5, sessoes: 3, finais: 2 },
    { texto: arrastar, forma: 'arrastar', leituras: 4, sessoes: 2, finais: 0 },
  ]);
});

async function gradeLocal(texto, { referencia = null, segundaReferencia = referencia, resposta = [3], frame = {} } = {}) {
  const pedidos = [], aplicadas = [], eventos = [];
  const classificar = criarClassificadorAl({
    chave: 'simulacao-apenas-local', dormir: async () => {},
    fetchImpl: async (url, opcoes) => {
      if (url.endsWith('/createTask')) {
        pedidos.push(JSON.parse(opcoes.body).task);
        return { ok: true, json: async () => ({ taskId: 1 }) };
      }
      assert.ok(url.endsWith('/getTaskResult'));
      if (resposta === null) return { ok: true, json: async () => ({ errorId: 12, errorCode: 'ERROR_CAPTCHA_UNSOLVABLE' }) };
      return { ok: true, json: async () => ({ status: 'ready', cost: '0.006', solution: { click: resposta } }) };
    },
  });
  const resultado = await resolverCaptchaAl({}, { classificar, registrar: async tipo => eventos.push(tipo), driver: {
    estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => frame,
    ENUNCIADOS_TRATAVEIS: [{ re: /laços fechados/i }],
    formaDoDesafio: async () => 'grade', recarregarDesafio: async () => false, enunciadoDe: async () => texto,
    lerRodada: async () => ({ forma: 'grade', linhas: 3, colunas: 3, imagem: 'Z3JhZGU=',
      referencia: pedidos.length ? segundaReferencia : referencia }),
    responderDesafio: async (_page, _frame, _imagem, r) => { aplicadas.push(r);return { estado: 'TOKEN' }; },
  } });
  return { resultado, pedidos, aplicadas, eventos };
}

test('AL desporto em grade dispensa exemplo e rejeita múltiplos itens antes de responder', async () => {
  const ok = await gradeLocal(desporto);
  assert.equal(ok.resultado.estado, 'TOKEN_NATIVO');
  assert.deepEqual(ok.pedidos, [{ type: 'GridTask', rows: 3, columns: 3, body: 'Z3JhZGU=', comment: desporto }]);
  assert.deepEqual(ok.aplicadas, [[3]]);
  const duvida = await gradeLocal(desporto, { resposta: [2, 5] });
  assert.equal(duvida.resultado.estado, 'CLASSIFICACAO_FORA_DO_ENUNCIADO');
  assert.equal(duvida.resultado.custo_usd, 0.006);
  assert.deepEqual(duvida.aplicadas, []);
});

test('AL as três comparações de rodas em grade enviam imgInstructions e exigem exemplo antes da reserva', async () => {
  for (const texto of [rodas, outraComparacao, veiculos]) {
    const referencia = 'ZXhlbXBsbw==';
    const ok = await gradeLocal(texto, { referencia, resposta: [1, 4] });
    assert.equal(ok.resultado.estado, 'TOKEN_NATIVO');
    const [pedido] = ok.pedidos;
    // O texto original segue e ganha a instrução em inglês (21/12/2026).
    assert.ok(pedido.comment.startsWith(texto) && pedido.comment.includes('EXACTLY that same number of wheels'));
    assert.deepEqual(ok.pedidos, [{ type: 'GridTask', rows: 3, columns: 3, body: 'Z3JhZGU=', comment: pedido.comment, imgInstructions: referencia }]);
    assert.deepEqual(ok.aplicadas, [[1, 4]]);
    for (const ausente of [null, '  ']) {
      const sem = await gradeLocal(texto, { referencia: ausente });
      assert.equal(sem.resultado.estado, recusa);
      assert.equal(sem.resultado.custo_usd, 0);
      assert.deepEqual([sem.pedidos, sem.aplicadas, sem.eventos], [[], [], []]);
    }
  }
});

test('AL reproduz a recusa da tarefa de veículos com exemplo sem duplicar a classificação', async () => {
  const referencia = Buffer.alloc(19_188).toString('base64');
  const r = await gradeLocal(veiculos, { referencia, resposta: null });
  assert.equal(r.pedidos.length, 1);
  assert.equal(r.pedidos[0].imgInstructions, referencia);
  assert.equal(r.resultado.estado, 'CLASSIFICACAO_SEM_SOLUCAO');
  assert.equal(r.resultado.tarefas, 1);
  assert.deepEqual(r.aplicadas, []);
});

test('AL grade de veículos sem exemplo utilizável recarrega sem reservar e reavalia a nova grade', async () => {
  const exemplo = 'ZXhlbXBsbw==';
  for (const ausente of [null, '   ', 'base64!invalido', Buffer.alloc(100_001).toString('base64')]) {
    const ordem = [];
    let giros = 0;
    const r = await resolverCaptchaAl({}, {
      limite: 1,
      driver: {
        estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
        formaDoDesafio: async () => 'grade', enunciadoDe: async () => veiculos,
        recarregarDesafio: async () => { ordem.push('recarga');giros++;return true; },
        lerRodada: async () => ({ forma: 'grade', imagem: giros ? 'bm92YQ==' : 'YW50aWdh', referencia: giros ? exemplo : ausente }),
        responderDesafio: async () => ({ estado: 'TOKEN' }),
      },
      registrar: async (tipo, reserva) => {
        if (tipo === 'RESERVA_CLASSIFICACAO') ordem.push(['reserva', reserva.numero, reserva.imagem, reserva.referencia]);
      },
      classificar: async p => {
        ordem.push([p.tipo, p.imagem, p.referencia]);
        return { resposta: [1], custo_usd: '0.006' };
      },
    });
    assert.equal(giros, 1);
    assert.deepEqual(ordem, ['recarga', ['reserva', 1, 'bm92YQ==', exemplo], ['GridTask', 'bm92YQ==', exemplo]]);
    assert.deepEqual([r.estado, r.tarefas, r.custo_usd], ['TOKEN_NATIVO', 1, 0.006]);
  }
});

test('AL grades sem exemplo e canvas recusados compartilham oito recargas sem tarefa paga', async () => {
  let giros = 0;
  const r = await avaliar({
    formaDoDesafio: async () => giros % 2 ? 'canvas' : 'grade',
    enunciadoDe: async () => giros % 2 ? nave : veiculos,
    lerRodada: async () => ({ forma: 'grade', imagem: 'Z3JhZGU=', referencia: null }),
    recarregarDesafio: async () => { giros++;return true; },
  });
  assert.equal(giros, 8);
  assert.deepEqual([r.estado, r.tarefas, r.custo_usd], [recusa, 0, 0]);
  assert.deepEqual(r.enunciados_recusados, Array.from({ length: 9 }, (_, i) => i % 2
    ? { forma: 'canvas', texto: nave } : { forma: 'grade', texto: veiculos }));
});

test('AL compara o limite de imgInstructions em bytes e desiste sem pagar quando a recarga falha', async () => {
  const referencia = Buffer.alloc(100_000).toString('base64');
  const ok = await gradeLocal(veiculos, { referencia });
  assert.equal(ok.pedidos[0].imgInstructions, referencia);
  assert.equal(ok.resultado.tarefas, 1);
  for (const recarregarDesafio of [undefined, async () => false, async () => { throw Error('falha local'); }]) {
    const r = await avaliar({
      formaDoDesafio: async () => 'grade', enunciadoDe: async () => veiculos,
      lerRodada: async () => ({ forma: 'grade', referencia: Buffer.alloc(100_001).toString('base64') }),
      recarregarDesafio,
    });
    assert.deepEqual([r.estado, r.tarefas, r.custo_usd], [recusa, 0, 0]);
    assert.deepEqual(r.enunciados_recusados, [{ forma: 'grade', texto: veiculos }]);
  }
});

test('AL rejeita a seleção inteira se algum item da grade for inválido ou repetido', async () => {
  for (const resposta of [[], [0], [1, 10], [3, '3'], [1, { x: 2, y: 3 }]]) {
    const r = await gradeLocal(rodas, { referencia: 'ZXhlbXBsbw==', resposta });
    assert.equal(r.resultado.estado, 'CLASSIFICACAO_FORA_DO_ENUNCIADO');
    assert.equal(r.resultado.tarefas, 1);
    assert.equal(r.resultado.custo_usd, 0.006);
    assert.deepEqual(r.aplicadas, []);
  }
});

test('AL não usa a resposta se o exemplo de rodas mudou durante a classificação', async () => {
  for (const texto of [rodas, veiculos]) {
    const r = await gradeLocal(texto, { referencia: 'ZXhlbXBsbw==', segundaReferencia: 'b3V0cm8=' });
    assert.equal(r.resultado.estado, 'IMAGEM_MUDOU_SEM_RESPOSTA');
    assert.equal(r.pedidos.length, 1);
    assert.deepEqual(r.aplicadas, []);
  }
});

test('AL percebe pelo DOM que só o exemplo de rodas mudou, mesmo com a mesma URL', async () => {
  // A imagem de referência pode mostrar recortes diferentes da mesma tira.
  for (const mudou of [true, false]) {
    let leituras = 0;
    const item = { querySelector: () => null, backgroundImage: 'url(https://imgs.hcaptcha.com/item)' };
    const frame = {
      evaluate: async (fn, ...args) => runInNewContext('(' + fn + ')(...args)', {
        args, getComputedStyle: el => el,
        document: {
          querySelectorAll: () => Array(9).fill(item),
          querySelector: () => ({ ...item, backgroundPosition: ++leituras === 2 && mudou ? '0 -90px' : '0 0' }),
        },
      }),
    };
    const r = await gradeLocal(rodas, { referencia: 'ZXhlbXBsbw==', frame });
    assert.equal(r.resultado.estado, mudou ? 'IMAGEM_MUDOU_SEM_RESPOSTA' : 'TOKEN_NATIVO');
    assert.deepEqual(r.aplicadas, mudou ? [] : [[3]]);
    assert.equal(leituras, 2);
  }
});

test('AL os quatro textos do journal não liberam canvas por semelhança e os dois arrastes nunca pagam', async () => {
  for (const texto of [desporto, rodas, nave, arrastar]) {
    const r = await avaliar({ enunciadoDe: async () => texto, ENUNCIADOS_TRATAVEIS: [{ re: /.+/ }] });
    assert.equal(r.estado, recusa);
    assert.deepEqual([r.tarefas, r.custo_usd], [0, 0]);
    if ([nave, arrastar].includes(texto)) {
      const grade = await gradeLocal(texto);
      assert.equal(grade.resultado.estado, recusa);
      assert.equal(grade.resultado.tarefas, 0);
      assert.equal(tabularRecusasAl([grade.resultado]).linhas[0].forma, 'arrastar');
      assert.deepEqual([grade.pedidos, grade.aplicadas, grade.eventos], [[], [], []]);
    }
  }
});

test('AL classifica grade genérica de barco sem exigir exemplo nem limitar a um item', async () => {
  const r = await gradeLocal(barco, { resposta: [2, 8] });
  assert.deepEqual(r.pedidos, [{ type: 'GridTask', rows: 3, columns: 3, body: 'Z3JhZGU=', comment: barco }]);
  assert.equal(r.resultado.tarefas, 1);
  assert.equal(r.resultado.estado, 'TOKEN_NATIVO');
  assert.deepEqual(r.aplicadas, [[2, 8]]);
});

test('AL recusa canvas desconhecido sem custo mesmo se o texto servir para grade', async () => {
  for (const texto of [barco, 'Instrução desconhecida', 'Toque nas motos', area, desporto + ' ou animais', rodas + ' e cor diferente']) {
    const r = await avaliar({ enunciadoDe: async () => texto });
    assert.equal(r.estado, recusa);
    assert.deepEqual([r.tarefas, r.custo_usd], [0, 0]);
    assert.deepEqual(r.enunciados_recusados, [{ forma: 'canvas', texto }]);
  }
});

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
  // Os arquivos de 09 e 10/12 não têm os textos. A cópia separada do journal não muda esses arquivos.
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
