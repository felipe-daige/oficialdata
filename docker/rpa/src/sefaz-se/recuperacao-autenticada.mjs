/** Recupera só o report existente após401; autenticação oficial não permite nova emissão. */
import { criarAutenticadorSe } from './autenticacao.mjs';
import { conferirIntencaoSe, reportDoRetornoSe } from './contrato.mjs';
export async function recuperarReportA1Se({ p, retornoEmissao, httpAnterior, reservar, registrar, comChrome, autenticacao, baixar }) {
  p = conferirIntencaoSe(p);
  if (httpAnterior !== 401 || typeof reservar !== 'function' || typeof registrar !== 'function'
    || typeof comChrome !== 'function' || typeof baixar !== 'function') throw Error('RECUPERACAO_A1_SE_FORA_ESCOPO');
  const url = reportDoRetornoSe(retornoEmissao);
  await reservar(); // Marcador durável antes de qualquer autenticação/GET; nunca removido.
  let bearer;
  const reg = async (tipo, dados) => {
    if (tipo === 'AUTENTICACAO_RETORNO' && dados.http === 200
      && dados.url === 'https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/protocol/openid-connect/token') {
      const j = JSON.parse(Buffer.from(dados.bytes_base64, 'base64'));
      if (typeof j.access_token === 'string' && j.access_token.length <= 32768) bearer = j.access_token;
    }
    await registrar(tipo, dados);
  };
  const autenticar = criarAutenticadorSe({ ...autenticacao, registrar: reg });
  return comChrome('sefaz-se-recuperar-report', async page => {
    await autenticar(page, p);
    if (!bearer || /[\r\n]/.test(bearer)) throw Error('TOKEN_REPORT_SE_NAO_CONFERIDO');
    await registrar('CHECKPOINT_DOWNLOAD_REAUTENTICADO', { url, headers: { Authorization: 'Bearer ' + bearer }, documento: p.documento });
    const r = await baixar(url, { Authorization: 'Bearer ' + bearer, Accept: 'application/pdf' });
    await registrar('DOWNLOAD_REAUTENTICADO_RETORNO', r);
    if (r.http !== 200 || r.bytes.length > 5 * 1024 * 1024 || r.bytes.subarray(0, 5).toString() !== '%PDF-') throw Error('REPORT_REAUTENTICADO_SE_NAO_CONFERIDO');
    return r;
  });
}
