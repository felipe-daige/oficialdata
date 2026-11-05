import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { criarServicoSessoes, travarAba } from '../infra/sessoes.mjs';
import { criarReservaLegada } from '../infra/reserva-legada.mjs';

async function ambiente(t, extra = {}) {
  const raiz = await mkdtemp(join(tmpdir(), 'sessoes-'));
  t.after(() => rm(raiz, { recursive: true, force: true }));
  const perfil = join(raiz, 'perfis/piloto'); await mkdir(perfil, { recursive: true });
  await writeFile(join(perfil, 'DevToolsActivePort'), '12345\n/devtools/browser/piloto');
  const m = { versao: 1, id: 'piloto', no: 'teste', identidade: 'teste', modo: 'persistente',
    sessao: 'sem_login', perfil, raiz_perfis: join(raiz, 'perfis'), executavel: '/bin/true', display: ':98',
    cdp: 'loopback', limite_tarefas: 2, reinicio_automatico: false, sandbox: 'container', ...extra };
  const catalogo = join(raiz, 'catalogo.json');
  await writeFile(catalogo, JSON.stringify({ no: 'teste', estado: join(raiz, 'estado'), instancias: [m] }));
  let leases = 0, conexoes = 0, disconnects = 0, soltas = 0;
  const registros = [], page = { url: () => 'about:blank', content: async () => 'ok',
    soltar: async () => { soltas++; }, close: async () => {} };
  const opts = { catalogo, consumidor: 'teste', tetoMs: 30,
    comandar: async ([,, acao]) => { leases += acao === 'adquirir' ? 1 : -1; return { lease: 'um' }; },
    conectar: async () => { conexoes++; return { isConnected: () => true,
      ownedPage: async path => { registros.push(path); return page; },
      disconnect: async () => { disconnects++; } }; } };
  return { opts, page, registros, raiz, stats: () => ({ leases, conexoes, disconnects, soltas }) };
}
test('reutiliza conexão/aba, revoga handle e libera lease sem fechar Chrome', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts); let salva;
  await s.comLease('piloto', async p => { salva = p; assert.equal(await p.content(), 'ok'); assert.equal(p.close, undefined); });
  await assert.rejects(salva.content(), /LEASE_INATIVA/);
  await s.comLease('piloto', p => p.content());
  assert.equal(a.registros[0], a.registros[1]);
  assert.deepEqual(a.stats(), { leases: 0, conexoes: 1, disconnects: 0, soltas: 2 });
  await s.encerrar();
});
test('reserva legada compartilha exclusão com comLease e libera após erro', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  await mkdir(join(a.raiz, 'estado/piloto'), { recursive: true });
  const reservar = await criarReservaLegada({ ...a.opts, instancia: 'piloto', perfil: join(a.raiz, 'perfis/piloto') });
  await reservar(async () => {
    await assert.rejects(s.comLease('piloto', () => assert.fail()), /ABA_EM_USO/);
    assert.equal(a.stats().leases, 1);
  });
  await assert.rejects(reservar(() => { throw Error('consulta'); }), /consulta/);
  assert.equal(a.stats().leases, 0);
  assert.equal(await s.comLease('piloto', p => p.content()), 'ok');
  await s.encerrar();
});
test('reserva legada recusa outro perfil e pausa antes de executar consumidor', async t => {
  const a = await ambiente(t);
  await assert.rejects(criarReservaLegada({ ...a.opts, instancia: 'piloto', perfil: '/outro' }), /NAO_ADOTADO/);
  const reservar = await criarReservaLegada({ ...a.opts, instancia: 'piloto', perfil: join(a.raiz, 'perfis/piloto'),
    comandar: async () => { throw Error('INTERVENCAO_HUMANA'); } });
  await assert.rejects(reservar(() => assert.fail('não navegar')), /INTERVENCAO_HUMANA/);
});
test('exclusão entre serviços e proteção contra encerramento em tarefa', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts), outro = await criarServicoSessoes(a.opts);
  await s.comLease('piloto', async () => {
    await assert.rejects(s.comLease('piloto', () => {}), /ABA_EM_USO/);
    await assert.rejects(outro.comLease('piloto', () => {}), /ABA_EM_USO/);
    await assert.rejects(s.encerrar(), /TAREFAS_EM_ANDAMENTO/);
  });
  assert.equal(a.stats().leases, 0); await s.encerrar(); await outro.encerrar();
});
test('falha do callback libera lock e preserva sessão para próxima tarefa', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  await assert.rejects(s.comLease('piloto', () => { throw Error('negocio'); }), /negocio/);
  assert.equal(await s.comLease('piloto', p => p.content()), 'ok');
  assert.equal(a.stats().leases, 0); await s.encerrar();
});
test('timeout invalida conexão, libera lease e recupera na próxima chamada', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  a.page.content = () => new Promise(() => {});
  await assert.rejects(s.comLease('piloto', p => p.content()), /CDP_TIMEOUT/);
  assert.equal(a.stats().leases, 0); assert.equal(a.stats().disconnects, 1);
  a.page.content = async () => 'recuperada';
  assert.equal(await s.comLease('piloto', p => p.content()), 'recuperada'); await s.encerrar();
});
test('erro de navegação concluído conserva conexão consentida e permite próxima rodada', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido', adocao_abas: true });
  const acoes = []; let fechadas = 0;
  a.opts.travar = async () => async () => {};
  a.opts.comandar = async ([,, acao]) => { acoes.push(acao); return { lease: 'um' }; };
  a.page.close = async () => { fechadas++; };
  a.page.goto = async () => { throw Object.assign(Error('origem indisponível'), { code: 'CDP_NAVEGACAO' }); };
  const s = await criarServicoSessoes(a.opts);
  await assert.rejects(s.comLease('piloto', p => p.goto('https://origem.test')), e => e.code === 'CDP_NAVEGACAO');
  assert.equal(await s.comLease('piloto', p => p.content()), 'ok');
  assert.deepEqual(acoes, ['adquirir', 'liberar', 'adquirir', 'liberar']);
  assert.equal(a.stats().conexoes, 1); assert.equal(a.stats().disconnects, 0);
  assert.equal(fechadas, 0);
  await s.encerrar();
});
test('drena operação não aguardada antes de liberar proteção', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  a.page.content = async () => { await new Promise(r => setTimeout(r, 10)); assert.equal(a.stats().leases, 1); };
  await s.comLease('piloto', p => { p.content(); });
  assert.equal(a.stats().leases, 0); await s.encerrar();
});

