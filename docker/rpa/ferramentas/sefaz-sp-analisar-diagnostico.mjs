import { readFile, open } from 'node:fs/promises';
import { conferirBaseDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { interpretarDiagnosticoSp } from '../src/sefaz-sp/diagnostico-resultado.mjs';
const base = process.argv[2];conferirBaseDedicadoSp(base, ':108');
const resultado = JSON.parse(await readFile(base + '/diagnostico-resultado.json', 'utf8'));
let rede;try { rede = JSON.parse(await readFile(base + '/diagnostico-rede.json', 'utf8')); } catch (e) { if (e.code !== 'ENOENT') throw e; }
const r = interpretarDiagnosticoSp(resultado, rede), f = await open(base + '/diagnostico-analise.json', 'wx', 0o600);
try { await f.writeFile(JSON.stringify(r, null, 2));await f.sync(); } finally { await f.close(); }
console.log(JSON.stringify({ estado: r.estado, autonomia_comprovada: false, ttl: r.ttl, emissao: false }));
