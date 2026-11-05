/** Uma observação programada, sem servidor público, solver, emissão ou repetição. */
import { readFile } from 'node:fs/promises';
import { observarRecuperacaoSe } from '../src/sefaz-se/observacao.mjs';
import { criarAtendimentoAutenticadoSe, baixarSe } from '../src/sefaz-se/certidao.mjs';
import { lerCertificadoPublicoSe, conferirTlsCertificadoSe } from '../src/sefaz-se/certificado.mjs';

async function main() {
  if (process.argv.length !== 4 || process.argv[3] !== '--uma-observacao-sem-emissao') throw Error('ESCOPO');
  const config = JSON.parse(await readFile(process.argv[2], 'utf8'));
  const { comChromeHonesto } = await import('/app/src/navegador-honesto.js');
  let gets = 0;
  const r = await observarRecuperacaoSe(config, { token: process.env.RPA_TOKEN,
    criarAtendimento: async opcoes => {
      const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
      const intermediaria = await readFile('/estado/sefaz-se/mtls-20261105-3/intermediaria-r36.pem');
      await conferirTlsCertificadoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, intermediaria);
      return criarAtendimentoAutenticadoSe({ ...opcoes,
        baixar: (url, headers) => { if (++gets > 2) throw Error('LIMITE_GET_OBSERVACAO_SE');return baixarSe(url, headers); },
        comChrome: (rotulo, fn) => comChromeHonesto(rotulo, fn, ['--window-size=1360,900']),
        autenticacao: { certificado, pfx: process.env.RPA_A1_PFX, senha: process.env.RPA_A1_SENHA, intermediaria } });
    } });
  console.log(JSON.stringify({ ...r, report_gets: gets }));
  if (r.estado !== 'SUCESSO') process.exitCode = 1;
}
main().catch(() => { console.error('OBSERVACAO_SE_INTERROMPIDA_SEM_REPETICAO');process.exitCode = 1; });