test('preserva causa técnica mesmo quando consumidor captura primeira falha', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  a.page.goto = async () => { throw Object.assign(Error('navegação falhou'), { code: 'CDP_NAVEGACAO' }); };
  await assert.rejects(s.comLease('piloto', async p => {
    await p.goto('https://origem.test').catch(() => {});
    await p.content();
  }), e => e.code === 'CDP_NAVEGACAO');
  assert.equal(a.stats().leases, 0); await s.encerrar();
});
test('Chrome externo não recebe conexão ou lease', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido' });
  const s = await criarServicoSessoes(a.opts);
  await assert.rejects(s.comLease('piloto', () => {}), /INSTANCIA_NAO_ADOTADA/);
  assert.equal(a.stats().conexoes, 0); assert.equal(a.stats().leases, 0);
});
test('adoção explícita de abas usa sessão externa sem adquirir seu ciclo de vida', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido', adocao_abas: true });
  const s = await criarServicoSessoes(a.opts);
  assert.equal(await s.comLease('piloto', p => p.content()), 'ok');
  assert.equal(a.stats().leases, 0);
  assert.equal(a.stats().conexoes, 1);
  await s.encerrar();
});
test('adoção de abas recusa manifesto que atribui reinício ao Chrome externo', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido', adocao_abas: true, reinicio_automatico: true });
  await assert.rejects(criarServicoSessoes(a.opts), /não pode ser reiniciado/);
  assert.equal(a.stats().conexoes, 0);
});
test('falha na conexão consentida solicita pausa persistente antes de liberar lease', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido', adocao_abas: true });
  const acoes = [];
  const s = await criarServicoSessoes({ ...a.opts,
    comandar: async args => { acoes.push(args[2]); return { lease: 'teste' }; },
    conectar: async () => { throw Error('consentimento expirou'); },
  });
  await assert.rejects(s.comLease('piloto', () => assert.fail()), /consentimento expirou/);
  assert.deepEqual(acoes, ['adquirir', 'pausar-humano', 'liberar']);
  await s.encerrar();
});
test('consumidores possuem registros separados e flock libera após uso', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  const outro = await criarServicoSessoes({ ...a.opts, consumidor: 'outro' });
  await s.comLease('piloto', p => p.content()); await outro.comLease('piloto', p => p.content());
  assert.notEqual(a.registros[0], a.registros[1]);
  const liberar = await travarAba(join(a.raiz, 'lock')); await liberar();
  await (await travarAba(join(a.raiz, 'lock')))(); await s.encerrar(); await outro.encerrar();
});

