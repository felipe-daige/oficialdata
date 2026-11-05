/** Recuperação nominal pelo endpoint normal do job; nenhuma autorização emissora. */
import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { conferirIntencaoSe } from '../src/sefaz-se/contrato.mjs';
import { abrirSe, gravarSe, lerCapturaSe, registrarSe, existeSe } from '../src/sefaz-se/arquivos.mjs';
import { criarAtendimentoAutenticadoSe } from '../src/sefaz-se/certidao.mjs';
import { lerCertificadoPublicoSe, conferirTlsCertificadoSe } from '../src/sefaz-se/certificado.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';
import { limitarIntencaoPilotoSe } from './sefaz-se-piloto-a1.mjs';
export function conferirRecuperadorJobSe(c) {
  const p = conferirIntencaoSe(c?.intencao);
  if (!/^\/estado\/sefaz-se-api\/recuperacoes-job-\d{8}-\d+$/.test(c.base ?? '') || c.porta !== 3037
    || !/^\/estado\/sefaz-se-api\/atos\/[a-f0-9]{64}$/.test(c.origem ?? '') || c.max_emissoes !== 0)
    throw Error('RECUPERADOR_JOB_SE_FORA_ESCOPO');
  return p;
}
async function iniciar() {
  if (process.argv.length !== 4 || process.argv[3] !== '--recuperar-sem-emissao') throw Error('ESCOPO');
  const c = JSON.parse(await readFile(process.argv[2], 'utf8')), p = conferirRecuperadorJobSe(c), token = process.env.RPA_TOKEN;
  const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
  const intermediaria = await readFile('/estado/sefaz-se/mtls-20261105-3/intermediaria-r36.pem');
  await conferirTlsCertificadoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, intermediaria);
  const anterior = await lerCapturaSe(c.origem, token, 'EMISSAO_RETORNO');
  const retorno = JSON.parse(Buffer.from(anterior.bytes_base64, 'base64'));
  if (anterior.http !== 201 || String(retorno?.dados?.nrCertidao) !== '719570' || String(retorno?.dados?.anoCertidao) !== '2026')
    throw Error('RECUPERADOR_JOB_SE_DOCUMENTO_DIVERGENTE');
  let dir;
  try { ({ dir } = await abrirSe(c.base, p)); }
  catch (e) {
    if (e.code !== 'ENOENT') throw e;
    ({ dir } = await abrirSe(c.base, p, true));const reg = registrarSe(dir, token);
    await gravarSe(dir, 'emissao.json', JSON.stringify({ ...p, max_post: 0, documento_existente: '719570/2026' }));
    await reg('PROVENIENCIA_RECUPERACAO', { origem: c.origem, retorno_anterior: true, nova_emissao: false });
    await reg('EMISSAO_RETORNO', anterior);
    await reg('CHECKPOINT_PRE_EMISSAO', await lerCapturaSe(c.origem, token, 'CHECKPOINT_PRE_EMISSAO'));
  }
  if (!await existeSe(dir, 'emissao.json')) throw Error('RECUPERADOR_JOB_SE_PREPARACAO_INCOMPLETA');
  const { comChromeHonesto } = await import('/app/src/navegador-honesto.js');
  const a = criarAtendimentoAutenticadoSe({ base: c.base, token, emitir: false, recuperarSessaoReport: true,
    comChrome: (rotulo, fn) => comChromeHonesto(rotulo, fn, ['--window-size=1360,900']),
    autenticacao: { certificado, pfx: process.env.RPA_A1_PFX, senha: process.env.RPA_A1_SENHA, intermediaria } });
  const s = criarServidorEstadual({ token, ufs: ['SE'], revisao: 'RECUPERACAO_JOB_SE_SEM_EMISSAO',
    se: limitarIntencaoPilotoSe(p, x => a.consultar(x)), recuperarSe: limitarIntencaoPilotoSe(p, x => a.recuperar(x)) });
  s.listen(c.porta, '0.0.0.0', () => console.log('SE_RECUPERADOR_JOB_PRONTO'));
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href)
  iniciar().catch(() => { console.error('RECUPERADOR_JOB_SE_INTERROMPIDO');process.exitCode = 1; });
