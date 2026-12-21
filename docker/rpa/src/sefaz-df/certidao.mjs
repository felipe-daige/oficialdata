/** Sessão descartável DF, marcadores privados e retorno do original. */
import { mkdir, open, rmdir, writeFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { capturarDf, codigoErroDf, planoDf } from './ato.mjs';
import { turnstilePagoDoAmbiente } from './turnstile.mjs';

export async function pedirCertidaoDf(corpo, {
  base = process.env.RPA_SEFAZ_DF_ATOS_DIR ?? '/estado/sefaz-df/atos',
  comChrome, registrar = evento => console.warn(JSON.stringify(evento)),
  turnstilePago = turnstilePagoDoAmbiente(base),
} = {}) {
  const diagnostico = { etapa: 'RESERVA', posts: 0, relatorios: 0 };
  const falha = (codigo, resposta = { estado: 'FALHA', codigo, recuperavel: false }) => {
    const { etapa, posts, relatorios } = diagnostico;
    registrar({ evento: 'SEFAZ_DF_FALHA', etapa, codigo, posts, relatorios,
      ...(diagnostico.turnstile ? { turnstile: diagnostico.turnstile } : {}),
      ...(diagnostico.http ? { http: diagnostico.http, trecho: diagnostico.trecho ?? null } : {}),
      ...(diagnostico.pagina_interrompida ? { pagina_interrompida: true } : {}) });
    return resposta;
  };
  let plano;
  try { plano = planoDf(corpo?.documento); }
  catch { return falha('ALVO_DF_INVALIDO'); }
  if (!isAbsolute(base)) return falha('SAIDA_DF_INVALIDA');
  const dir = join(base, randomUUID());
  let abrir;
  try {
    await mkdir(base, { recursive: true, mode: 0o700 });
    await mkdir(dir, { mode: 0o700 });
    diagnostico.etapa = 'NAVEGADOR';
    abrir = comChrome ?? (await import('../navegador-honesto.js')).comChromeHonesto;
  } catch (erro) {
    // A falha de preparação continua chegando ao servidor como HTTP 500.
    falha('ATENDIMENTO_INTERROMPIDO');
    throw erro;
  }
  let resultado;
  try {
    resultado = await abrir('sefaz-df-certidao', async page => {
      // O evento de queda é desta página. Um OOM do contêiner pode atingir outra UF.
      page.once('error', () => { diagnostico.pagina_interrompida = true; });
      const r = await capturarDf(page, plano.documento, { confirmo: true, diagnostico, turnstilePago,
        marcarInicio: d => writeFile(join(dir, 'post-iniciado.json'), JSON.stringify(d), { flag: 'wx', mode: 0o600 }) });
      if (r.estado !== 'SUCESSO') return r;
      diagnostico.etapa = 'ARQUIVAR';
      await writeFile(join(dir, 'documento-original.pdf'), r.bytes, { flag: 'wx', mode: 0o600 });
      const { bytes, ...envelope } = r;
      await writeFile(join(dir, 'resultado.json'), JSON.stringify(envelope), { flag: 'wx', mode: 0o600 });
      return { ...envelope, pdf_base64: bytes.toString('base64') };
    });
  } catch (erro) {
    diagnostico.codigo ??= codigoErroDf(erro);
    resultado = { estado: 'FALHA', codigo: 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO', recuperavel: false };
  }
  if (resultado.estado === 'SUCESSO') {
    // Custo do token pago também aparece no sucesso. Nunca o token em si.
    if (diagnostico.turnstile?.pago) registrar({ evento: 'SEFAZ_DF_TURNSTILE_PAGO', ...diagnostico.turnstile.pago });
    return resultado;
  }
  const codigo = diagnostico.codigo ?? resultado.codigo;
  if (diagnostico.posts !== 0 || codigo === 'ORIGEM_DF_RECUSOU_PEDIDO') return falha(codigo, resultado);
  if (diagnostico.encerramentoIncerto) return falha('ENCERRAMENTO_DF_INDETERMINADO');

  // O navegador já encerrou. rmdir recusa uma pasta com qualquer marcador ou evidência.
  try {
    await rmdir(dir);
    const pai = await open(base, 'r');
    try { await pai.sync(); } finally { await pai.close(); }
  } catch {
    return falha('RESERVA_DF_NAO_LIBERADA');
  }
  return falha(codigo, { estado: 'FALHA', codigo: 'DF_NADA_ENVIADO', posts: 0, recuperavel: true });
}
