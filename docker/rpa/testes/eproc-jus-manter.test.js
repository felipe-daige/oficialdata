import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classificar, proximoIntervaloMs, proximoEstado, criarMantenedor, manter } from '../ferramentas/eproc-jus-manter.mjs';
import { criarPortaJus } from '../src/tjsp-eproc/porta-jus.mjs';
const viva = { url: 'https://eproc1g.tjsp.jus.br/eproc/controlador.php', html: '<h1>Painel Jus Postulandi</h1>' };
const sso = { url: 'https://sso.tjsp.jus.br/login', html: '' };
test('host, login e desafios têm precedência sobre marcador de painel', () => {
  assert.equal(classificar(viva), 'VIVA');
  assert.equal(classificar(sso), 'SSO');
  for (const url of ['http://eproc1g.tjsp.jus.br/eproc/', 'https://eproc1g.tjsp.jus.br.evil.test/eproc/', 'https://eproc2g.tjsp.jus.br/eproc/']) assert.equal(classificar({ ...viva, url }), 'DESCONHECIDA');
  assert.equal(classificar({ ...viva, html: viva.html + ' Sua sessão foi encerrada' }), 'ENCERRADA');
  assert.equal(classificar({ ...viva, html: viva.html + '<input type="password">' }), 'ENCERRADA');
  assert.equal(classificar({ ...viva, html: viva.html + ' captcha' }), 'DESCONHECIDA');
});
test('cadência limitada e sessão perdida nunca permanece VIVA', () => {
  assert.equal(proximoIntervaloMs(() => 0), 420000);
  assert.equal(proximoIntervaloMs(() => 1), 1080000);
  assert.throws(() => proximoIntervaloMs(() => NaN));
  assert.deepEqual(proximoEstado({ sessao: 'VIVA', classificacao: 'SSO', jaReentrou: false }),
    { sessao: 'EXPIRADA', reentrar: true, novoEpisodio: false });
});
test('uma reentrada por queda, relogin humano inicia episódio; registros sem segredos', async () => {
  let leitura = viva, chamadas = 0, tempo = 1000; const logs = [];
  const m = criarMantenedor({ porta: { exclusivo: fn => fn(), visitarEntrada: async () => { chamadas++; return leitura; } },
    registrar: async d => logs.push(d), agora: () => tempo });
  assert.equal((await m.visitar()).sessao, 'VIVA');
  leitura = sso; tempo = 2000;
  assert.equal((await m.visitar()).sessao, 'EXPIRADA'); assert.equal(chamadas, 3);
  await m.visitar(); assert.equal(chamadas, 4);
  leitura = viva; tempo = 3000;
  assert.equal((await m.visitar()).logada_desde, new Date(3000).toISOString());
  assert.ok(!JSON.stringify(logs).includes('https:'));
});
test('conexão indisponível difere de layout desconhecido', async () => {
  for (const [code, esperado] of [['CONEXAO_INDISPONIVEL', 'SEM_CONEXAO'], ['LAYOUT', 'DESCONHECIDA']]) {
    const m = criarMantenedor({ porta: { exclusivo: async () => { throw Object.assign(Error('token privado'), { code }); } }, registrar: async () => {} });
    assert.equal((await m.visitar()).sessao, esperado);
  }
});
test('visitas concorrentes não abrem duas tarefas', async () => {
  let liberar; const espera = new Promise(r => { liberar = r; });
  const m = criarMantenedor({ porta: { exclusivo: fn => fn(), visitarEntrada: async () => { await espera; return viva; } }, registrar: async () => {} });
  const primeira = m.visitar(); assert.equal((await m.visitar()).adiada, true);
  liberar(); await primeira;
});
test('batimento continua durante visita lenta e laço cancela sem controlar Chrome', async () => {
  const abort = new AbortController(); let beats = 0;
  const m = criarMantenedor({ porta: { exclusivo: fn => fn(), visitarEntrada: async () => {
    await new Promise(r => setTimeout(r, 30)); abort.abort(); return viva;
  } }, registrar: async () => {} });
  await manter({ mantenedor: m, publicar: async () => { beats++; }, signal: abort.signal, heartbeatMs: 5 });
  assert.ok(beats >= 3);
});
test('adaptador usa lease central e jamais pesquisa fora da origem SP', async () => {
  let liberacoes = 0, submits = 0;
  const p = criarPortaJus({ infraestrutura: { comLease: async (id, fn) => {
    assert.equal(id, 'eproc-tjsp-jus');
    try { return await fn({ lerUrl: async () => sso.url }); } finally { liberacoes++; }
  } }, formulario: { pesquisar: async () => { submits++; } } });
  await assert.rejects(p.exclusivo(() => p.pesquisar({})), /Origem/);
  assert.equal(submits, 0); assert.equal(liberacoes, 1);
});
