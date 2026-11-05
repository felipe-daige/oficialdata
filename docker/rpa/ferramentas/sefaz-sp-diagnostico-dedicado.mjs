/** Uma entrada SIDEB no Chrome exclusivo. Nenhuma credencial/login/emissão. */
import { open, writeFile } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { createRequire } from 'node:module';
import { diagnosticarDedicadoSp } from '../src/sefaz-sp/diagnostico-dedicado.mjs';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { observarRedeManutencaoSp } from '../src/sefaz-sp/rede-manutencao.mjs';
import { metadadosCamadasSp } from '../src/sefaz-sp/camadas.mjs';

const base = process.argv[2];
if (!process.env.RPA_TOKEN) throw Error('CHAVE_LOCAL_SP_AUSENTE');
const chave = createHash('sha256').update('sefaz-sp-diagnostico-v1:' + base + ':' + process.env.RPA_TOKEN).digest();
let seq = 0, observador, cdp, falhasCaptura = 0;const pendentes = new Set();let cookiesAntes = [], cookiesDepois = [];
async function privado(tipo, dados) {
  const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', chave, iv);
  const bytes = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
  const f = await open(base + '/diagnostico-' + (++seq) + '-' + tipo + '.enc', 'wx', 0o600);
  try { await f.writeFile(JSON.stringify({ iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: bytes.toString('base64') }));await f.sync(); } finally { await f.close(); }
}
const guardar = promise => { pendentes.add(promise);promise.catch(() => { falhasCaptura++; }).finally(() => pendentes.delete(promise)); };
const resultado = await diagnosticarDedicadoSp({ base,
  conectar: async browserURL => createRequire('/app/package.json')('puppeteer-core').connect({ browserURL, defaultViewport: null, protocolTimeout: 30000 }),
  executor: opcoes => comChromeDedicadoSp({ ...opcoes, executar: async (browser, meta) => {
    cookiesAntes = await browser.defaultBrowserContext().cookies();
    await privado('EXECUTOR_ANTES', { meta, cookies: cookiesAntes });
    try { return await opcoes.executar(browser); }
    finally { cookiesDepois = await browser.defaultBrowserContext().cookies();await privado('ESTADO_DEPOIS', { cookies: cookiesDepois }); }
  } }),
  instrumentar: async page => {
    cdp = await page.target().createCDPSession();
    const eventos = ['Network.requestWillBeSent', 'Network.requestWillBeSentExtraInfo', 'Network.responseReceivedExtraInfo'];
    observador = observarRedeManutencaoSp({ ouvir(fn) {
      const ouvintes = eventos.map(method => { const f = params => fn({ sessionId: 'dedicado', method, params });cdp.on(method, f);return [method, f]; });
      return () => { for (const [m, f] of ouvintes) cdp.off(m, f); };
    } }, 'dedicado');
    await cdp.send('Network.enable');
    page.on('requestfailed', q => observador.registrarBloqueio(q.url(), q.method()));
    page.on('request', q => {
      const u = new URL(q.url());
      if (u.protocol === 'https:' && /(?:fazenda\.sp\.gov\.br|idp\.sp\.gov\.br|acesso\.gov\.br)$/.test(u.hostname))
        guardar(privado('PEDIDO', { url: q.url(), metodo: q.method(), corpo: q.postData() }));
    });
    page.on('response', r => {
      if (r.request().resourceType() !== 'document') return;
      guardar((async () => { const bytes = await r.buffer().catch(() => null);await privado('RESPOSTA', {
        url: r.url(), http: r.status(), headers: r.headers(), corpo_capturado: bytes !== null,
        bytes_base64: bytes?.length <= 2 * 1024 * 1024 ? bytes.toString('base64') : null,
      }); })());
    });
  },
});
await Promise.allSettled([...pendentes]);
if (observador) {
  const rede = observador.resumo();observador.fechar();
  await writeFile(base + '/diagnostico-rede.json', JSON.stringify({ ...rede,
    camadas: metadadosCamadasSp(cookiesDepois, cookiesAntes), falhas_captura: falhasCaptura,
    limitacao: 'Sonda sem login e sem emissão; erro de transporte não é necessariamente bloqueio do guarda. Não mede TTL nem autonomia.' }, null, 2), { flag: 'wx', mode: 0o600 });
}
console.log(JSON.stringify({ estado: resultado.estado, emissao: false, login_automatico: false,
  recuperacao_local: resultado.recuperacao_local === true }));
