/** Ensaio apenas em container descartável sem rede externa. */
import assert from 'node:assert/strict';
import { mkdir, writeFile, readFile, readdir } from 'node:fs/promises';
import { createServer } from 'node:http';
import { criarServicoSessoes } from '../infra/sessoes.mjs';
import { executar } from '../infra/cli.mjs';
if (!process.argv.includes('--piloto-isolado')) throw Error('Requer piloto isolado');
const raiz = '/tmp/sessoes-piloto'; await mkdir(raiz, { recursive: true });
const m = { versao: 1, id: 'piloto', no: 'isolado', identidade: 'sem-conta', modo: 'persistente',
  sessao: 'sem_login', perfil: `${raiz}/perfis/piloto`, raiz_perfis: `${raiz}/perfis`,
  executavel: '/usr/bin/google-chrome', display: ':98', cdp: 'loopback',
  limite_tarefas: 1, reinicio_automatico: false, sandbox: 'container' };
const catalogo = `${raiz}/catalogo.json`;
await writeFile(catalogo, JSON.stringify({ no: 'isolado', estado: `${raiz}/estado`, instancias: [m] }));
const cmd = acao => executar([catalogo, 'piloto', acao, '', '', String(process.pid)]);
const servidor = createServer((req, res) => { res.setHeader('Content-Type', 'text/html'); res.end('<html><body>piloto local</body></html>'); });
await new Promise(r => servidor.listen(0, '127.0.0.1', r));
const url = `http://127.0.0.1:${servidor.address().port}`;
const servicos = [];
async function criar(consumidor) {
  const s = await criarServicoSessoes({ catalogo, consumidor, tetoMs: 10000 }); servicos.push(s); return s;
}
const aguardar = async () => {
  for (let i = 0; i < 60; i++) {
    try { const porta = Number((await readFile(`${m.perfil}/DevToolsActivePort`, 'utf8')).split('\n')[0]);
      if ((await fetch(`http://127.0.0.1:${porta}/json/version`, { signal: AbortSignal.timeout(500) })).ok) return;
    } catch {} await new Promise(r => setTimeout(r, 250));
  } throw Error('Chrome indisponível');
};
try {
  await cmd('iniciar'); await aguardar();
  const s = await criar('primeiro'), outro = await criar('segundo');
  await assert.rejects(s.comLease('piloto', p => p.goto('http://127.0.0.1:1/')), e => e.code === 'CDP_NAVEGACAO');
  await s.comLease('piloto', async p => {
    await p.goto(url); assert.match(await p.content(), /piloto local/);
    await p.avaliar('window.marcador="primeiro";localStorage.setItem("sessao","preservada");document.cookie="piloto=legitimo;max-age=3600;path=/"');
    await assert.rejects(cmd('parar'), /Instância em uso/);
    await assert.rejects(outro.comLease('piloto', () => {}), /CAPACIDADE_ESGOTADA|ABA_EM_USO/);
  });
  await s.comLease('piloto', async p => assert.equal(await p.avaliar('window.marcador'), 'primeiro'));
  const estado = `${raiz}/estado/piloto`;
  const registro = (await readdir(estado)).find(n => n.startsWith('aba-primeiro-') && n.endsWith('.json'));
  await writeFile(`${estado}/${registro}.em-uso`, '{}');
  await s.comLease('piloto', async p => {
    assert.equal(await p.lerUrl(), 'about:blank');
    await p.goto(url);
    assert.equal(await p.avaliar('window.marcador ?? null'), null);
    assert.match(await p.avaliar('document.cookie'), /piloto=legitimo/);
  });
  await outro.comLease('piloto', async p => { await p.goto(url);
    assert.equal(await p.avaliar('window.marcador ?? null'), null);
    assert.match(await p.avaliar('document.cookie'), /piloto=legitimo/);
  });
  await s.encerrar(); await outro.encerrar(); await cmd('parar'); await cmd('iniciar'); await aguardar();
  const novo = await criar('primeiro');
  await novo.comLease('piloto', async p => { await p.goto(url);
    assert.equal(await p.avaliar('localStorage.getItem("sessao")'), 'preservada');
    assert.match(await p.avaliar('document.cookie'), /piloto=legitimo/);
  }); await novo.encerrar();
  console.log(JSON.stringify({ resultado: 'aprovado', abas_exclusivas: true, parada_protegida: true, cookie_e_storage_apos_restart: true, chamadas_externas: 0 }));
} finally {
  for (const s of servicos) await s.encerrar().catch(() => {});
  await cmd('parar').catch(() => {}); servidor.close();
}