test('aba interrompida em fechamento não é readotada quando o Chrome ainda lista o target', async t => {
  const a = await ambiente(t);
  let registro, fechando = false, criadas = 0;
  a.opts.conectar = async () => ({
    isConnected: () => true,
    disconnect: async () => {},
    ownedPage: async path => {
      registro = path;
      const anterior = await readFile(path, 'utf8').catch(e => {
        if (e.code === 'ENOENT') return null;
        throw e;
      });
      // Target.closeTarget pode responder antes de Target.getTargets deixar de listá-lo.
      if (anterior && fechando) throw Error('Target.attachToTarget: target em fechamento');
      if (!anterior) {
        criadas++;
        await writeFile(path, JSON.stringify({ targetId: `aba-${criadas}` }));
      }
      return { ...a.page, close: async () => { fechando = true; } };
    },
  });
  const s = await criarServicoSessoes(a.opts);
  await s.comLease('piloto', p => p.content());
  await writeFile(`${registro}.em-uso`, '{}');
  assert.equal(await s.comLease('piloto', p => p.content()), 'ok');
  assert.equal(criadas, 2);
  assert.equal(a.stats().leases, 0);
  await s.encerrar();
});

test('resquício de tarefa interrompida descarta só a aba própria antes de reutilizar perfil', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  await s.comLease('piloto', p => p.content());
  await writeFile(a.registros[0] + '.em-uso', '{"pid":999999}');
  let fechadas = 0; a.page.close = async () => { fechadas++; };
  await s.comLease('piloto', p => p.content());
  assert.equal(fechadas, 1); assert.equal(a.stats().leases, 0);
  await s.comLease('piloto', p => p.content());
  assert.equal(fechadas, 1); await s.encerrar();
});

test('não executa callback se não consegue descartar aba interrompida', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  await s.comLease('piloto', p => p.content());
  await writeFile(a.registros[0] + '.em-uso', '{}');
  a.page.close = async () => { throw Error('aba não fechou'); };
  await assert.rejects(s.comLease('piloto', () => assert.fail('não executar')), /aba não fechou/);
  await assert.rejects(s.comLease('piloto', () => assert.fail('não executar')), /aba não fechou/);
  assert.equal(a.stats().leases, 0); await s.encerrar();
});

test('falha de operação consentida pausa antes de liberar para evitar novo pedido automático', async t => {
  const a = await ambiente(t, { modo: 'externo', sessao: 'humana', cdp: 'consentido', adocao_abas: true });
  const acoes = [];
  const s = await criarServicoSessoes({ ...a.opts, comandar: async ([,, acao]) => {
    acoes.push(acao); return { lease: 'um' };
  } });
  a.page.content = async () => { throw Object.assign(Error('timeout'), { code: 'CDP_TIMEOUT' }); };
  await assert.rejects(s.comLease('piloto', p => p.content()), /timeout/);
  assert.deepEqual(acoes, ['adquirir', 'pausar-humano', 'liberar']);
  assert.equal(a.stats().disconnects, 1);
  await s.encerrar();
});

test('resumo de abas usa a conexão existente e morre com o lease', async t => {
  const a = await ambiente(t);
  let chamadas = 0;
  const conectarBase = a.opts.conectar;
  a.opts.conectar = async () => Object.assign(await conectarBase(), {
    resumoAbas: async () => { chamadas++; return { total: 2, origens: { 'https://a.test': 2 } }; },
  });
  const s = await criarServicoSessoes(a.opts);
  let salva;
  const r = await s.comLease('piloto', async p => { salva = p; return p.resumoAbas(); });
  assert.deepEqual(r, { total: 2, origens: { 'https://a.test': 2 } });
  assert.equal(chamadas, 1);
  await assert.rejects(salva.resumoAbas(), /LEASE_INATIVA/);
  // Contar abas não abre conexão nova: cada conexão consentida custa um clique humano.
  assert.equal(a.stats().conexoes, 1);
  await s.encerrar();
});

test('conexão sem resumoAbas não quebra o consumidor', async t => {
  const a = await ambiente(t), s = await criarServicoSessoes(a.opts);
  assert.equal(await s.comLease('piloto', p => p.resumoAbas()), null);
  await s.encerrar();
});
