import { readFile, open } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes, createDecipheriv } from 'node:crypto';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { conectarCdpManterSp } from '../src/sefaz-sp/manter.mjs';
import { capturarEntradaSp } from '../src/sefaz-sp/entrada-diagnostica.mjs';
const base = process.argv[2], prefixo = process.argv[3];
if (!process.argv.includes('--uma-entrada-sem-login') || !/^entrada-completa-\d{8}-\d{4}$/.test(prefixo) || !process.env.RPA_TOKEN) throw Error('ESCOPO');
const key = createHash('sha256').update('sefaz-sp-entrada-v1:' + base + ':' + process.env.RPA_TOKEN).digest();let seq = 0;
async function salvar(nome, dados) { const f = await open(base + '/' + nome, 'wx', 0o600);try { await f.writeFile(JSON.stringify(dados));await f.sync(); } finally { await f.close(); } }
const reg = async (tipo, dados) => { const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', key, iv), b = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);await salvar(prefixo + '-' + (++seq) + '-' + tipo + '.enc', { iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: b.toString('base64') }); };
await comChromeDedicadoSp({ base, conectar: async browserURL => { const c = await conectarCdpManterSp({ browserURL });return { ...c, disconnect: () => c.fechar() }; }, executar: async cdp => {
  await salvar(prefixo + '-reserva.json', { iniciado_em: new Date().toISOString(), max_entradas: 1, emissoes: 0, solver: 0 });
  const j = JSON.parse(await readFile(base + '/erl0000900-20261105-1745.enc'));
  const k = createHash('sha256').update('sefaz-sp-erl-v1:' + base + ':' + process.env.RPA_TOKEN).digest(), d = createDecipheriv('aes-256-gcm', k, Buffer.from(j.iv, 'base64'));d.setAuthTag(Buffer.from(j.tag, 'base64'));
  const old = JSON.parse(Buffer.concat([d.update(Buffer.from(j.bytes, 'base64')), d.final()]));
  const anteriorAuthorizationHash = createHash('sha256').update(new URL(old.url).searchParams.get('authorization_id')).digest('hex');
  const r = await capturarEntradaSp(cdp, { registrar: reg, anteriorAuthorizationHash });
  await salvar(prefixo + '-resultado.json', { ...r, observado_em: new Date().toISOString(), custo_externo_reais: 0 });console.log(JSON.stringify(r));
} });
