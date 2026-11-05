/** Executor privado nominal: A1 → formulário → uma emissão; recuperação conserva intenção. */
import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { conferirIntencaoSe } from '../src/sefaz-se/contrato.mjs';
import { criarAtendimentoAutenticadoSe } from '../src/sefaz-se/certidao.mjs';
import { lerCertificadoPublicoSe } from '../src/sefaz-se/certificado.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';

export function conferirPilotoA1Se(config) {
  const p = conferirIntencaoSe(config?.autorizacao);
  if (config.base !== '/estado/sefaz-se-api/atos' || config.porta !== 3035
    || config.autorizacao.max_emissoes !== 1) throw Error('PILOTO_A1_SE_FORA_ESCOPO');
  return { ...p, max_emissoes: 1 };
}
export function limitarIntencaoPilotoSe(autorizacao, executar) {
  return corpo => {
    let p;try { p = conferirIntencaoSe(corpo); } catch { return { estado: 'FALHA', codigo: 'INTENCAO_SE_INVALIDA' }; }
    if (['documento', 'responsavel_id', 'pedido_id'].some(k => p[k] !== autorizacao[k]))
      return { estado: 'FALHA', codigo: 'PILOTO_SE_FORA_DA_INTENCAO_NOMINAL' };
    return executar(p);
  };
}
async function iniciar() {
  if (!process.argv.includes('--executar-uma-intencao')) throw Error('PILOTO_SE_EXIGE_EXECUCAO_EXPLICITA');
  const config = JSON.parse(await readFile(process.argv[2], 'utf8')), autorizacao = conferirPilotoA1Se(config);
  if (!process.env.RPA_TOKEN || !process.env.RPA_A1_PFX || !process.env.RPA_A1_SENHA) throw Error('A1_SE_NAO_PROVISIONADO');
  const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
  const intermediaria = await readFile('/estado/sefaz-se/mtls-20261105-3/intermediaria-r36.pem');
  const { comChromeHonesto } = await import('/app/src/navegador-honesto.js');
  const a = criarAtendimentoAutenticadoSe({ base: config.base, token: process.env.RPA_TOKEN,
    emitir: true, autorizacao, comChrome: comChromeHonesto, limiteMs: 60000,
    autenticacao: { certificado, pfx: process.env.RPA_A1_PFX, senha: process.env.RPA_A1_SENHA, intermediaria } });
  const s = criarServidorEstadual({ token: process.env.RPA_TOKEN, ufs: ['SE'], revisao: 'PILOTO_A1_SE_UMA_INTENCAO',
    se: limitarIntencaoPilotoSe(autorizacao, c => a.consultar(c)),
    recuperarSe: limitarIntencaoPilotoSe(autorizacao, c => a.recuperar(c)) });
  s.listen(config.porta, '0.0.0.0', () => console.log('SE_PILOTO_A1_NOMINAL_PRONTO'));
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href)
  iniciar().catch(() => { console.error('PILOTO_A1_SE_NAO_INICIADO');process.exitCode = 1; });
